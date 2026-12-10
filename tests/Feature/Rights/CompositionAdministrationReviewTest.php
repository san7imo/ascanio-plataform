<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\Rights\Actions\ReviewCompositionAdministration;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\CompositionAdministrationReadiness;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AdministrationFixtures;
use Tests\Support\AdministrationReviewFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class CompositionAdministrationReviewTest extends TestCase
{
    use AdministrationFixtures, AdministrationReviewFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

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

    public function test_partial_interest_is_confirmed_then_activated_by_distinct_reviewer_with_new_mfa(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values,$source] = $this->administrationReviewScenario();
        $before = DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson();
        $this->actingAs($reviewer)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_review', true)->where('record.can_activate', false)->where('record.equivalent_work_percentage', '30.00000000000000'));
        $request = $this->administrationRequest($record);
        $proof = $this->sensitiveData($reviewer);
        $this->post(route('composition-administrations.review', [$tenant, $record]), [...$request, ...$proof])->assertRedirect();
        $this->assertSame('confirmed', $record->fresh()->status);
        $this->assertDatabaseCount('composition_administration_activations', 0);
        $activation = $this->administrationRequest($record, true);
        $this->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$activation, ...$proof])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->post(route('composition-administrations.activate', [$tenant, $record]), [...$activation, ...$this->sensitiveData($reviewer)])->assertRedirect();
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame('active', $source->fresh()->status);
        $this->assertSame($before, DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('composition_administration_reviews', 1);
        $this->assertDatabaseCount('composition_administration_activations', 1);
        $this->assertDatabaseCount('resource_grants', 0);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('record')->missing('reviews')->missing('workspace')->missing('auth'));
    }

    public function test_creator_and_every_editor_cannot_review_or_activate_even_as_owner(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario();
        $this->actingAs($owner)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($owner)])->assertForbidden();
        $editor = $this->administrationReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.update', 'rights.composition_administration.confirm', 'rights.composition_administration.activate', 'parties.view', 'documents.view', 'documents.download']);
        $this->administrationSave($editor, $tenant, $values, $record);
        $this->actingAs($editor)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($editor)])->assertForbidden();
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->actingAs($owner)->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($owner)])->assertForbidden();
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_observations_keep_incomplete_data_editable_but_never_confirm_or_activate_it(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario(['percentage' => '0', 'administrator_party_id' => null, 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null]);
        $this->actingAs($reviewer)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('readiness');
        $r = $this->administrationRequest($record);
        $r['decision'] = 'observed';
        foreach ($r['conditions'] as &$c) {
            $c['decision'] = 'pending';
        }unset($c);
        $this->administrationTransition($reviewer, $tenant, $record, false, $r);
        $this->assertSame('draft', $record->fresh()->status);
        $this->administrationSave($owner, $tenant, $values, $record);
        $this->assertSame(2, $record->fresh()->version);
        $this->actingAs($reviewer)->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        $this->assertDatabaseCount('composition_administration_reviews', 1);
    }

    public function test_explicit_mandate_requirements_cannot_be_waived_and_decisions_cover_exact_sources(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario();
        $this->administrationSave($owner, $tenant, [...$values, 'requirements' => [['document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Esta fuente exige firma documentada.']]], $record);
        $this->actingAs($reviewer);
        foreach (['pending', 'not_applicable'] as $decision) {
            $r = $this->administrationRequest($record);
            $r['conditions'][0]['decision'] = $decision;
            $this->postJson(route('composition-administrations.review', [$tenant, $record]), [...$r, ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conditions');
        }
        $r = $this->administrationRequest($record);
        $r['conditions'][0]['decision'] = 'satisfied';
        $bad = $r;
        array_pop($bad['conditions']);
        $this->postJson(route('composition-administrations.review', [$tenant, $record]), [...$bad, ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        $this->administrationTransition($reviewer, $tenant, $record, false, $r);
        $this->administrationTransition($reviewer, $tenant, $record, true);
        $this->assertSame('active', $record->fresh()->status);
    }

    public function test_current_document_permissions_and_exact_clean_bytes_are_required_again_at_activation(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc] = $this->administrationReviewScenario();
        $metadata = $this->administrationReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.confirm', 'documents.view']);
        $this->actingAs($metadata)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($metadata)])->assertForbidden();
        $original = Storage::disk('documents')->get($doc->storage_path);
        Storage::disk('documents')->put($doc->storage_path, 'Corrupted synthetic mandate');
        $this->actingAs($reviewer)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        Storage::disk('documents')->put($doc->storage_path, $original);
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->rejects(fn () => DB::table('document_versions')->where('id', $doc->id)->update(['scan_status' => 'pending']));
        Storage::disk('documents')->delete($doc->storage_path);
        $this->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable();
        $tenant->memberships()->where('user_id', $reviewer->id)->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($reviewer)])->assertNotFound();
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    public function test_idempotent_retries_do_not_duplicate_events_or_reuse_keys_for_changed_payload(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario();
        $request = $this->administrationRequest($record);
        $proof = $this->sensitiveData($reviewer);
        $this->actingAs($reviewer);
        foreach ([1, 2] as $attempt) {
            $this->post(route('composition-administrations.review', [$tenant, $record]), [...$request, ...$proof])->assertRedirect();
        }
        $bad = $request;
        $bad['justification'] = 'Un contenido distinto con la misma clave.';
        $this->postJson(route('composition-administrations.review', [$tenant, $record]), [...$bad, ...$proof])->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $activation = $this->administrationRequest($record, true);
        $proof = $this->sensitiveData($reviewer);
        foreach ([1, 2] as $attempt) {
            $this->post(route('composition-administrations.activate', [$tenant, $record]), [...$activation, ...$proof])->assertRedirect();
        }
        $this->assertDatabaseCount('composition_administration_reviews', 1);
        $this->assertDatabaseCount('composition_administration_activations', 1);
        $tenant->memberships()->where('user_id', $reviewer->id)->update(['status' => 'suspended']);
        $this->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$activation, ...$proof])->assertNotFound();
    }

    public function test_stale_forged_and_unknown_authority_fields_do_not_freeze_or_consume_mfa(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario();
        $this->actingAs($reviewer);
        foreach ([['version' => 2], ['revision_id' => (string) Str::uuid()], ['payload_sha256' => str_repeat('0', 64)], ['tenant_id' => $tenant->id], ['actor_id' => $owner->id], ['source_revision_id' => $record->source_revision_id]] as $change) {
            $r = $this->administrationRequest($record);
            $proof = $this->sensitiveData($reviewer);
            $before = $reviewer->fresh()->last_sensitive_totp_step;
            $this->postJson(route('composition-administrations.review', [$tenant, $record]), [...$r, ...$change, ...$proof])->assertUnprocessable();
            $this->assertSame($before, $reviewer->fresh()->last_sensitive_totp_step);
        }
        $this->assertSame('draft', $record->fresh()->status);
    }

    public function test_confirmation_freezes_content_and_linked_correction_preserves_source_evidence_and_active_interval(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario();
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->administrationTransition($reviewer, $tenant, $record, true);
        $this->actingAs($owner)->get(route('composition-administrations.edit', [$tenant, $record]))->assertForbidden();
        $this->post(route('composition-administrations.correct', [$tenant, $record]), ['version' => 1])->assertRedirect();
        $draft = CompositionAdministration::where('source_administration_id', $record->id)->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertSame('active', $record->fresh()->status);
        $this->assertSame($record->source_revision_id, $draft->source_revision_id);
        $this->assertNotNull($draft->correction_revision_id);
        $this->assertDatabaseCount('composition_administration_evidence', 2);
        $this->administrationTransition($reviewer, $tenant, $draft);
        $this->actingAs($reviewer)->postJson(route('composition-administrations.activate', [$tenant, $draft]), [...$this->administrationRequest($draft, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        $this->assertDatabaseCount('composition_administration_activations', 1);
    }

    public function test_half_plus_half_on_same_interest_conflicts_but_other_territories_and_mandants_do_not(): void
    {
        [$owner,$tenant,$one,$reviewer,$doc,$values,$source,$mandant] = $this->administrationReviewScenario();
        $this->administrationTransition($reviewer, $tenant, $one);
        $this->administrationTransition($reviewer, $tenant, $one, true);
        $two = $this->administrationSave($owner, $tenant, $values);
        $this->administrationTransition($reviewer, $tenant, $two);
        $this->actingAs($reviewer)->postJson(route('composition-administrations.activate', [$tenant, $two]), [...$this->administrationRequest($two, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('conflict');
        $otherTerritory = $this->administrationSave($owner, $tenant, [...$values, 'country_codes' => ['MX']]);
        $this->administrationTransition($reviewer, $tenant, $otherTerritory);
        $this->administrationTransition($reviewer, $tenant, $otherTerritory, true);
        $otherMandant = DB::table('composition_ownership_holders')->where('revision_id', $one->source_revision_id)->where('tenant_party_id', '<>', $mandant)->value('tenant_party_id');
        $other = $this->administrationSave($owner, $tenant, [...$values, 'mandant_party_id' => $otherMandant]);
        $this->administrationTransition($reviewer, $tenant, $other);
        $this->administrationTransition($reviewer, $tenant, $other, true);
        $this->assertDatabaseCount('composition_administration_activations', 3);
    }

    public function test_future_or_expired_intervals_can_be_confirmed_but_not_activated(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario(['valid_from' => now()->setTimezone('America/Bogota')->addDay()->toDateString(), 'valid_until' => now()->setTimezone('America/Bogota')->addDays(2)->toDateString()]);
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->actingAs($reviewer)->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('interval');
        $past = $this->administrationSave($owner, $tenant, [...$values, 'valid_from' => now()->setTimezone($tenant->timezone)->subDays(2)->toDateString(), 'valid_until' => now()->setTimezone($tenant->timezone)->subDay()->toDateString()]);
        $this->administrationTransition($reviewer, $tenant, $past);
        $this->postJson(route('composition-administrations.activate', [$tenant, $past]), [...$this->administrationRequest($past, true), ...$this->sensitiveData($reviewer)])->assertUnprocessable()->assertJsonValidationErrors('interval');
        $this->assertDatabaseCount('composition_administration_activations', 0);
    }

    public function test_worldwide_and_shared_dates_conflict_but_adjacent_dates_do_not(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario(['end_mode' => 'date', 'valid_until' => now()->setTimezone('America/Bogota')->toDateString()], ['territory_mode' => 'worldwide', 'country_codes' => []]);
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->administrationTransition($reviewer, $tenant, $record, true);
        $other = $this->administrationSave($owner, $tenant, [...$values, 'territory_mode' => 'worldwide', 'country_codes' => []]);
        $r = app(CompositionAdministrationReadiness::class);
        $snapshot = $r->data($r->revision($tenant, $other));
        $this->assertTrue($r->conflict($tenant, $other, $snapshot));
        $snapshot['valid_from'] = now()->setTimezone($tenant->timezone)->addDay()->toDateString();
        $snapshot['valid_until'] = null;
        $this->assertFalse($r->conflict($tenant, $other, $snapshot));
    }

    public function test_foreign_tenant_cannot_operate_or_read_reviews_and_readers_receive_no_condition_details(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario();
        $this->administrationTransition($reviewer, $tenant, $record);
        $foreignOwner = User::factory()->create();
        $foreign = $this->workspaceFor($foreignOwner);
        foreach (['review', 'activate', 'correct'] as $action) {
            $this->actingAs($foreignOwner)->postJson(route('composition-administrations.'.$action, [$foreign, $record]), [...$this->administrationRequest($record, $action === 'activate'), ...$this->sensitiveData($foreignOwner)])->assertNotFound();
        }
        $reader = $this->administrationReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view']);
        $this->actingAs($reader)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_activate', false)->missing('reviews.data.0.conditions')->missing('reviews.data.0.justification')->missing('record.requirements'));
    }

    public function test_audit_failure_rolls_back_confirmation_event_state_and_mfa_consumption(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario();
        $this->selectOwnershipActor($reviewer, $tenant);
        $proof = $this->proofFor($reviewer);
        $before = $reviewer->fresh()->last_sensitive_totp_step;
        $audit = app(RecordAudit::class);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->andReturnUsing(function (...$args) use ($audit) {
            if ($args[2] === 'composition_administration.confirmed') {
                throw new \RuntimeException('Synthetic administration audit failure');
            }

            return $audit->execute(...$args);
        });
        try {
            app(ReviewCompositionAdministration::class)->execute($reviewer, $tenant, $record->id, $this->administrationRequest($record), $proof);
            $this->fail('Expected audit rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic administration audit failure', $e->getMessage());
        }
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertSame($before, $reviewer->fresh()->last_sensitive_totp_step);
        $this->assertDatabaseCount('composition_administration_reviews', 0);
    }

    public function test_positive_minimum_partial_percentage_is_valid_without_normalizing_to_whole_work(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario(['percentage' => '0.000001']);
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->administrationTransition($reviewer, $tenant, $record, true);
        $this->actingAs($reviewer)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.base_percentage', '60.000000')->where('record.percentage', '0.000001')->where('record.equivalent_work_percentage', '0.00000060000000'));
    }

    public function test_confirmation_and_activation_are_separate_capabilities_not_inherited_from_ownership(): void
    {
        [$owner,$tenant,$record,$reviewer] = $this->administrationReviewScenario();
        $base = ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'documents.view', 'documents.download'];
        $legacy = $this->administrationReviewer($tenant, [...$base, 'rights.composition.confirm', 'rights.composition.activate']);
        $this->actingAs($legacy)->postJson(route('composition-administrations.review', [$tenant, $record]), [...$this->administrationRequest($record), ...$this->sensitiveData($legacy)])->assertForbidden();
        $confirm = $this->administrationReviewer($tenant, [...$base, 'rights.composition_administration.confirm']);
        $activate = $this->administrationReviewer($tenant, [...$base, 'rights.composition_administration.activate']);
        $this->administrationTransition($confirm, $tenant, $record);
        $this->actingAs($confirm)->postJson(route('composition-administrations.activate', [$tenant, $record]), [...$this->administrationRequest($record, true), ...$this->sensitiveData($confirm)])->assertForbidden();
        $this->administrationTransition($activate, $tenant, $record, true);
        $this->assertSame('active', $record->fresh()->status);
    }

    public function test_correction_by_a_preparer_without_documents_preserves_opaque_evidence_requirements_and_captured_names(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values,$source,$mandant,$administrator] = $this->administrationReviewScenario();
        $this->administrationSave($owner, $tenant, [...$values, 'requirements' => [['document_version_id' => $doc->id, 'code' => 'representation', 'description' => 'Esta fuente exige autoridad documentada.']]], $record);
        $r = $this->administrationRequest($record);
        $r['conditions'][1]['decision'] = 'satisfied';
        $this->administrationTransition($reviewer, $tenant, $record, false, $r);
        $administrator->update(['display_name' => 'Nombre actual distinto']);
        $copier = $this->administrationReviewer($tenant, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.create', 'rights.composition_administration.update', 'parties.view']);
        $this->actingAs($copier)->post(route('composition-administrations.correct', [$tenant, $record]), ['version' => $record->fresh()->version])->assertRedirect();
        $draft = CompositionAdministration::where('source_administration_id', $record->id)->sole();
        $this->get(route('composition-administrations.show', [$tenant, $draft]))->assertDontSee($doc->id, false)->assertInertia(fn (Assert $p) => $p->where('record.administrator.name', 'Administrador sintético')->missing('record.evidence')->missing('record.requirements'));
        $snapshot = json_decode(DB::table('composition_administration_revisions')->where('administration_id', $draft->id)->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([$doc->id], $snapshot['evidence_version_ids']);
        $this->assertSame('representation', $snapshot['requirements'][0]['code']);
        $this->assertSame('confirmed', $record->fresh()->status);
    }

    private function rejects(callable $operation): void
    {
        try {
            DB::transaction(function () use ($operation) {
                $operation();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Invalid SQL mutation accepted');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['23514', '23503', '23505']);
        }
    }

    public function test_postgresql_rejects_self_review_forged_activation_frozen_rewrites_and_late_history(): void
    {
        [$owner,$tenant,$record,$reviewer,$doc,$values] = $this->administrationReviewScenario();
        $this->administrationTransition($reviewer, $tenant, $record);
        $this->administrationTransition($reviewer, $tenant, $record, true);
        foreach (['reviews', 'activations'] as $kind) {
            foreach (['UPDATE composition_administration_'.$kind.' SET actor_id=actor_id', 'DELETE FROM composition_administration_'.$kind, 'TRUNCATE composition_administration_'.$kind.' CASCADE'] as $sql) {
                $this->rejects(fn () => DB::statement($sql));
            }
        }
        foreach (['status' => 'draft', 'version' => 2, 'confirmed_review_id' => (string) Str::uuid(), 'source_administration_id' => (string) Str::uuid()] as $key => $value) {
            $this->rejects(fn () => DB::table('composition_administrations')->where('id', $record->id)->update([$key => $value]));
        }
        $revision = (array) DB::table('composition_administration_revisions')->where('administration_id', $record->id)->sole();
        $this->rejects(fn () => DB::table('composition_administration_revisions')->insert([...$revision, 'id' => (string) Str::uuid(), 'version' => 2]));
        $other = $this->administrationSave($owner, $tenant, $values);
        $r = (array) DB::table('composition_administration_reviews')->sole();
        $r['id'] = (string) Str::uuid();
        $r['administration_id'] = $other->id;
        $r['revision_id'] = DB::table('composition_administration_revisions')->where('administration_id', $other->id)->value('id');
        $r['actor_id'] = $owner->id;
        $r['request_key'] = (string) Str::uuid();
        $this->rejects(fn () => DB::table('composition_administration_reviews')->insert($r));
        $this->administrationTransition($reviewer, $tenant, $other);
        $a = (array) DB::table('composition_administration_activations')->sole();
        $a['id'] = (string) Str::uuid();
        $a['administration_id'] = $other->id;
        $a['revision_id'] = $r['revision_id'];
        $a['review_id'] = $other->fresh()->confirmed_review_id;
        $a['request_key'] = (string) Str::uuid();
        $this->rejects(fn () => DB::table('composition_administration_activations')->insert($a));
        $this->assertDatabaseCount('composition_administration_activations', 1);
    }
}
