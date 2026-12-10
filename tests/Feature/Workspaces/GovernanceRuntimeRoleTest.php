<?php

namespace Tests\Feature\Workspaces;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveArtistProfile;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\CreateTeamInvitation;
use App\Modules\IdentityAccess\Actions\SaveRole;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Actions\ShareDocumentVersion;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Actions\SaveMasterOwnership;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AdministrationReviewFixtures;
use Tests\Support\MasterOwnershipReviewFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\SyntheticDocumentEnvironment;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class GovernanceRuntimeRoleTest extends TestCase
{
    use AdministrationReviewFixtures, MasterOwnershipReviewFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

    public function test_actual_restricted_login_can_operate_but_cannot_rewrite_audit_or_disable_its_guards(): void
    {
        // TestCase rejects non-testing DBs before any DDL. No SET ROLE from an
        // administrative session: runtime authenticates using its own LOGIN.
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
        $original = config('database.connections.pgsql');
        config(['database.connections.governance_migration' => $original]);
        $migration = DB::connection('governance_migration');
        $this->assertSame('ascanio_test', $migration->selectOne('SELECT current_database() AS name')->name);
        $role = 'ascanio_runtime_test_'.bin2hex(random_bytes(8));
        $password = bin2hex(random_bytes(32));
        $created = false;

        try {
            try {
                $migration->getPdo()->exec('CREATE ROLE '.$role.' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS PASSWORD '.$migration->getPdo()->quote($password));
                $created = true;
            } catch (\PDOException) {
                throw new \RuntimeException('Dedicated test provisioning requires a migration login with CREATEROLE. Credentials are omitted.');
            }
            $migration->unprepared("GRANT CONNECT ON DATABASE ascanio_test TO {$role}; GRANT USAGE ON SCHEMA public TO {$role}");
            // Current application tables, not a grant on all future business data.
            $tables = 'users,password_reset_tokens,sessions,cache,cache_locks,jobs,job_batches,failed_jobs,parties,persons,organizations,tenants,tenant_memberships,roles,role_permissions,membership_roles,team_invitations,team_invitation_roles,tenant_parties,party_identifiers,tenant_party_business_types,documents,works,work_contributors,recordings,recording_works,recording_contributors,artist_profiles,artist_profile_parties,releases,release_recordings,party_relationships,party_affiliations,composition_ownerships,master_ownerships,composition_administrations';
            $migration->unprepared("GRANT SELECT,INSERT,UPDATE,DELETE ON {$tables} TO {$role}");
            $migration->unprepared("GRANT SELECT ON permissions,audit_events,business_types,contributor_roles,ownership_territory_codes TO {$role}");
            $migration->unprepared("GRANT SELECT,INSERT ON tenant_party_revisions,work_revisions,recording_revisions,artist_profile_revisions,release_revisions,party_relationship_revisions,party_affiliation_revisions,party_relationship_evidence,party_affiliation_evidence,composition_ownership_revisions,composition_ownership_holders,composition_ownership_countries,composition_ownership_evidence,composition_ownership_requirements,composition_ownership_reviews,composition_ownership_activations,master_ownership_revisions,master_ownership_holders,master_ownership_countries,master_ownership_evidence,master_ownership_requirements,master_ownership_reviews,master_ownership_activations,composition_administration_revisions,composition_administration_countries,composition_administration_evidence,composition_administration_requirements,composition_administration_reviews,composition_administration_activations,document_versions,resource_invitations,resource_grants TO {$role}");
            $migration->unprepared("GRANT UPDATE (status,accepted_by_id,accepted_at,token_hash,delivery_version,delivery_status,delivery_attempts,last_attempt_at,delivered_at,failure_code,updated_at) ON resource_invitations TO {$role}");
            $migration->unprepared("GRANT UPDATE (revoked_at,updated_at) ON resource_grants TO {$role}");
            $migration->unprepared("GRANT UPDATE (scan_status,scan_generation,scan_requested_by,source_membership_id,source_access_version,failure_code,scanned_at,updated_at) ON document_versions TO {$role}");
            $migration->unprepared("GRANT INSERT (id,tenant_id,actor_id,action,resource_type,resource_id,changes,occurred_at) ON audit_events TO {$role}");
            $migration->unprepared("GRANT USAGE,SELECT ON SEQUENCE jobs_id_seq,failed_jobs_id_seq TO {$role}");
            $actor = User::factory()->create();

            config(['database.connections.pgsql.username' => $role, 'database.connections.pgsql.password' => $password]);
            DB::purge('pgsql');
            $identity = DB::selectOne('SELECT current_user AS actor, session_user AS login');
            $this->assertSame($role, $identity->actor);
            $this->assertSame($role, $identity->login);
            $flags = DB::selectOne('SELECT rolsuper,rolcreatedb,rolcreaterole,rolinherit,rolbypassrls FROM pg_roles WHERE rolname = current_user');
            foreach ((array) $flags as $flag) {
                $this->assertFalse($flag);
            }
            $this->assertFalse(DB::selectOne("SELECT pg_has_role(current_user, ?, 'MEMBER') AS value", [$original['username']])->value);
            $this->assertSame(0, (int) DB::selectOne("SELECT count(*) AS n FROM pg_class WHERE relnamespace = 'public'::regnamespace AND relowner = current_user::regrole")->n);
            $this->assertFalse(DB::selectOne("SELECT has_schema_privilege(current_user, 'public', 'CREATE') AS value")->value);

            $tenant = $this->workspaceFor($actor, 'Runtime synthetic');
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
            $proof = $this->proofFor($actor);
            $roleModel = app(SaveRole::class)->execute($actor, $tenant, null, 'Restricted role', [
                ['code' => 'tenant.view', 'delegable' => false],
            ], $proof);
            $inviteProof = $this->proofFor($actor);
            $invitation = app(CreateTeamInvitation::class)->execute($actor, $tenant, 'runtime-invite@example.invalid', [['role_id' => $roleModel->id, 'scope' => 'tenant']], 7, $inviteProof);
            $this->assertSame('simulated', $invitation->delivery_status);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
            $party = app(SaveTenantParty::class)->execute($actor, $tenant, null, [
                'kind' => 'organization', 'display_name' => 'Runtime counterpart', 'business_type_codes' => ['publishing'], 'identifiers' => [],
            ]);
            app(SaveTenantParty::class)->execute($actor, $tenant, $party->id, [
                'kind' => 'organization', 'display_name' => 'Updated runtime counterpart', 'business_type_codes' => ['publishing'], 'identifiers' => [], 'version' => 1,
            ]);
            $this->assertDatabaseCount('tenant_party_revisions', 2);
            SyntheticDocumentEnvironment::configure();
            $version = app(UploadDocumentVersion::class)->execute($actor, $tenant, null, [
                'title' => 'Runtime document', 'upload_key' => (string) Str::uuid(),
            ], UploadedFile::fake()->createWithContent('runtime.txt', 'Synthetic runtime document'));
            $this->assertSame('clean', $version->fresh()->scan_status);
            $response = $this->actingAs($actor)->get(route('documents.download', [$tenant, $version->document_id, $version->id]));
            $response->assertOk();
            $this->assertSame('Synthetic runtime document', $response->streamedContent());
            $this->assertDatabaseCount('audit_events', 10);
            $recipient = User::factory()->create();
            $shareProof = $this->proofFor($actor);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $invitation = app(ShareDocumentVersion::class)->invite($actor, $tenant, $version->document_id, $version->id, $recipient->email, 'file', 7, $shareProof);
            $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invitation->id, 'hash' => $invitation->token_hash, 'until' => time() + 3600]);
            $shared = $this->actingAs($recipient)->get(route('shared-documents.download', $grant))->assertOk();
            $this->assertSame('Synthetic runtime document', $shared->streamedContent());
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            app(ShareDocumentVersion::class)->manage($actor, $tenant, $version->document_id, $invitation->id, false);
            $this->get(route('shared-documents.download', $grant))->assertNotFound();
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $work = app(SaveWork::class)->execute($actor, $tenant, null, ['title' => 'Runtime composition', 'alternate_titles' => [], 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'composer']]]);
            $proof = $this->proofFor($actor);
            $workInvite = app(ShareWork::class)->invite($actor, $tenant, $work->id, $recipient->email, 'credits', 7, $proof);
            $workGrant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $workInvite->id, 'hash' => $workInvite->token_hash, 'until' => time() + 3600]);
            $this->actingAs($recipient)->get(route('shared-works.show', $workGrant))->assertOk();
            $this->assertDatabaseCount('work_revisions', 1);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $profile = app(SaveArtistProfile::class)->execute($actor, $tenant, null, ['name' => 'Runtime group', 'kind' => 'group', 'aliases' => [], 'members' => [['tenant_party_id' => $party->id]]]);
            $recording = app(SaveRecording::class)->execute($actor, $tenant, null, ['title' => 'Runtime recording', 'work_ids' => [$work->id], 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'producer', 'artist_profile_id' => $profile->id]]]);
            $catalogProof = $this->proofFor($actor);
            $catalogInvite = app(ShareCatalogResource::class)->invite($actor, $tenant, CatalogKind::Recording, $recording->id, $recipient->email, 'credits', 7, $catalogProof);
            $catalogGrant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $catalogInvite->id, 'hash' => $catalogInvite->token_hash, 'until' => time() + 3600]);
            $this->actingAs($recipient)->get(route('shared-recordings.show', $catalogGrant))->assertOk();
            $this->assertDatabaseCount('recording_revisions', 1);
            $this->assertDatabaseCount('artist_profile_revisions', 1);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $release = app(SaveRelease::class)->execute($actor, $tenant, null, ['title' => 'Runtime release', 'tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1]]]);
            app(SaveRelease::class)->execute($actor, $tenant, $release->id, ['title' => 'Updated runtime release', 'version' => 1]);
            $releaseProof = $this->proofFor($actor);
            $releaseInvite = app(ShareCatalogResource::class)->invite($actor, $tenant, CatalogKind::Release, $release->id, $recipient->email, 'tracks', 7, $releaseProof);
            $releaseGrant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $releaseInvite->id, 'hash' => $releaseInvite->token_hash, 'until' => time() + 3600]);
            $this->actingAs($recipient)->get(route('shared-releases.show', $releaseGrant))->assertOk();
            $this->assertDatabaseCount('release_revisions', 2);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $organization = app(SaveTenantParty::class)->execute($actor, $tenant, null, ['kind' => 'organization', 'display_name' => 'Runtime private organization', 'identifiers' => [], 'business_type_codes' => []]);
            $relationship = app(SavePartyConnection::class)->execute($actor, $tenant, ConnectionKind::Relationship, null, ['representative_id' => $organization->id, 'represented_id' => $party->id, 'relationship_type' => 'management', 'scope_kind' => 'work', 'work_id' => $work->id, 'evidence_version_ids' => [$version->id]]);
            app(SavePartyConnection::class)->execute($actor, $tenant, ConnectionKind::Relationship, $relationship->id, ['representative_id' => $organization->id, 'represented_id' => $party->id, 'relationship_type' => 'management', 'version' => 1]);
            app(SavePartyConnection::class)->execute($actor, $tenant, ConnectionKind::Affiliation, null, ['tenant_party_id' => $party->id, 'organization_id' => $organization->id, 'affiliation_type' => 'collecting_society', 'evidence_version_ids' => [$version->id]]);
            $this->assertDatabaseCount('party_relationship_revisions', 2);
            $this->assertDatabaseCount('party_affiliation_revisions', 1);
            $ownership = app(SaveCompositionOwnership::class)->execute($actor, $tenant, null, ['work_id' => $work->id, 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '33.333333']], 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [$version->id]]);
            app(SaveCompositionOwnership::class)->execute($actor, $tenant, $ownership->id, ['version' => 1, 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '100']], 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->toDateString(), 'end_mode' => 'open', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [$version->id]]);
            $this->assertDatabaseCount('composition_ownership_revisions', 2);
            $runtimeReviewer = $this->ownershipReviewer($tenant);
            $this->ownershipTransition($runtimeReviewer, $tenant, $ownership);
            $this->ownershipTransition($runtimeReviewer, $tenant, $ownership, true);
            $this->assertSame('active', $ownership->fresh()->status);

            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $masterValues = ['holders' => [['tenant_party_id' => $party->id, 'percentage' => '60.000001']], 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->toDateString(), 'end_mode' => 'open', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [$version->id], 'requirements' => [['document_version_id' => $version->id, 'code' => 'signature', 'description' => 'Firma exigida por esta fuente sintética']]];
            $master = app(SaveMasterOwnership::class)->execute($actor, $tenant, null, [...$masterValues, 'recording_id' => $recording->id]);
            app(SaveMasterOwnership::class)->execute($actor, $tenant, $master->id, [...$masterValues, 'version' => 1]);
            $this->assertDatabaseCount('master_ownership_revisions', 2);
            $this->assertDatabaseCount('master_ownership_requirements', 2);
            $this->assertSame('draft', $master->fresh()->status);
            $this->assertSame(1, $master->fresh()->recording_version);
            $masterReviewer = $this->masterOwnershipReviewer($tenant);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            app(SaveMasterOwnership::class)->execute($actor, $tenant, $master->id, [...$masterValues, 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '100']], 'version' => 2]);
            $masterRequest = $this->masterOwnershipRequest($master);
            $masterRequest['conditions'][0]['decision'] = 'satisfied';
            $this->masterOwnershipTransition($masterReviewer, $tenant, $master, false, $masterRequest);
            $this->masterOwnershipTransition($masterReviewer, $tenant, $master, true);
            $this->assertSame('active', $master->fresh()->status);

            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
            $sourceRevision = DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $ownership->id)->where('version', $ownership->fresh()->version)->value('id');
            $adminValues = ['administrator_party_id' => $organization->id, 'percentage' => '50', 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->toDateString(), 'end_mode' => 'open', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [$version->id], 'requirements' => [['document_version_id' => $version->id, 'code' => 'signature', 'description' => 'Requisito documental del mandato sintético']]];
            $administration = app(SaveCompositionAdministration::class)->execute($actor, $tenant, null, [...$adminValues, 'source_revision_id' => $sourceRevision, 'mandant_party_id' => $party->id]);
            app(SaveCompositionAdministration::class)->execute($actor, $tenant, $administration->id, [...$adminValues, 'percentage' => '33.333333', 'version' => 1]);
            $this->assertSame('draft', $administration->fresh()->status);
            $this->assertSame('100.000000', $administration->fresh()->source_percentage);
            $this->assertDatabaseCount('composition_administration_revisions', 2);
            $this->assertDatabaseCount('composition_administration_requirements', 2);

            $administrationReviewer = $this->administrationReviewer($tenant);
            $administrationRequest = $this->administrationRequest($administration);
            $administrationRequest['conditions'][0]['decision'] = 'satisfied';
            $this->administrationTransition($administrationReviewer, $tenant, $administration, false, $administrationRequest);
            $this->administrationTransition($administrationReviewer, $tenant, $administration, true);
            $this->assertSame('active', $administration->fresh()->status);
            $this->assertDatabaseCount('composition_administration_reviews', 1);
            $this->assertDatabaseCount('composition_administration_activations', 1);

            $before = DB::table('audit_events')->orderBy('id')->get()->toJson();

            $forbidden = [
                'UPDATE composition_administration_reviews SET actor_id=actor_id', 'DELETE FROM composition_administration_reviews', 'TRUNCATE composition_administration_reviews',
                'ALTER TABLE composition_administration_reviews DISABLE TRIGGER composition_administration_reviews_immutable',
                'UPDATE composition_administration_activations SET actor_id=actor_id', 'DELETE FROM composition_administration_activations', 'TRUNCATE composition_administration_activations',
                'ALTER TABLE composition_administration_activations DISABLE TRIGGER composition_administration_activations_immutable',
                'DROP FUNCTION validate_composition_administration_activation()',

                'UPDATE composition_administration_revisions SET id=id', 'DELETE FROM composition_administration_revisions', 'TRUNCATE composition_administration_revisions',
                'ALTER TABLE composition_administration_revisions DISABLE TRIGGER composition_administration_revisions_immutable',
                'UPDATE composition_administration_countries SET id=id', 'DELETE FROM composition_administration_countries', 'TRUNCATE composition_administration_countries',
                'ALTER TABLE composition_administration_countries DISABLE TRIGGER composition_administration_countries_immutable',
                'UPDATE composition_administration_evidence SET id=id', 'DELETE FROM composition_administration_evidence', 'TRUNCATE composition_administration_evidence',
                'ALTER TABLE composition_administration_evidence DISABLE TRIGGER composition_administration_evidence_immutable',
                'UPDATE composition_administration_requirements SET id=id', 'DELETE FROM composition_administration_requirements', 'TRUNCATE composition_administration_requirements',
                'ALTER TABLE composition_administration_requirements DISABLE TRIGGER composition_administration_requirements_immutable',
                'DROP FUNCTION check_administration_revision_set()',

                'UPDATE composition_ownership_requirements SET code=code', 'DELETE FROM composition_ownership_requirements', 'TRUNCATE composition_ownership_requirements',
                'UPDATE composition_ownership_reviews SET actor_id=actor_id', 'DELETE FROM composition_ownership_reviews', 'TRUNCATE composition_ownership_reviews',
                'UPDATE composition_ownership_activations SET actor_id=actor_id', 'DELETE FROM composition_ownership_activations', 'TRUNCATE composition_ownership_activations',
                'ALTER TABLE composition_ownership_reviews DISABLE TRIGGER composition_ownership_reviews_immutable',
                'DROP FUNCTION validate_ownership_activation()',

                "UPDATE composition_ownership_revisions SET snapshot='{}'", 'DELETE FROM composition_ownership_revisions', 'TRUNCATE composition_ownership_revisions',
                'UPDATE composition_ownership_holders SET percentage=100', 'DELETE FROM composition_ownership_holders', 'TRUNCATE composition_ownership_holders',
                'UPDATE composition_ownership_countries SET country_code=country_code', 'DELETE FROM composition_ownership_countries', 'TRUNCATE composition_ownership_countries',
                'UPDATE composition_ownership_evidence SET revision_id=revision_id', 'DELETE FROM composition_ownership_evidence', 'TRUNCATE composition_ownership_evidence',
                'ALTER TABLE composition_ownership_revisions DISABLE TRIGGER composition_ownership_revisions_immutable',
                'DROP FUNCTION check_ownership_revision_set()',
                "UPDATE ownership_territory_codes SET name='Forged'",

                "UPDATE party_relationship_revisions SET snapshot='{}'", 'DELETE FROM party_relationship_revisions', 'TRUNCATE party_relationship_revisions',
                "UPDATE party_affiliation_revisions SET snapshot='{}'", 'DELETE FROM party_affiliation_revisions', 'TRUNCATE party_affiliation_revisions',
                'UPDATE party_relationship_evidence SET revision_id=revision_id', 'DELETE FROM party_relationship_evidence', 'TRUNCATE party_relationship_evidence',
                'UPDATE party_affiliation_evidence SET revision_id=revision_id', 'DELETE FROM party_affiliation_evidence', 'TRUNCATE party_affiliation_evidence',
                'ALTER TABLE party_relationship_revisions DISABLE TRIGGER party_relationship_revisions_immutable',
                'ALTER TABLE party_affiliation_evidence DISABLE TRIGGER party_affiliation_evidence_immutable',
                'DROP FUNCTION check_relationship_evidence_set()',

                "UPDATE release_revisions SET snapshot = '{}'", 'DELETE FROM release_revisions', 'TRUNCATE release_revisions',
                'ALTER TABLE release_revisions DISABLE TRIGGER release_revision_immutable',
                'UPDATE resource_grants SET release_id = NULL',
                "UPDATE recording_revisions SET snapshot = '{}'", 'DELETE FROM recording_revisions', 'TRUNCATE recording_revisions',
                "UPDATE artist_profile_revisions SET snapshot = '{}'", 'DELETE FROM artist_profile_revisions', 'TRUNCATE artist_profile_revisions',
                'ALTER TABLE recording_revisions DISABLE TRIGGER recording_revision_immutable',
                'ALTER TABLE artist_profile_revisions DISABLE TRIGGER artist_revision_immutable',
                "UPDATE work_revisions SET snapshot = '{}'", 'DELETE FROM work_revisions', 'TRUNCATE work_revisions',
                'ALTER TABLE work_revisions DISABLE TRIGGER work_revision_immutable',
                "UPDATE contributor_roles SET name = 'Forged'",

                "UPDATE resource_grants SET projection = 'metadata'",
                "UPDATE resource_invitations SET recipient_email = 'forged@example.invalid'",
                'DELETE FROM resource_grants',
                'DELETE FROM resource_invitations',
                'TRUNCATE resource_grants',
                'ALTER TABLE resource_grants DISABLE TRIGGER resource_grant_history',
                'DROP FUNCTION protect_resource_access()',
                "UPDATE document_versions SET sha256 = 'forged'",
                'DELETE FROM document_versions',
                'TRUNCATE document_versions',
                'ALTER TABLE document_versions DISABLE TRIGGER document_version_immutable',
                'DROP FUNCTION protect_document_version()',
                "UPDATE tenant_party_revisions SET snapshot = '{}'",
                'DELETE FROM tenant_party_revisions',
                'TRUNCATE tenant_party_revisions',
                'ALTER TABLE tenant_party_revisions DISABLE TRIGGER party_revision_immutable',
                'DROP FUNCTION reject_party_revision_mutation()',
                "UPDATE business_types SET name = 'forged'",
                "UPDATE audit_events SET action = 'forged'",
                'DELETE FROM audit_events',
                'TRUNCATE audit_events',
                'ALTER TABLE audit_events DISABLE TRIGGER audit_append_only',
                'DROP TABLE audit_events',
                'DROP FUNCTION reject_audit_mutation()',
                'SET ROLE "'.str_replace('"', '""', $original['username']).'"',
                'SET session_replication_role = replica',
                "INSERT INTO audit_events (id,tenant_id,actor_id,actor_type,action,resource_type,resource_id,changes,occurred_at) VALUES ('".Str::uuid()."','{$tenant->id}',NULL,'migration','forged','role','".Str::uuid()."','{}',now())",
            ];
            foreach (['revisions', 'holders', 'countries', 'evidence', 'requirements', 'reviews', 'activations'] as $kind) {
                $table = 'master_ownership_'.$kind;
                array_push($forbidden, "UPDATE {$table} SET tenant_id=tenant_id", "DELETE FROM {$table}", "TRUNCATE {$table}", "ALTER TABLE {$table} DISABLE TRIGGER {$table}_immutable");
            }
            $forbidden[] = 'DROP FUNCTION check_master_ownership_revision_set()';
            $forbidden[] = 'DROP FUNCTION validate_master_ownership_activation()';
            foreach ($forbidden as $sql) {
                try {
                    DB::statement($sql);
                    $this->fail('Runtime accepted a forbidden operation: '.$sql);
                } catch (QueryException $exception) {
                    $this->assertSame('42501', $exception->errorInfo[0], $sql);
                }
            }
            $this->assertSame($before, DB::table('audit_events')->orderBy('id')->get()->toJson());
            $this->assertSame($role, DB::selectOne('SELECT session_user AS name')->name);
        } finally {
            app(TenantContext::class)->clear();
            Storage::disk('documents')->deleteDirectory('tenants');
            DB::purge('pgsql');
            config(['database.connections.pgsql' => $original]);
            if ($created) {
                // The ephemeral role owns no objects. Revoke its grants, then
                // remove only this generated test login, never the migration role.
                $migration->unprepared("DROP OWNED BY {$role}; DROP ROLE {$role}");
            }
            DB::purge('governance_migration');
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
        }
    }
}
