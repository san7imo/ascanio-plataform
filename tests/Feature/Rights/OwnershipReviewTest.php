<?php

namespace Tests\Feature\Rights;

use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\Rights\Actions\ReviewCompositionOwnership;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Models\CompositionOwnership;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class OwnershipReviewTest extends TestCase
{
    use OwnershipReviewFixtures,WorkspaceFixtures;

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
        [$owner,$tenant,$record,$reviewer] = $this->ownershipScenario();
        $this->actingAs($reviewer)->get(route('composition-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_review', true)->where('record.can_activate', false)->where('record.is_preparer', false));
        $request = $this->ownershipRequest($record);
        $proof = $this->sensitiveData($reviewer);
        $this->post(route('composition-ownerships.review', [$tenant, $record]), [...$request, ...$proof])->assertRedirect();
        $this->assertSame('confirmed', $record->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_reviews', 1);
        $this->assertDatabaseCount('composition_ownership_activations', 0);
        $this->get(route('composition-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false)->where('record.can_activate', true)->where('reviews.data.0.decision', 'confirmed'));
        $activation = $this->ownershipRequest($record, true);
        $this->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$activation, ...$proof])->assertUnprocessable()->assertJsonValidationErrors('code');
        $newProof = $this->sensitiveData($reviewer);
        $this->post(route('composition-ownerships.activate', [$tenant, $record]), [...$activation, ...$newProof])->assertRedirect();
        $this->assertSame('active', $record->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_activations', 1);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('resource_grants', 0);
        $this->assertDatabaseCount('work_contributors', 0);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('record')->missing('reviews')->missing('workspace')->missing('auth'));
    }

    public function test_creator_and_every_editor_are_excluded_even_if_owner_or_newly_granted_all_capabilities(): void
    {
        [$owner,$tenant,$record,$reviewer,$document,$values] = $this->ownershipScenario();
        $this->actingAs($owner)->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$this->ownershipRequest($record), ...$this->sensitiveData($owner)])->assertForbidden();
        $editor = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'parties.view', 'rights.composition.view', 'rights.composition.update', 'rights.composition.confirm', 'rights.composition.activate', 'documents.view', 'documents.download']);
        $this->selectOwnershipActor($editor, $tenant);
        unset($values['work_id']);
        $values['version'] = 1;
        app(SaveCompositionOwnership::class)->execute($editor, $tenant, $record->id, $values);
        $this->actingAs($editor)->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$this->ownershipRequest($record), ...$this->sensitiveData($editor)])->assertForbidden();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $this->actingAs($owner)->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($owner)])->assertForbidden();
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_incomplete_drafts_cannot_confirm_and_observations_do_not_freeze_content(): void
    {
        [$owner,$tenant,$record,$reviewer,$document,$values] = $this->ownershipScenario(['holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified']);
        $this->actingAs($reviewer)->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$this->ownershipRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('readiness');
        $observed = $this->ownershipRequest($record);
        $observed['decision'] = 'observed';
        foreach ($observed['conditions'] as &$condition) {
            $condition['decision'] = 'pending';
        }unset($condition);
        $this->ownershipTransition($reviewer, $tenant, $record, false, $observed);
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_reviews', 1);
        $this->selectOwnershipActor($owner, $tenant);
        unset($values['work_id']);
        $values['version'] = 1;
        app(SaveCompositionOwnership::class)->execute($owner, $tenant, $record->id, $values);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame('observed', DB::table('composition_ownership_reviews')->value('decision'));
        $this->actingAs($reviewer)->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable();
    }

    public function test_source_requirements_cannot_be_waived_and_every_exact_source_requires_explicit_decisions(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->ownershipScenario();
        $this->selectOwnershipActor($owner, $tenant);
        unset($values['work_id']);
        $values['version'] = 1;
        $values['requirements'] = [['document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Esta fuente sintética exige documento firmado.']];
        app(SaveCompositionOwnership::class)->execute($owner, $tenant, $record->id, $values);
        $this->actingAs($reviewer);
        foreach (['not_applicable', 'pending'] as $decision) {
            $r = $this->ownershipRequest($record);
            $r['conditions'][0]['decision'] = $decision;
            $this->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$r, ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conditions');
        }
        $r = $this->ownershipRequest($record);
        $r['conditions'][0]['decision'] = 'satisfied';
        $r['conditions'][0]['justification'] = 'En la fuente sintética se registra la evidencia exigida para esta prueba.';
        $bad = $r;
        array_pop($bad['conditions']);
        $this->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$bad, ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        $this->ownershipTransition($reviewer, $tenant, $record, false, $r);
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_missing_corrupt_or_blocked_bytes_and_lost_document_permissions_block_current_operations(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc] = $this->ownershipScenario();
        $metadataOnly = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition.confirm', 'documents.view']);
        $this->actingAs($metadataOnly)->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$this->ownershipRequest($record), ...$this->sensitiveData($metadataOnly)])->assertForbidden();
        $original = Storage::disk('documents')->get($doc->storage_path);
        Storage::disk('documents')->put($doc->storage_path, 'Corrupt synthetic bytes');
        $this->actingAs($reviewer)->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$this->ownershipRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        Storage::disk('documents')->put($doc->storage_path, $original);
        $this->ownershipTransition($reviewer, $tenant, $record);
        Storage::disk('documents')->delete($doc->storage_path);
        $this->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->assertSame('confirmed', $record->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_activations', 0);
        $tenant->memberships()->where('user_id', $reviewer->id)->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($reviewer)])->assertNotFound();
    }

    public function test_stale_or_forged_revision_and_idempotency_key_reuse_cannot_change_confirmed_payload(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->ownershipScenario();
        $r = $this->ownershipRequest($record);
        $this->actingAs($reviewer);
        foreach (['revision_id' => (string) Str::uuid(), 'payload_sha256' => str_repeat('0', 64), 'version' => 2, 'tenant_id' => (string) Str::uuid(), 'actor_id' => $owner->id] as $key => $value) {
            $this->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$r, $key => $value, ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        }
        $this->selectOwnershipActor($reviewer, $tenant);
        $proof = $this->proofFor($reviewer);
        app(ReviewCompositionOwnership::class)->execute($reviewer, $tenant, $record->id, $r, $proof);
        app(ReviewCompositionOwnership::class)->execute($reviewer, $tenant, $record->id, $r, $proof);
        $this->assertDatabaseCount('composition_ownership_reviews', 1);
        $bad = $r;
        $bad['justification'] = 'Otra decisión que intenta reutilizar la misma solicitud.';
        $this->postJson(route('composition-ownerships.review', [$tenant, $record]), [...$bad, ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $a = $this->ownershipRequest($record, true);
        $this->ownershipTransition($reviewer, $tenant, $record, true, $a);
        $this->ownershipTransition($reviewer, $tenant, $record, true, $a);
        $this->assertDatabaseCount('composition_ownership_activations', 1);
    }

    public function test_future_expired_and_overlapping_scopes_are_blocked_and_disjoint_territories_can_activate(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->ownershipScenario();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $this->ownershipTransition($reviewer, $tenant, $record, true);
        $this->selectOwnershipActor($owner, $tenant);
        $second = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, $values);
        $this->ownershipTransition($reviewer, $tenant, $second);
        $this->actingAs($reviewer)->postJson(route('composition-ownerships.activate', [$tenant, $second]), [...$this->ownershipRequest($second, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        $today = now()->setTimezone($tenant->timezone);
        foreach ([['valid_from' => $today->addDay()->toDateString()], ['valid_from' => $today->subDays(2)->toDateString(), 'end_mode' => 'date', 'valid_until' => $today->subDay()->toDateString()]] as $change) {
            $this->selectOwnershipActor($owner, $tenant);
            $next = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, [...$values, 'country_codes' => ['MX'], ...$change]);
            $this->ownershipTransition($reviewer, $tenant, $next);
            $this->postJson(route('composition-ownerships.activate', [$tenant, $next]), [...$this->ownershipRequest($next, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('interval');
        }
        $this->selectOwnershipActor($owner, $tenant);
        $disjoint = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, [...$values, 'country_codes' => ['MX']]);
        $this->ownershipTransition($reviewer, $tenant, $disjoint);
        $this->ownershipTransition($reviewer, $tenant, $disjoint, true);
        $this->assertDatabaseCount('composition_ownership_activations', 2);
        $this->assertSame('active', $record->fresh()->status);
    }

    public function test_corrections_preserve_effective_original_and_frozen_data_cannot_be_edited(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->ownershipScenario();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $this->ownershipTransition($reviewer, $tenant, $record, true);
        $old = DB::table('composition_ownership_revisions')->where('ownership_id', $record->id)->sole()->snapshot;
        $this->actingAs($owner)->post(route('composition-ownerships.correct', [$tenant, $record]), ['version' => 1])->assertRedirect();
        $copy = CompositionOwnership::query()->where('source_ownership_id', $record->id)->sole();
        $this->assertSame('draft', $copy->status);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame(1, $copy->version);
        $this->get(route('composition-ownerships.show', [$tenant, $copy]))->assertInertia(fn (Assert $p) => $p->where('record.holders.0.party_name', 'Titular sintético sin cuenta')->where('record.can_update', true));
        unset($values['work_id']);
        $this->patchJson(route('composition-ownerships.update', [$tenant, $record]), [...$values, 'version' => 1])->assertForbidden();
        $this->ownershipTransition($reviewer, $tenant, $copy);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame($old, DB::table('composition_ownership_revisions')->where('ownership_id', $record->id)->sole()->snapshot);
    }

    public function test_failed_audit_rolls_back_review_state_event_and_mfa_consumption(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->ownershipScenario();
        $this->selectOwnershipActor($reviewer, $tenant);
        $proof = $this->proofFor($reviewer);
        $old = $reviewer->fresh()->last_sensitive_totp_step;
        $this->mock(RecordAudit::class)->shouldReceive('execute')->withArgs(fn ($a, $t, $action) => $action === 'document.review_verified')->once()->andReturnNull();
        app(RecordAudit::class)->shouldReceive('execute')->withArgs(fn ($a, $t, $action) => $action === 'composition_ownership.confirmed')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        try {
            app(ReviewCompositionOwnership::class)->execute($reviewer, $tenant, $record->id, $this->ownershipRequest($record), $proof);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        }
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_reviews', 0);
        $this->assertSame($old, $reviewer->fresh()->last_sensitive_totp_step);
    }

    public function test_other_tenant_operations_and_review_notes_are_not_disclosed_without_document_access(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->ownershipScenario();
        [$foreign,$other,$otherRecord] = $this->ownershipScenario();
        $this->actingAs($reviewer)->postJson(route('composition-ownerships.review', [$tenant, $otherRecord]), [...$this->ownershipRequest($otherRecord), ...$this->sensitiveData($reviewer)])->assertNotFound();
        $this->postJson(route('composition-ownerships.activate', [$tenant, $otherRecord]), [...$this->ownershipRequest($otherRecord, true), ...$this->sensitiveData($reviewer)])->assertNotFound();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $metadata = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'documents.view']);
        $this->actingAs($metadata)->get(route('composition-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.can_download', false)->missing('reviews.data.0.conditions')->missing('reviews.data.0.justification'));
        $hidden = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view']);
        $this->actingAs($hidden)->get(route('composition-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('record.requirements')->missing('reviews.data.0.conditions')->missing('reviews.data.0.justification'));
    }

    public function test_confirmation_and_activation_capabilities_are_separate_and_revocation_is_current(): void
    {
        [$owner,$tenant,$record] = $this->ownershipScenario();
        $confirmer = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition.confirm', 'documents.view', 'documents.download']);
        $this->ownershipTransition($confirmer, $tenant, $record);
        $this->actingAs($confirmer)->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($confirmer)])->assertForbidden();
        $activator = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition.activate', 'documents.view', 'documents.download']);
        $membership = $tenant->memberships()->where('user_id', $activator->id)->sole();
        $role = DB::table('membership_roles')->where('tenant_id', $tenant->id)->where('membership_id', $membership->id)->value('role_id');
        $permission = DB::table('permissions')->where('code', 'rights.composition.activate')->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $role)->where('permission_id', $permission)->delete();
        $this->actingAs($activator)->postJson(route('composition-ownerships.activate', [$tenant, $record]), [...$this->ownershipRequest($record, true), ...$this->sensitiveData($activator)])->assertForbidden();
        $tenant->memberships()->where('user_id', $confirmer->id)->update(['status' => 'revoked', 'revoked_at' => now()]);
        $eligible = $this->ownershipReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition.activate', 'documents.view', 'documents.download']);
        $this->ownershipTransition($eligible, $tenant, $record, true);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame($confirmer->id, DB::table('composition_ownership_reviews')->value('actor_id'));
    }

    public function test_database_guards_total_distinct_reviewer_and_overlap_without_domain_actions(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->ownershipScenario();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $this->ownershipTransition($reviewer, $tenant, $record, true);
        $review = (array) DB::table('composition_ownership_reviews')->sole();
        $activation = (array) DB::table('composition_ownership_activations')->sole();
        $this->selectOwnershipActor($owner, $tenant);
        $next = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, $values);
        $r = $this->ownershipRequest($next);
        try {
            DB::transaction(fn () => DB::table('composition_ownership_reviews')->insert([...$review, 'id' => (string) Str::uuid(), 'ownership_id' => $next->id, 'revision_id' => $r['revision_id'], 'payload_sha256' => $r['payload_sha256'], 'request_key' => (string) Str::uuid(), 'actor_id' => $owner->id]));
            $this->fail('Self-review accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('distinct preparer', $e->getMessage());
        }
        $partialValues = $values;
        $partialValues['holders'][0]['percentage'] = '50';
        $partial = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, $partialValues);
        $pr = $this->ownershipRequest($partial);
        try {
            DB::transaction(fn () => DB::table('composition_ownership_reviews')->insert([...$review, 'id' => (string) Str::uuid(), 'ownership_id' => $partial->id, 'revision_id' => $pr['revision_id'], 'payload_sha256' => $pr['payload_sha256'], 'request_key' => (string) Str::uuid()]));
            $this->fail('Partial allocation confirmed');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('Incomplete ownership', $e->getMessage());
        }
        $this->ownershipTransition($reviewer, $tenant, $next);
        $next->refresh();
        try {
            DB::transaction(fn () => DB::table('composition_ownership_activations')->insert([...$activation, 'id' => (string) Str::uuid(), 'ownership_id' => $next->id, 'revision_id' => $r['revision_id'], 'payload_sha256' => $r['payload_sha256'], 'review_id' => $next->confirmed_review_id, 'request_key' => (string) Str::uuid()]));
            $this->fail('Overlap accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->assertStringContainsString('Conflicting ownership scope', $e->getMessage());
        }
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame('confirmed', $next->fresh()->status);
    }

    public function test_postgresql_rejects_history_rewrites_late_conditions_and_forged_activation(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc] = $this->ownershipScenario();
        $this->ownershipTransition($reviewer, $tenant, $record);
        $this->ownershipTransition($reviewer, $tenant, $record, true);
        foreach (['composition_ownership_reviews', 'composition_ownership_activations'] as $table) {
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
                DB::table('composition_ownership_requirements')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $this->ownershipRequest($record)['revision_id'], 'document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Late source condition']);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Late condition accepted');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        foreach ([['status' => 'draft', 'confirmed_review_id' => null, 'activation_id' => null], ['version' => 2]] as $change) {
            try {
                DB::transaction(fn () => DB::table('composition_ownerships')->where('id', $record->id)->update($change));
                $this->fail('Frozen content changed');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
    }
}
