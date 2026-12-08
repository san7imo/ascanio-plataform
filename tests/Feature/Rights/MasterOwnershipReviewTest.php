<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Rights\Actions\ReviewMasterOwnership;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Actions\SaveMasterOwnership;
use App\Modules\Rights\Models\MasterOwnership;
use App\Modules\Rights\Queries\MasterOwnershipReadiness;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MasterOwnershipReviewFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class MasterOwnershipReviewTest extends TestCase
{
    use MasterOwnershipReviewFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_distinct_reviewer_confirms_exact_version_then_activates_with_fresh_mfa(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->masterOwnershipScenario();
        $this->actingAs($reviewer)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_review', true)->where('record.can_activate', false)->where('record.is_preparer', false));
        $request = $this->masterOwnershipRequest($record);
        $proof = $this->sensitiveData($reviewer);
        $this->post(route('master-ownerships.review', [$tenant, $record]), [...$request, ...$proof])->assertRedirect();
        $this->assertSame('confirmed', $record->fresh()->status);
        $this->assertDatabaseCount('master_ownership_reviews', 1);
        $this->assertDatabaseCount('master_ownership_activations', 0);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false)->where('record.can_activate', true)->where('reviews.data.0.decision', 'confirmed'));
        $activation = $this->masterOwnershipRequest($record, true);
        $this->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$activation, ...$proof])->assertUnprocessable()->assertJsonValidationErrors('code');
        $newProof = $this->sensitiveData($reviewer);
        $this->post(route('master-ownerships.activate', [$tenant, $record]), [...$activation, ...$newProof])->assertRedirect();
        $this->assertSame('active', $record->fresh()->status);
        $this->assertDatabaseCount('master_ownership_activations', 1);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('resource_grants', 0);
        $this->assertDatabaseCount('recording_contributors', 0);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('record')->missing('reviews')->missing('workspace')->missing('auth'));
    }

    public function test_creator_and_every_editor_are_excluded_even_if_owner_or_newly_granted_all_capabilities(): void
    {
        [$owner,$tenant,$record,$reviewer,$document,$values] = $this->masterOwnershipScenario();
        $this->actingAs($owner)->postJson(route('master-ownerships.review', [$tenant, $record]), [...$this->masterOwnershipRequest($record), ...$this->sensitiveData($owner)])->assertForbidden();
        $editor = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.update', 'rights.master.confirm', 'rights.master.activate', 'documents.view', 'documents.download']);
        $this->selectMasterOwnershipActor($editor, $tenant);
        unset($values['recording_id']);
        $values['version'] = 1;
        app(SaveMasterOwnership::class)->execute($editor, $tenant, $record->id, $values);
        $this->actingAs($editor)->postJson(route('master-ownerships.review', [$tenant, $record]), [...$this->masterOwnershipRequest($record), ...$this->sensitiveData($editor)])->assertForbidden();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $this->actingAs($owner)->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($owner)])->assertForbidden();
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_incomplete_drafts_cannot_confirm_and_observations_do_not_freeze_content(): void
    {
        [$owner,$tenant,$record,$reviewer,$document,$values] = $this->masterOwnershipScenario(['holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified']);
        $this->actingAs($reviewer)->postJson(route('master-ownerships.review', [$tenant, $record]), [...$this->masterOwnershipRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('readiness');
        $observed = $this->masterOwnershipRequest($record);
        $observed['decision'] = 'observed';
        foreach ($observed['conditions'] as &$condition) {
            $condition['decision'] = 'pending';
        }unset($condition);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, false, $observed);
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertDatabaseCount('master_ownership_reviews', 1);
        $this->selectMasterOwnershipActor($owner, $tenant);
        unset($values['recording_id']);
        $values['version'] = 1;
        app(SaveMasterOwnership::class)->execute($owner, $tenant, $record->id, $values);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame('observed', DB::table('master_ownership_reviews')->value('decision'));
        $this->actingAs($reviewer)->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable();
    }

    public function test_source_requirements_cannot_be_waived_and_every_exact_source_requires_explicit_decisions(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->selectMasterOwnershipActor($owner, $tenant);
        unset($values['recording_id']);
        $values['version'] = 1;
        $values['requirements'] = [['document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Esta fuente sintética exige documento firmado.']];
        app(SaveMasterOwnership::class)->execute($owner, $tenant, $record->id, $values);
        $this->actingAs($reviewer);
        foreach (['not_applicable', 'pending'] as $decision) {
            $r = $this->masterOwnershipRequest($record);
            $r['conditions'][0]['decision'] = $decision;
            $this->postJson(route('master-ownerships.review', [$tenant, $record]), [...$r, ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conditions');
        }
        $r = $this->masterOwnershipRequest($record);
        $r['conditions'][0]['decision'] = 'satisfied';
        $r['conditions'][0]['justification'] = 'En la fuente sintética se registra la evidencia exigida para esta prueba.';
        $bad = $r;
        array_pop($bad['conditions']);
        $this->postJson(route('master-ownerships.review', [$tenant, $record]), [...$bad, ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        $this->masterOwnershipTransition($reviewer, $tenant, $record, false, $r);
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_missing_corrupt_or_blocked_bytes_and_lost_document_permissions_block_current_operations(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc] = $this->masterOwnershipScenario();
        $metadataOnly = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'rights.master.confirm', 'documents.view']);
        $this->actingAs($metadataOnly)->postJson(route('master-ownerships.review', [$tenant, $record]), [...$this->masterOwnershipRequest($record), ...$this->sensitiveData($metadataOnly)])->assertForbidden();
        $original = Storage::disk('documents')->get($doc->storage_path);
        Storage::disk('documents')->put($doc->storage_path, 'Corrupt synthetic bytes');
        $this->actingAs($reviewer)->postJson(route('master-ownerships.review', [$tenant, $record]), [...$this->masterOwnershipRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        Storage::disk('documents')->put($doc->storage_path, $original);
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        Storage::disk('documents')->delete($doc->storage_path);
        $this->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->assertSame('confirmed', $record->fresh()->status);
        $this->assertDatabaseCount('master_ownership_activations', 0);
        $tenant->memberships()->where('user_id', $reviewer->id)->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertNotFound();
    }

    public function test_stale_or_forged_revision_and_idempotency_key_reuse_cannot_change_confirmed_payload(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->masterOwnershipScenario();
        $r = $this->masterOwnershipRequest($record);
        $this->actingAs($reviewer);
        foreach (['revision_id' => (string) Str::uuid(), 'payload_sha256' => str_repeat('0', 64), 'version' => 2, 'tenant_id' => (string) Str::uuid(), 'actor_id' => $owner->id] as $key => $value) {
            $this->postJson(route('master-ownerships.review', [$tenant, $record]), [...$r, $key => $value, ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        }
        $this->selectMasterOwnershipActor($reviewer, $tenant);
        $proof = $this->proofFor($reviewer);
        app(ReviewMasterOwnership::class)->execute($reviewer, $tenant, $record->id, $r, $proof);
        app(ReviewMasterOwnership::class)->execute($reviewer, $tenant, $record->id, $r, $proof);
        $this->assertDatabaseCount('master_ownership_reviews', 1);
        $bad = $r;
        $bad['justification'] = 'Otra decisión que intenta reutilizar la misma solicitud.';
        $this->postJson(route('master-ownerships.review', [$tenant, $record]), [...$bad, ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $a = $this->masterOwnershipRequest($record, true);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true, $a);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true, $a);
        $this->assertDatabaseCount('master_ownership_activations', 1);
    }

    public function test_future_expired_and_overlapping_scopes_are_blocked_and_disjoint_territories_can_activate(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true);
        $this->selectMasterOwnershipActor($owner, $tenant);
        $second = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, $values);
        $this->masterOwnershipTransition($reviewer, $tenant, $second);
        $this->actingAs($reviewer)->postJson(route('master-ownerships.activate', [$tenant, $second]), [...$this->masterOwnershipRequest($second, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        $today = now()->setTimezone($tenant->timezone);
        foreach ([['valid_from' => $today->addDay()->toDateString()], ['valid_from' => $today->subDays(2)->toDateString(), 'end_mode' => 'date', 'valid_until' => $today->subDay()->toDateString()]] as $change) {
            $this->selectMasterOwnershipActor($owner, $tenant);
            $next = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, [...$values, 'country_codes' => ['MX'], ...$change]);
            $this->masterOwnershipTransition($reviewer, $tenant, $next);
            $this->postJson(route('master-ownerships.activate', [$tenant, $next]), [...$this->masterOwnershipRequest($next, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('interval');
        }
        $this->selectMasterOwnershipActor($owner, $tenant);
        $disjoint = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, [...$values, 'country_codes' => ['MX']]);
        $this->masterOwnershipTransition($reviewer, $tenant, $disjoint);
        $this->masterOwnershipTransition($reviewer, $tenant, $disjoint, true);
        $this->assertDatabaseCount('master_ownership_activations', 2);
        $this->assertSame('active', $record->fresh()->status);
    }

    public function test_corrections_preserve_effective_original_and_frozen_data_cannot_be_edited(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true);
        $old = DB::table('master_ownership_revisions')->where('ownership_id', $record->id)->sole()->snapshot;
        $this->actingAs($owner)->post(route('master-ownerships.correct', [$tenant, $record]), ['version' => 1])->assertRedirect();
        $copy = MasterOwnership::query()->where('source_ownership_id', $record->id)->sole();
        $this->assertSame('draft', $copy->status);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame(1, $copy->version);
        $this->get(route('master-ownerships.show', [$tenant, $copy]))->assertInertia(fn (Assert $p) => $p->where('record.holders.0.party_name', 'Titular sintético sin cuenta')->where('record.can_update', true));
        unset($values['recording_id']);
        $this->patchJson(route('master-ownerships.update', [$tenant, $record]), [...$values, 'version' => 1])->assertForbidden();
        $this->masterOwnershipTransition($reviewer, $tenant, $copy);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame($old, DB::table('master_ownership_revisions')->where('ownership_id', $record->id)->sole()->snapshot);
    }

    public function test_failed_audit_rolls_back_review_state_event_and_mfa_consumption(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->masterOwnershipScenario();
        $this->selectMasterOwnershipActor($reviewer, $tenant);
        $proof = $this->proofFor($reviewer);
        $old = $reviewer->fresh()->last_sensitive_totp_step;
        $this->mock(RecordAudit::class)->shouldReceive('execute')->withArgs(fn ($a, $t, $action) => $action === 'document.review_verified')->once()->andReturnNull();
        app(RecordAudit::class)->shouldReceive('execute')->withArgs(fn ($a, $t, $action) => $action === 'master_ownership.confirmed')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        try {
            app(ReviewMasterOwnership::class)->execute($reviewer, $tenant, $record->id, $this->masterOwnershipRequest($record), $proof);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        }
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertDatabaseCount('master_ownership_reviews', 0);
        $this->assertSame($old, $reviewer->fresh()->last_sensitive_totp_step);
    }

    public function test_other_tenant_operations_and_review_notes_are_not_disclosed_without_document_access(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->masterOwnershipScenario();
        [$foreign,$other,$otherRecord] = $this->masterOwnershipScenario();
        $this->actingAs($reviewer)->postJson(route('master-ownerships.review', [$tenant, $otherRecord]), [...$this->masterOwnershipRequest($otherRecord), ...$this->sensitiveData($reviewer)])->assertNotFound();
        $this->postJson(route('master-ownerships.activate', [$tenant, $otherRecord]), [...$this->masterOwnershipRequest($otherRecord, true), ...$this->sensitiveData($reviewer)])->assertNotFound();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $metadata = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'documents.view']);
        $this->actingAs($metadata)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.can_download', false)->missing('reviews.data.0.conditions')->missing('reviews.data.0.justification'));
        $hidden = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view']);
        $this->actingAs($hidden)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('record.requirements')->missing('reviews.data.0.conditions')->missing('reviews.data.0.justification'));
    }

    public function test_confirmation_and_activation_capabilities_are_separate_and_revocation_is_current(): void
    {
        [$owner,$tenant,$record] = $this->masterOwnershipScenario();
        $confirmer = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'rights.master.confirm', 'documents.view', 'documents.download']);
        $this->masterOwnershipTransition($confirmer, $tenant, $record);
        $this->actingAs($confirmer)->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($confirmer)])->assertForbidden();
        $activator = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'rights.master.activate', 'documents.view', 'documents.download']);
        $membership = $tenant->memberships()->where('user_id', $activator->id)->sole();
        $role = DB::table('membership_roles')->where('tenant_id', $tenant->id)->where('membership_id', $membership->id)->value('role_id');
        $permission = DB::table('permissions')->where('code', 'rights.master.activate')->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $role)->where('permission_id', $permission)->delete();
        $this->actingAs($activator)->postJson(route('master-ownerships.activate', [$tenant, $record]), [...$this->masterOwnershipRequest($record, true), ...$this->sensitiveData($activator)])->assertForbidden();
        $tenant->memberships()->where('user_id', $confirmer->id)->update(['status' => 'revoked', 'revoked_at' => now()]);
        $eligible = $this->masterOwnershipReviewer($tenant, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'rights.master.activate', 'documents.view', 'documents.download']);
        $this->masterOwnershipTransition($eligible, $tenant, $record, true);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame($confirmer->id, DB::table('master_ownership_reviews')->value('actor_id'));
    }

    public function test_database_guards_total_distinct_reviewer_and_overlap_without_domain_actions(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true);
        $review = (array) DB::table('master_ownership_reviews')->sole();
        $activation = (array) DB::table('master_ownership_activations')->sole();
        $this->selectMasterOwnershipActor($owner, $tenant);
        $next = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, $values);
        $r = $this->masterOwnershipRequest($next);
        try {
            DB::transaction(fn () => DB::table('master_ownership_reviews')->insert([...$review, 'id' => (string) Str::uuid(), 'ownership_id' => $next->id, 'revision_id' => $r['revision_id'], 'payload_sha256' => $r['payload_sha256'], 'request_key' => (string) Str::uuid(), 'actor_id' => $owner->id]));
            $this->fail('Self-review accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('distinct preparer', $e->getMessage());
        }
        $partialValues = $values;
        $partialValues['holders'][0]['percentage'] = '50';
        $partial = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, $partialValues);
        $pr = $this->masterOwnershipRequest($partial);
        try {
            DB::transaction(fn () => DB::table('master_ownership_reviews')->insert([...$review, 'id' => (string) Str::uuid(), 'ownership_id' => $partial->id, 'revision_id' => $pr['revision_id'], 'payload_sha256' => $pr['payload_sha256'], 'request_key' => (string) Str::uuid()]));
            $this->fail('Partial allocation confirmed');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('Incomplete ownership', $e->getMessage());
        }
        $this->masterOwnershipTransition($reviewer, $tenant, $next);
        $next->refresh();
        try {
            DB::transaction(fn () => DB::table('master_ownership_activations')->insert([...$activation, 'id' => (string) Str::uuid(), 'ownership_id' => $next->id, 'revision_id' => $r['revision_id'], 'payload_sha256' => $r['payload_sha256'], 'review_id' => $next->confirmed_review_id, 'request_key' => (string) Str::uuid()]));
            $this->fail('Overlap accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('Conflicting ownership scope', $e->getMessage());
        }
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame('confirmed', $next->fresh()->status);
    }

    public function test_composition_and_two_recordings_of_the_same_work_activate_independently_without_copying_shares(): void
    {
        [$owner,$tenant,$master,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->selectMasterOwnershipActor($owner, $tenant);
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Composition shared by two masters', 'alternate_titles' => [], 'contributors' => []]);
        $composition = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, [...array_diff_key($values, ['recording_id' => true]), 'work_id' => $work->id]);
        $compositionReviewer = $this->ownershipReviewer($tenant);
        $this->ownershipTransition($compositionReviewer, $tenant, $composition);
        $this->ownershipTransition($compositionReviewer, $tenant, $composition, true);
        $this->selectMasterOwnershipActor($owner, $tenant);
        app(SaveRecording::class)->execute($owner, $tenant, $master->recording_id, ['version' => 1, 'title' => 'Changed metadata', 'work_ids' => [$work->id], 'contributors' => []]);
        $otherRecording = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Another recording of the composition', 'work_ids' => [$work->id], 'contributors' => []]);
        $otherParty = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Independent master owner', 'identifiers' => [], 'business_type_codes' => []]);
        $other = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, [...$values, 'recording_id' => $otherRecording->id, 'holders' => [['tenant_party_id' => $otherParty->id, 'percentage' => '100']]]);
        app(SaveRelease::class)->execute($owner, $tenant, null, ['title' => 'Repeated occurrences', 'tracks' => [['recording_id' => $master->recording_id, 'disc_number' => 1, 'position' => 1], ['recording_id' => $master->recording_id, 'disc_number' => 1, 'position' => 2]]]);
        foreach ([$master, $other] as $record) {
            $this->masterOwnershipTransition($reviewer, $tenant, $record);
            $this->masterOwnershipTransition($reviewer, $tenant, $record, true);
        }
        $this->assertDatabaseCount('master_ownership_activations', 2);
        $this->assertDatabaseCount('composition_ownership_activations', 1);
        $this->assertSame(1, $master->fresh()->recording_version);
        $this->assertSame('Master R1-B.2 sin composición ni audio', $master->fresh()->recording_title);
        $this->assertSame($otherParty->id, DB::table('master_ownership_holders')->join('master_ownership_revisions as r', 'r.id', '=', 'revision_id')->where('r.ownership_id', $other->id)->value('tenant_party_id'));
    }

    public function test_worldwide_and_shared_end_dates_conflict_but_adjacent_disjoint_intervals_do_not(): void
    {
        $today = now()->setTimezone('America/Bogota')->toDateString();
        [$owner,$tenant,$master,$reviewer,$doc,$values] = $this->masterOwnershipScenario(['end_mode' => 'date', 'valid_until' => $today]);
        $this->masterOwnershipTransition($reviewer, $tenant, $master);
        $this->masterOwnershipTransition($reviewer, $tenant, $master, true);
        foreach ([['territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => $today], ['territory_mode' => 'worldwide', 'country_codes' => [], 'valid_from' => $today]] as $change) {
            $this->selectMasterOwnershipActor($owner, $tenant);
            $next = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, [...$values, ...$change]);
            $this->masterOwnershipTransition($reviewer, $tenant, $next);
            $this->actingAs($reviewer)->postJson(route('master-ownerships.activate', [$tenant, $next]), [...$this->masterOwnershipRequest($next, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        }
        // Future adjacent intervals do not conflict, but cannot activate early.
        $this->selectMasterOwnershipActor($owner, $tenant);
        $next = app(SaveMasterOwnership::class)->execute($owner, $tenant, null, [...$values, 'valid_from' => now()->setTimezone($tenant->timezone)->addDay()->toDateString()]);
        $this->masterOwnershipTransition($reviewer, $tenant, $next);
        $readiness = app(MasterOwnershipReadiness::class);
        $this->assertFalse($readiness->conflict($tenant, $next, $readiness->data($readiness->revision($tenant, $next))));
        $this->actingAs($reviewer)->postJson(route('master-ownerships.activate', [$tenant, $next]), [...$this->masterOwnershipRequest($next, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('interval');
        $this->assertDatabaseCount('master_ownership_activations', 1);
        $this->assertSame('active', $master->fresh()->status);
    }

    public function test_correction_preserves_opaque_sources_captured_catalogue_and_cannot_activate_overlapping_replacement(): void
    {
        [$owner,$tenant,$master,$reviewer,$doc,$values] = $this->masterOwnershipScenario();
        $this->masterOwnershipTransition($reviewer, $tenant, $master);
        $this->masterOwnershipTransition($reviewer, $tenant, $master, true);
        $this->selectMasterOwnershipActor($owner, $tenant);
        app(SaveRecording::class)->execute($owner, $tenant, $master->recording_id, ['version' => 1, 'title' => 'New catalogue title', 'contributors' => []]);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.create']);
        $this->actingAs($editor)->post(route('master-ownerships.correct', [$tenant, $master]), ['version' => 1])->assertRedirect();
        $copy = MasterOwnership::query()->where('source_ownership_id', $master->id)->sole();
        $this->get(route('master-ownerships.show', [$tenant, $copy]))->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('record.requirements')->where('record.recording_version', 1)->where('record.recording_title', 'Master R1-B.2 sin composición ni audio'));
        $this->assertSame($doc->id, DB::table('master_ownership_evidence')->join('master_ownership_revisions as r', 'r.id', '=', 'revision_id')->where('r.ownership_id', $copy->id)->value('document_version_id'));
        $this->masterOwnershipTransition($reviewer, $tenant, $copy);
        $this->actingAs($reviewer)->postJson(route('master-ownerships.activate', [$tenant, $copy]), [...$this->masterOwnershipRequest($copy, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        $this->assertSame('active', $master->fresh()->status);
        $this->assertDatabaseCount('master_ownership_activations', 1);
    }

    public function test_postgresql_rejects_history_rewrites_late_conditions_and_forged_activation(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc] = $this->masterOwnershipScenario();
        $this->masterOwnershipTransition($reviewer, $tenant, $record);
        $this->masterOwnershipTransition($reviewer, $tenant, $record, true);
        foreach (['master_ownership_reviews', 'master_ownership_activations'] as $table) {
            foreach (["UPDATE {$table} SET actor_id=actor_id", "DELETE FROM {$table}", "TRUNCATE {$table} CASCADE"] as $sql) {
                try {
                    DB::transaction(fn () => DB::statement($sql));
                    $this->fail('History mutated');
                } catch (QueryException $e) {
                    $this->assertSame('23514', $e->getCode());
                }
            }
        }
        try {
            DB::transaction(function () use ($record, $tenant, $doc) {
                DB::table('master_ownership_requirements')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $this->masterOwnershipRequest($record)['revision_id'], 'document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Late source condition']);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Late condition accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        foreach ([['status' => 'draft', 'confirmed_review_id' => null, 'activation_id' => null], ['version' => 2]] as $change) {
            try {
                DB::transaction(fn () => DB::table('master_ownerships')->where('id', $record->id)->update($change));
                $this->fail('Frozen content changed');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
    }
}
