<?php

namespace Tests\Feature\Workspaces;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveArtistProfile;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\IdentityAccess\Actions\CreateWorkspace;
use App\Modules\IdentityAccess\Actions\InvitationRoles;
use App\Modules\IdentityAccess\Actions\ShareDocumentVersion;
use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\TeamInvitation;
use App\Modules\IdentityAccess\Queries\DocumentGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Actions\SaveMasterOwnership;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Models\CompositionOwnership;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\AdministrationFixtures;
use Tests\Support\AdministrationReviewFixtures;
use Tests\Support\MasterOwnershipReviewFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\SyntheticDocumentEnvironment;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class WorkspaceConcurrencyTest extends TestCase
{
    use AdministrationFixtures, AdministrationReviewFixtures, MasterOwnershipReviewFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Real commits must be visible to subprocesses. A dedicated fresh test
        // schema replaces transactional fixtures for these race tests.
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    protected function tearDown(): void
    {
        try {
            $this->artisan('migrate:fresh')->assertSuccessful();
        } finally {
            RefreshDatabaseState::$migrated = false;
            parent::tearDown();
        }
    }

    private function race(array $operations): array
    {
        $directory = sys_get_temp_dir().'/ascanio-race-'.Str::uuid();
        mkdir($directory, 0700);
        $connection = config('database.connections.pgsql');
        $env = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'ascanio_test', 'DB_URL' => '',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ];
        $processes = [];

        try {
            foreach ($operations as $index => $operation) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/workspace-race.php'), ...$operation, $directory, (string) $index], base_path(), $env, timeout: 25);
                $process->start();
                $processes[] = $process;
            }

            $deadline = microtime(true) + 15;

            while (count(glob($directory.'/*.ready')) !== count($operations)) {
                if (microtime(true) > $deadline) {
                    $this->fail('Subprocesses failed to reach the race barrier.');
                }

                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        $this->fail($process->getErrorOutput());
                    }
                }

                usleep(10000);
            }

            file_put_contents($directory.'/go', 'go');
            $results = [];

            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertJson($process->getOutput(), $process->getOutput());
                $results[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }

            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            }

            rmdir($directory);
        }
    }

    public function test_concurrent_recording_and_artist_edits_preserve_one_winner_per_revision(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'catalog.recording.update', 'catalog.artist_profile.view', 'catalog.artist_profile.update']);
        foreach (['recording', 'artist'] as $kind) {
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
            $record = $kind === 'recording'
                ? app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Concurrent recording', 'contributors' => []])
                : app(SaveArtistProfile::class)->execute($owner, $tenant, null, ['name' => 'Concurrent artist', 'kind' => 'group', 'aliases' => [], 'members' => []]);
            $results = $this->race([['edit-'.$kind, $owner->id, $tenant->id, $record->id], ['edit-'.$kind, $editor->id, $tenant->id, $record->id]]);
            $outcomes = array_column($results, 'result');
            sort($outcomes);
            $this->assertSame(['denied', 'ok'], $outcomes);
            $this->assertSame(2, $record->fresh()->version);
            $this->assertSame(2, DB::table($kind === 'recording' ? 'recording_revisions' : 'artist_profile_revisions')->count());
        }
    }

    public function test_concurrent_release_edits_keep_one_revision_winner_and_coherent_track_order(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.release.view', 'catalog.release.update', 'catalog.recording.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $recording = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Race source', 'contributors' => []]);
        $release = app(SaveRelease::class)->execute($owner, $tenant, null, ['title' => 'Race release', 'tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1]]]);
        $id = DB::table('release_recordings')->value('id');
        $results = $this->race([['edit-release', $owner->id, $tenant->id, $release->id], ['edit-release', $editor->id, $tenant->id, $release->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $release->fresh()->version);
        $this->assertSame(2, DB::table('release_revisions')->count());
        $track = DB::table('release_recordings')->sole();
        $this->assertSame($id, $track->id);
        $this->assertSame(2, $track->disc_number);
        $this->assertSame(1, $track->position);
        $this->assertSame('Race source', $track->recording_title);
    }

    public function test_concurrent_party_connections_have_one_winner_and_immutable_revision_per_version(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'parties.view', 'parties.view_private', 'parties.relationship.view', 'parties.relationship.update', 'parties.affiliation.view', 'parties.affiliation.update']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $person = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Race person', 'identifiers' => [], 'business_type_codes' => []]);
        $org = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Race organization', 'identifiers' => [], 'business_type_codes' => []]);
        foreach (ConnectionKind::cases() as $kind) {
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
            $values = $kind === ConnectionKind::Relationship ? ['representative_id' => $org->id, 'represented_id' => $person->id, 'relationship_type' => 'management', 'scope_kind' => 'party'] : ['tenant_party_id' => $person->id, 'organization_id' => $org->id, 'affiliation_type' => 'publisher'];
            $record = app(SavePartyConnection::class)->execute($owner, $tenant, $kind, null, $values);
            $results = $this->race([['edit-'.$kind->value, $owner->id, $tenant->id, $record->id], ['edit-'.$kind->value, $editor->id, $tenant->id, $record->id]]);
            $outcomes = array_column($results, 'result');
            sort($outcomes);
            $this->assertSame(['denied', 'ok'], $outcomes);
            $this->assertSame(2, $record->fresh()->version);
            $this->assertSame(2, DB::table($kind->revisions())->count());
        }
    }

    public function test_concurrent_review_and_overlapping_activation_have_one_winner(): void
    {
        [$owner,$tenant,$record,$one,$document,$values] = $this->ownershipScenario();
        $two = $this->ownershipReviewer($tenant);
        $this->enableMfa($one);
        $this->enableMfa($two);
        $results = $this->race([['confirm-ownership', $one->id, $tenant->id, $record->id], ['confirm-ownership', $two->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('composition_ownership_reviews', 1);
        $this->selectOwnershipActor($owner, $tenant);
        $other = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, $values);
        $this->ownershipTransition($one, $tenant, $other);
        // Use new accounts/steps for activation after the confirmation race.
        $three = $this->ownershipReviewer($tenant);
        $four = $this->ownershipReviewer($tenant);
        $this->enableMfa($three);
        $this->enableMfa($four);
        $results = $this->race([['activate-ownership', $three->id, $tenant->id, $record->id], ['activate-ownership', $four->id, $tenant->id, $other->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('composition_ownership_activations', 1);
        $this->assertSame(1, CompositionOwnership::query()->where('status', 'active')->count());
    }

    public function test_concurrent_master_review_and_overlapping_activation_have_one_winner(): void
    {
        [$owner,$tenant,$record,$one,$document,$values] = $this->masterOwnershipScenario();
        $two = $this->masterOwnershipReviewer($tenant);
        $this->enableMfa($one);
        $this->enableMfa($two);
        $results = $this->race([['confirm-master-ownership', $one->id, $tenant->id, $record->id], ['confirm-master-ownership', $two->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('master_ownership_reviews', 1);
        $this->selectMasterOwnershipActor($owner, $tenant);
        $other = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, $values);
        $this->masterOwnershipTransition($one, $tenant, $other);
        // Use new accounts/steps for activation after the confirmation race.
        $three = $this->masterOwnershipReviewer($tenant);
        $four = $this->masterOwnershipReviewer($tenant);
        $this->enableMfa($three);
        $this->enableMfa($four);
        $results = $this->race([['activate-master-ownership', $three->id, $tenant->id, $record->id], ['activate-master-ownership', $four->id, $tenant->id, $other->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('master_ownership_activations', 1);
        $this->assertSame(1, MasterOwnership::query()->where('status', 'active')->count());
    }

    public function test_concurrent_administration_review_and_overlapping_partial_activation_have_one_winner(): void
    {
        [$owner, $tenant, $record, $one, $document, $values] = $this->administrationReviewScenario();
        $two = $this->administrationReviewer($tenant);
        $this->enableMfa($one);
        $this->enableMfa($two);
        $results = $this->race([['confirm-administration', $one->id, $tenant->id, $record->id], ['confirm-administration', $two->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('composition_administration_reviews', 1);
        $other = $this->administrationSave($owner, $tenant, $values);
        $this->administrationTransition($one, $tenant, $other);
        $three = $this->administrationReviewer($tenant);
        $four = $this->administrationReviewer($tenant);
        $this->enableMfa($three);
        $this->enableMfa($four);
        $results = $this->race([['activate-administration', $three->id, $tenant->id, $record->id], ['activate-administration', $four->id, $tenant->id, $other->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertDatabaseCount('composition_administration_activations', 1);
        $this->assertSame(1, CompositionAdministration::where('status', 'active')->count());
    }

    public function test_concurrent_ownership_edits_commit_one_complete_immutable_revision(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.work.view', 'parties.view', 'rights.composition.view', 'rights.composition.update']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Ownership race', 'alternate_titles' => [], 'contributors' => []]);
        $record = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, ['work_id' => $work->id, 'holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null]);
        $results = $this->race([['edit-ownership', $owner->id, $tenant->id, $record->id], ['edit-ownership', $editor->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertDatabaseCount('composition_ownership_revisions', 2);
        $latest = DB::table('composition_ownership_revisions')->where('version', 2)->sole();
        $snapshot = json_decode($latest->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('worldwide', $snapshot['territory_mode']);
        $this->assertSame('open', $snapshot['end_mode']);
        $this->assertContains($latest->recorded_by, [$owner->id, $editor->id]);
    }

    public function test_concurrent_master_ownership_edits_commit_one_complete_immutable_revision(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.update']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $work = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Ownership race', 'contributors' => []]);
        $record = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, ['recording_id' => $work->id, 'holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null]);
        $results = $this->race([['edit-master-ownership', $owner->id, $tenant->id, $record->id], ['edit-master-ownership', $editor->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertDatabaseCount('master_ownership_revisions', 2);
        $latest = DB::table('master_ownership_revisions')->where('version', 2)->sole();
        $snapshot = json_decode($latest->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('worldwide', $snapshot['territory_mode']);
        $this->assertSame('open', $snapshot['end_mode']);
        $this->assertContains($latest->recorded_by, [$owner->id, $editor->id]);
    }

    public function test_concurrent_administration_edits_commit_one_complete_revision_without_changing_source(): void
    {
        [$owner, $tenant, $source, $reviewer, $document, $mandant, $administrator, $values] = $this->administrationScenario();
        $record = $this->administrationSave($owner, $tenant, $values);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.work.view', 'parties.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.update']);
        $before = DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson();
        $results = $this->race([['edit-administration', $owner->id, $tenant->id, $record->id], ['edit-administration', $editor->id, $tenant->id, $record->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertDatabaseCount('composition_administration_revisions', 2);
        $latest = DB::table('composition_administration_revisions')->where('version', 2)->sole();
        $snapshot = json_decode($latest->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('33.333333', $snapshot['percentage']);
        $this->assertSame($values['source_revision_id'], $snapshot['source']['revision_id']);
        $this->assertSame('60.000000', $snapshot['base_percentage']);
        $this->assertContains($latest->recorded_by, [$owner->id, $editor->id]);
        $this->assertSame($before, DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson());
    }

    public function test_concurrent_work_edits_keep_one_success_and_one_stale_rejection(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.work.view', 'catalog.work.update']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $party = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Crédito sintético', 'business_type_codes' => [], 'identifiers' => []]);
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Obra concurrente', 'alternate_titles' => [], 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'composer']]]);
        $results = $this->race([['edit-work', $owner->id, $tenant->id, $work->id], ['edit-work', $editor->id, $tenant->id, $work->id]]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $work->fresh()->version);
        $this->assertSame(2, DB::table('work_revisions')->where('work_id', $work->id)->count());
        $this->assertSame(1, DB::table('work_contributors')->where('work_id', $work->id)->count());
    }

    public function test_two_concurrent_creations_with_one_key_create_one_atomic_workspace(): void
    {
        $user = User::factory()->create();
        $token = (string) Str::uuid();
        $operation = ['create', $user->id, '-', $token];
        $results = $this->race([$operation, $operation]);
        $this->assertSame('ok', $results[0]['result']);
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('tenant_memberships', 1);
        $this->assertDatabaseCount('parties', 1);
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_concurrent_owner_revocations_preserve_one_active_owner(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $tenant = $this->workspaceFor($first);
        $firstMembership = $tenant->memberships()->sole();
        $secondMembership = $this->memberFor($tenant, $second, CreateWorkspace::CAPABILITIES, owner: true);
        $this->enableMfa($first);
        $this->enableMfa($second);
        $results = $this->race([
            ['revoke', $first->id, $tenant->id, $secondMembership->id],
            ['revoke', $second->id, $tenant->id, $firstMembership->id],
        ]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(1, $tenant->memberships()->where('is_owner', true)->where('status', 'active')->count());
    }

    public function test_concurrent_account_suspensions_cannot_disable_both_owners(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $tenant = $this->workspaceFor($first);
        $this->memberFor($tenant, $second, CreateWorkspace::CAPABILITIES, owner: true);
        $results = $this->race([
            ['suspend', $first->id, $tenant->id, '-'],
            ['suspend', $second->id, $tenant->id, '-'],
        ]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(1, User::query()->whereIn('id', [$first->id, $second->id])->where('status', 'active')->count());
        $this->assertDatabaseCount('tenants', 1);
    }

    public function test_foundation_migrations_roll_back_and_reapply_without_rewriting_scaffold_history(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 16])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('tenants'));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasColumn('users', 'status'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('tenants'));
    }

    public function test_two_concurrent_transfers_from_one_owner_cannot_duplicate_governance(): void
    {
        $owner = $this->enableMfa(User::factory()->create());
        $tenant = $this->workspaceFor($owner);
        $first = $this->memberFor($tenant, $this->enableMfa(User::factory()->create()));
        $second = $this->memberFor($tenant, $this->enableMfa(User::factory()->create()));
        $results = $this->race([
            ['transfer', $owner->id, $tenant->id, $first->id],
            ['transfer', $owner->id, $tenant->id, $second->id],
        ]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(1, $tenant->memberships()->where('is_owner', true)->where('status', 'active')->count());
        $this->assertDatabaseCount('audit_events', 3);
    }

    public function test_transfer_racing_recipient_self_revocation_preserves_an_active_owner(): void
    {
        $owner = $this->enableMfa(User::factory()->create());
        $tenant = $this->workspaceFor($owner);
        $recipient = $this->enableMfa(User::factory()->create());
        $target = $this->memberFor($tenant, $recipient, ['tenant.view', 'tenant.members.revoke'], delegable: true);
        $results = $this->race([
            ['transfer', $owner->id, $tenant->id, $target->id],
            ['revoke', $recipient->id, $tenant->id, $target->id],
        ]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(1, $tenant->memberships()->where('is_owner', true)->where('status', 'active')->count());
    }

    public function test_two_party_edits_of_one_version_preserve_one_winner_and_both_historical_snapshots(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
        $party = app(SaveTenantParty::class)->execute($owner, $tenant, null, [
            'kind' => 'person', 'display_name' => 'Nombre original', 'business_type_codes' => [], 'identifiers' => [],
        ]);
        app(TenantContext::class)->clear();
        $operation = ['edit-party', $owner->id, $tenant->id, $party->id];
        $results = $this->race([$operation, $operation]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame(2, $party->fresh()->version);
        $this->assertDatabaseCount('tenant_party_revisions', 2);
        $first = DB::table('tenant_party_revisions')->where('tenant_id', $tenant->id)->where('version', 1)->sole();
        $this->assertSame('Nombre original', json_decode($first->snapshot, true)['display_name']);
        $this->assertSame(1, DB::table('audit_events')->where('tenant_id', $tenant->id)->where('action', 'party.updated')->count());
    }

    public function test_two_concurrent_document_appends_cannot_overwrite_an_original_or_reuse_a_version_number(): void
    {
        SyntheticDocumentEnvironment::configure();
        try {
            $owner = User::factory()->create();
            $tenant = $this->workspaceFor($owner);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
            $first = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, [
                'title' => 'Original document', 'upload_key' => (string) Str::uuid(),
            ], UploadedFile::fake()->createWithContent('original.txt', 'Frozen original bytes'));
            app(TenantContext::class)->clear();
            $operation = ['append-document', $owner->id, $tenant->id, $first->document_id];
            $results = $this->race([$operation, $operation]);
            $outcomes = array_column($results, 'result');
            sort($outcomes);
            $this->assertSame(['denied', 'ok'], $outcomes);
            $this->assertDatabaseCount('document_versions', 2);
            $this->assertSame([1, 2], DB::table('document_versions')->where('tenant_id', $tenant->id)->orderBy('number')->pluck('number')->all());
            $this->assertSame('Frozen original bytes', Storage::disk('documents')->get($first->storage_path));
        } finally {
            Storage::disk('documents')->deleteDirectory('tenants');
        }
    }

    public function test_two_different_tenants_cannot_race_past_the_shared_managed_file_budget(): void
    {
        SyntheticDocumentEnvironment::configure();
        try {
            $first = User::factory()->create();
            $second = User::factory()->create();
            $a = $this->workspaceFor($first);
            $b = $this->workspaceFor($second);
            $results = $this->race([
                ['admit-document', $first->id, $a->id, '-'],
                ['admit-document', $second->id, $b->id, '-'],
            ]);
            $outcomes = array_column($results, 'result');
            sort($outcomes);
            $this->assertSame(['denied', 'ok'], $outcomes);
            $this->assertDatabaseCount('document_versions', 1);
            $this->assertSame(60, (int) DB::table('document_versions')->sum('size_bytes'));
        } finally {
            Storage::disk('documents')->deleteDirectory('tenants');
        }
    }

    private function invitationFixture(User $owner, $tenant, User $recipient)
    {
        $invitation = TeamInvitation::create([
            'tenant_id' => $tenant->id, 'inviter_id' => $owner->id, 'recipient_email' => $recipient->email,
            'source_membership_id' => $source = $tenant->memberships()->where('user_id', $owner->id)->sole()->id,
            'source_access_version' => $tenant->memberships()->whereKey($source)->sole()->access_version,
            'token_hash' => hash('sha256', random_bytes(32)), 'expires_at' => now()->addDay(),
        ]);
        $role = Role::create(['tenant_id' => $tenant->id, 'code' => (string) Str::uuid(), 'name' => 'Race viewer']);
        DB::table('role_permissions')->insert([
            'tenant_id' => $tenant->id, 'role_id' => $role->id,
            'permission_id' => Permission::query()->where('code', 'tenant.view')->sole()->id,
        ]);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        app(InvitationRoles::class)->attach($owner, $tenant, $invitation, [['role_id' => $role->id, 'scope' => 'tenant']]);
        app(TenantContext::class)->clear();

        return $invitation;
    }

    public function test_two_invitation_acceptances_consume_once_and_create_one_membership(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $recipient = User::factory()->create();
        $invitation = $this->invitationFixture($owner, $tenant, $recipient);
        $operation = ['accept-invite', $recipient->id, $tenant->id, $invitation->id];
        $results = $this->race([$operation, $operation]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertSame(1, $tenant->memberships()->where('user_id', $recipient->id)->count());
        $this->assertDatabaseCount('membership_roles', 2);
    }

    public function test_invitation_acceptance_racing_revocation_has_one_consistent_outcome(): void
    {
        $owner = $this->enableMfa(User::factory()->create());
        $tenant = $this->workspaceFor($owner);
        $recipient = User::factory()->create();
        $invitation = $this->invitationFixture($owner, $tenant, $recipient);
        $results = $this->race([
            ['accept-invite', $recipient->id, $tenant->id, $invitation->id],
            ['revoke-invite', $owner->id, $tenant->id, $invitation->id],
        ]);
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['denied', 'ok'], $outcomes);
        $this->assertSame($invitation->fresh()->status === 'accepted' ? 1 : 0, $tenant->memberships()->where('user_id', $recipient->id)->count());
    }

    public function test_resource_invitation_is_consumed_once_and_concurrent_revocation_leaves_no_access(): void
    {
        SyntheticDocumentEnvironment::configure();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $recipient = User::factory()->create();
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
        $version = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, [
            'title' => 'Synthetic concurrent share', 'upload_key' => (string) Str::uuid(),
        ], UploadedFile::fake()->createWithContent('race-share.txt', 'Synthetic race share'));
        try {
            $proof = $this->proofFor($owner);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
            $invitation = app(ShareDocumentVersion::class)->invite($owner, $tenant, $version->document_id, $version->id, $recipient->email, 'file', 7, $proof);
            $operation = ['accept-resource', $recipient->id, $tenant->id, $invitation->id];
            $outcomes = array_column($this->race([$operation, $operation]), 'result');
            sort($outcomes);
            $this->assertSame(['denied', 'ok'], $outcomes);
            $this->assertDatabaseCount('resource_grants', 1);
            $this->assertSame(1, DB::table('audit_events')->where('action', 'resource_invitation.accepted')->count());
            $proof = $this->proofFor($owner);
            app(TenantContext::class)->establish($tenant, $tenant->memberships()->sole());
            $next = app(ShareDocumentVersion::class)->invite($owner, $tenant, $version->document_id, $version->id, $recipient->email, 'file', 7, $proof);
            $outcomes = array_column($this->race([
                ['accept-resource', $recipient->id, $tenant->id, $next->id],
                ['revoke-resource', $owner->id, $tenant->id, $next->id],
            ]), 'result');
            $this->assertContains('ok', $outcomes);
            $this->assertFalse(app(DocumentGrantAccess::class)->query($recipient)->where('resource_grants.invitation_id', $next->id)->exists());
            $this->assertSame(1, $tenant->memberships()->count());
        } finally {
            Storage::disk('documents')->deleteDirectory('tenants');
        }
    }
}
