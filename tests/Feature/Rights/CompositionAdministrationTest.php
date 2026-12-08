<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Jobs\ScanDocumentVersion;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Data\AdministeredInterest;
use App\Modules\Rights\Data\OwnershipPercentage;
use App\Modules\Rights\Data\OwnershipSnapshot;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AdministrationFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class CompositionAdministrationTest extends TestCase
{
    use AdministrationFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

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

    public function test_partial_administration_preserves_ownership_and_captures_the_exact_activated_interest_without_inheriting_evidence(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $before = DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson();
        $record = $this->administrationSave($owner, $tenant, $v);
        $this->actingAs($owner)->get(route('composition-administrations.show', [$tenant, $record]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('record.status', 'draft')->where('record.base', 'ownership_interest')->where('record.base_percentage', '60.000000')->where('record.percentage', '50.000000')->where('record.equivalent_work_percentage', '30.00000000000000')->where('record.source.revision_id', $v['source_revision_id'])->where('record.source.mandant_party_id', $mandant)->where('record.administrator.tenant_party_id', $administrator->id)->has('record.evidence', 0)->has('record.requirements', 0)->missing('record.source.holders')->missing('record.source.evidence_version_ids')->missing('record.created_by')->missing('record.can_activate'));
        $this->assertSame($before, DB::table('composition_ownership_revisions')->orderBy('id')->get()->toJson());
        $this->assertSame('active', $source->fresh()->status);
        $this->assertDatabaseCount('composition_ownership_activations', 1);
        $this->assertDatabaseCount('resource_grants', 0);
    }

    public function test_unknown_and_zero_draft_values_are_not_completed_or_activated_and_derived_arithmetic_is_exact(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $record = $this->administrationSave($owner, $tenant, [...$v, 'administrator_party_id' => null, 'percentage' => null]);
        $this->actingAs($owner)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.percentage', null)->where('record.administrator', null)->where('record.equivalent_work_percentage', null));
        foreach (['0' => '0.00000000000000', '100' => '60.00000000000000', '33.333333' => '19.99999980000000', '0.000001' => '0.00000060000000'] as $percentage => $derived) {
            $this->administrationSave($owner, $tenant, [...$v, 'percentage' => (string) $percentage], $record);
            $this->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.equivalent_work_percentage', $derived)->where('record.status', 'draft'));
        }
        foreach ([['33.333333', '33.333333', '11.11111088888889'], ['0.000001', '0.000001', '0.00000000000001'], ['100', '100', '100.00000000000000']] as [$base,$portion,$expected]) {
            $this->assertSame($expected, AdministeredInterest::equivalent(OwnershipPercentage::from($base), OwnershipPercentage::from($portion)));
        }
        $this->assertSame(0, DB::table('permissions')->where('code', 'like', 'rights.composition_administration.%')->whereIn('code', ['rights.composition_administration.confirm', 'rights.composition_administration.activate'])->count());
        foreach (['review', 'activate', 'correct'] as $action) {
            $this->post('/workspaces/'.$tenant->id.'/composition-administrations/'.$record->id.'/'.$action)->assertNotFound();
        }
    }

    public function test_numeric_inputs_are_strings_with_at_most_six_places_and_cannot_forge_source_or_authority(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $this->actingAs($owner);
        foreach ([50, 0.5, '1e2', 'NaN', '-1', '100.000001', '0.0000001', '1,5', '01.5'] as $invalid) {
            $this->postJson(route('composition-administrations.store', $tenant), [...$v, 'percentage' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('percentage');
        }
        foreach (['tenant_id' => $tenant->id, 'work_id' => $source->work_id, 'base_percentage' => '100', 'source_percentage' => '100', 'source_activation_id' => $source->activation_id, 'source_ownership_id' => $source->id, 'mandant_name' => 'Forged', 'equivalent_work_percentage' => '50', 'profile' => 'ownership', 'status' => 'active', 'created_by' => $owner->id] as $key => $value) {
            $this->postJson(route('composition-administrations.store', $tenant), [...$v, $key => $value])->assertUnprocessable();
        }
        $this->assertDatabaseCount('composition_administrations', 0);
    }

    public function test_source_requires_the_matching_positive_activated_holder_and_cannot_be_retargeted(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $this->actingAs($owner);
        $old = DB::table('composition_ownership_revisions')->where('ownership_id', $source->id)->where('version', 1)->value('id');
        foreach ([['source_revision_id' => $old], ['mandant_party_id' => $administrator->id], ['source_revision_id' => (string) Str::uuid()]] as $change) {
            $this->postJson(route('composition-administrations.store', $tenant), [...$v, ...$change])->assertUnprocessable();
        }
        $record = $this->administrationSave($owner, $tenant, $v);
        $this->patchJson(route('composition-administrations.update', [$tenant, $record]), [...$v, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('source_revision_id');
        $this->assertSame($v['source_revision_id'], $record->fresh()->source_revision_id);
    }

    public function test_scope_must_be_explicit_and_within_source_without_worldwide_or_open_end_defaults(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $today = now()->setTimezone($tenant->timezone);
        $this->actingAs($owner);
        foreach ([['territory_mode' => 'worldwide'], ['territory_mode' => 'countries', 'country_codes' => ['US']], ['territory_mode' => 'countries'], ['end_mode' => 'open'], ['valid_from' => $today->subYear()->toDateString()], ['end_mode' => 'date', 'valid_until' => $today->addYear()->toDateString()], ['valid_from' => $today->toDateString(), 'end_mode' => 'date', 'valid_until' => $today->subDay()->toDateString()]] as $change) {
            $this->postJson(route('composition-administrations.store', $tenant), [...$v, ...$change])->assertUnprocessable();
        }
        $record = $this->administrationSave($owner, $tenant, [...$v, 'territory_mode' => 'countries', 'country_codes' => ['MX'], 'valid_from' => $today->toDateString(), 'end_mode' => 'date', 'valid_until' => $today->addDay()->toDateString()]);
        $this->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.country_codes', ['MX'])->where('record.source.country_codes', ['CO', 'MX']));
    }

    public function test_all_routes_counts_history_selectors_and_foreign_fields_are_tenant_scoped(): void
    {
        [$owner,$a,$sa,$ra,$da,$ma,$aa,$va] = $this->administrationScenario();
        [$other,$b,$sb,$rb,$db,$mb,$ab,$vb] = $this->administrationScenario();
        $one = $this->administrationSave($owner, $a, $va);
        $two = $this->administrationSave($other, $b, $vb);
        $this->actingAs($owner)->get(route('composition-administrations.index', $a))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.id', $one->id)->missing('records.data.0.tenant_id'));
        $this->get(route('composition-administrations.create', $a))->assertInertia(fn (Assert $p) => $p->has('choices.sources', 2)->missing('choices.parties.0.email')->missing('choices.sources.0.source.holders'));
        $this->get(route('composition-administrations.index', [$a, 'search' => 'private-administrator@example.test']))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        foreach (['show', 'edit'] as $action) {
            $this->get(route('composition-administrations.'.$action, [$a, $two]))->assertNotFound();
        }
        $this->patchJson(route('composition-administrations.update', [$a, $two]), ['version' => 1])->assertNotFound();
        $this->get(route('composition-administrations.index', $b))->assertNotFound();
        foreach ([['source_revision_id' => $vb['source_revision_id']], ['mandant_party_id' => $mb], ['administrator_party_id' => $ab->id]] as $change) {
            $this->postJson(route('composition-administrations.store', $a), [...$va, ...$change])->assertUnprocessable();
        }
        app(TenantContext::class)->clear();
        $this->assertFalse(Gate::forUser($owner)->allows('view', [$one, $a]));
    }

    public function test_ordinary_source_viewer_or_catalog_grantee_has_no_administration_authority_and_revocation_is_current(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $record = $this->administrationSave($owner, $tenant, $v);
        $this->actingAs($reviewer)->get(route('composition-administrations.index', $tenant))->assertForbidden();
        $reader = User::factory()->create();
        $membership = $this->memberFor($tenant, $reader, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view']);
        $this->actingAs($reader)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false)->where('workspace.can_view_administrations', true));
        $this->get(route('composition-administrations.create', $tenant))->assertForbidden();
        $membership->update(['status' => 'suspended']);
        $this->get(route('composition-administrations.show', [$tenant, $record]))->assertNotFound();
        $recipient = User::factory()->create();
        Queue::fake();
        $this->selectOwnershipActor($owner, $tenant);
        $proof = $this->proofFor($owner);
        $invite = app(ShareWork::class)->invite($owner, $tenant, $source->work_id, $recipient->email, 'credits', 7, $proof);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => time() + 3600]);
        $this->actingAs($recipient)->get(route('shared-works.show', $grant))->assertOk()->assertDontSee($record->id, false);
        $this->get(route('composition-administrations.show', [$tenant, $record]))->assertNotFound();
    }

    public function test_same_account_changes_workspaces_without_reusing_rights_and_public_props_are_clean(): void
    {
        [$actor,$a,$sa,$ra,$da,$ma,$aa,$va] = $this->administrationScenario();
        [$other,$b,$sb,$rb,$db,$mb,$ab,$vb] = $this->administrationScenario();
        $one = $this->administrationSave($actor, $a, $va);
        $two = $this->administrationSave($other, $b, $vb);
        $this->memberFor($b, $actor, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view']);
        foreach ([[$a, $one, true], [$b, $two, false], [$a, $one, true]] as [$tenant,$record,$canEdit]) {
            $this->actingAs($actor)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', $canEdit));
        }
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('record')->missing('workspace')->missing('revisions')->missing('auth'));
    }

    public function test_snapshots_capture_names_and_base_reject_stale_edits_and_roll_back_audit_failure(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $record = $this->administrationSave($owner, $tenant, $v);
        $old = DB::table('composition_administration_revisions')->sole();
        $administrator->update(['display_name' => 'Changed administrator']);
        app(SaveWork::class)->execute($owner, $tenant, $source->work_id, ['title' => 'Changed work title', 'version' => 1, 'alternate_titles' => [], 'contributors' => []]);
        $this->administrationSave($owner, $tenant, [...$v, 'percentage' => '33.333333'], $record);
        $this->actingAs($owner)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.administrator.name', 'Administrador sintético')->where('record.work_title', 'Composición R1-A.2 sin grabación')->where('revisions.data.1.snapshot.percentage', '50.000000'));
        unset($v['source_revision_id'],$v['mandant_party_id']);
        $this->patchJson(route('composition-administrations.update', [$tenant, $record]), [...$v, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        foreach (DB::table('composition_administration_revisions')->get() as $r) {
            $this->assertSame($r->payload_sha256, hash('sha256', OwnershipSnapshot::encode(json_decode($r->snapshot, true, flags: JSON_THROW_ON_ERROR))));
        }
        $this->assertSame($old->snapshot, DB::table('composition_administration_revisions')->where('version', 1)->value('snapshot'));
        $this->selectOwnershipActor($owner, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('Synthetic admin audit failure'));
        try {
            app(SaveCompositionAdministration::class)->execute($owner, $tenant, $record->id, [...$v, 'version' => 2]);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic admin audit failure', $e->getMessage());
        }
        $this->assertSame(2, $record->fresh()->version);
        $this->assertDatabaseCount('composition_administration_revisions', 2);
    }

    public function test_explicit_mandate_evidence_and_requirements_are_preserved_when_editor_has_no_document_access(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $this->selectOwnershipActor($owner, $tenant);
        Queue::fake();
        $mandate = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, ['title' => 'Mandato sintético propio', 'upload_key' => (string) Str::uuid()], UploadedFile::fake()->createWithContent('mandate.txt', 'Synthetic mandate evidence, not the ownership source.'));
        app()->call([Queue::pushed(ScanDocumentVersion::class)->first(fn ($j) => $j->versionId === $mandate->id), 'handle']);
        $record = $this->administrationSave($owner, $tenant, [...$v, 'evidence_version_ids' => [$mandate->id], 'requirements' => [['document_version_id' => $mandate->id, 'code' => 'signature', 'description' => 'Esta fuente exige una firma documentada']]]);
        $this->actingAs($owner)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.version_id', $mandate->id)->where('record.evidence.0.can_download', true)->missing('record.evidence.0.storage_path'));
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.update', 'parties.view']);
        $this->actingAs($editor)->get(route('composition-administrations.edit', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('record.requirements')->has('choices.evidence', 0));
        $this->administrationSave($editor, $tenant, $v, $record);
        $this->get(route('composition-administrations.show', [$tenant, $record]))->assertDontSee($mandate->id, false)->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('revisions.data.0.snapshot.requirements'));
        $this->get(route('documents.download', [$tenant, $mandate->document_id, $mandate]))->assertForbidden();
        $this->assertDatabaseCount('composition_administration_evidence', 2);
        $this->assertDatabaseCount('composition_administration_requirements', 2);
    }

    public function test_draft_confirmed_and_zero_interests_are_not_eligible_sources(): void
    {
        [$owner, $tenant, $source, $reviewer, $doc, $mandant, $administrator, $v] = $this->administrationScenario();
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Otra composición fuente', 'alternate_titles' => [], 'contributors' => []]);
        $other = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, ['work_id' => $work->id, 'holders' => [['tenant_party_id' => $mandant, 'percentage' => '100'], ['tenant_party_id' => $administrator->id, 'percentage' => '0']], 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->toDateString(), 'end_mode' => 'open', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [$doc->id], 'requirements' => []]);
        $revision = DB::table('composition_ownership_revisions')->where('ownership_id', $other->id)->value('id');
        $this->actingAs($owner)->postJson(route('composition-administrations.store', $tenant), [...$v, 'source_revision_id' => $revision])->assertUnprocessable();
        $this->ownershipTransition($reviewer, $tenant, $other);
        $this->postJson(route('composition-administrations.store', $tenant), [...$v, 'source_revision_id' => $revision])->assertUnprocessable();
        $this->ownershipTransition($reviewer, $tenant, $other, true);
        $this->postJson(route('composition-administrations.store', $tenant), [...$v, 'source_revision_id' => $revision, 'mandant_party_id' => $administrator->id])->assertUnprocessable();
        $this->get(route('composition-administrations.create', $tenant))->assertInertia(fn (Assert $p) => $p->has('choices.sources', 3));
        $this->postJson(route('composition-administrations.store', $tenant), [...$v, 'source_revision_id' => $revision])->assertRedirect();
        $this->assertDatabaseCount('composition_administrations', 1);
    }

    public function test_pending_or_foreign_evidence_is_rejected_and_document_metadata_does_not_grant_download(): void
    {
        [$owner, $tenant, $source, $reviewer, $doc, $mandant, $administrator, $v] = $this->administrationScenario();
        Queue::fake();
        $pending = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, ['title' => 'Mandato pendiente de escaneo', 'upload_key' => (string) Str::uuid()], UploadedFile::fake()->createWithContent('pending.txt', 'Synthetic pending mandate'));
        $this->actingAs($owner)->postJson(route('composition-administrations.store', $tenant), [...$v, 'evidence_version_ids' => [$pending->id]])->assertUnprocessable();
        [$other, $foreignTenant, $foreignSource, $foreignReviewer, $foreignDoc] = $this->administrationScenario();
        $this->actingAs($owner)->postJson(route('composition-administrations.store', $tenant), [...$v, 'evidence_version_ids' => [$foreignDoc->id]])->assertUnprocessable();
        $record = $this->administrationSave($owner, $tenant, [...$v, 'evidence_version_ids' => [$doc->id]]);
        $reader = User::factory()->create();
        $this->memberFor($tenant, $reader, ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'documents.view']);
        $this->actingAs($reader)->get(route('composition-administrations.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.version_id', $doc->id)->where('record.evidence.0.can_download', false)->missing('record.evidence.0.storage_path'));
        $this->get(route('documents.download', [$tenant, $doc->document_id, $doc]))->assertForbidden();
    }

    private function rejects(callable $mutation): void
    {
        try {
            DB::transaction(function () use ($mutation) {
                $mutation();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Invalid mutation accepted');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['23503', '23514', '23505']);
        }
    }

    public function test_postgresql_freezes_history_and_exact_child_sets_and_validates_the_source_and_scope(): void
    {
        [$owner,$tenant,$source,$reviewer,$doc,$mandant,$administrator,$v] = $this->administrationScenario();
        $record = $this->administrationSave($owner, $tenant, [...$v, 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'evidence_version_ids' => [$doc->id], 'requirements' => [['document_version_id' => $doc->id, 'code' => 'signature', 'description' => 'Requisito documental sintético']]]);
        foreach (['revisions', 'countries', 'evidence', 'requirements'] as $kind) {
            foreach (['UPDATE composition_administration_'.$kind.' SET tenant_id=tenant_id', 'DELETE FROM composition_administration_'.$kind, 'TRUNCATE composition_administration_'.$kind.' CASCADE'] as $sql) {
                $this->rejects(fn () => DB::statement($sql));
            }
        }
        foreach (['status' => 'active', 'source_percentage' => '100', 'mandant_name' => 'Forged', 'source_revision_id' => (string) Str::uuid(), 'version' => 5] as $key => $value) {
            $this->rejects(fn () => DB::table('composition_administrations')->where('id', $record->id)->update([$key => $value]));
        }
        $country = (array) DB::table('composition_administration_countries')->sole();
        $this->rejects(fn () => DB::table('composition_administration_countries')->insert([...$country, 'id' => (string) Str::uuid(), 'country_code' => 'MX']));
        $condition = (array) DB::table('composition_administration_requirements')->sole();
        $this->rejects(fn () => DB::table('composition_administration_requirements')->insert([...$condition, 'id' => (string) Str::uuid(), 'code' => 'other']));
        $revision = (array) DB::table('composition_administration_revisions')->sole();
        $this->rejects(function () use ($record, $revision) {
            DB::table('composition_administrations')->where('id', $record->id)->update(['version' => 2]);
            DB::table('composition_administration_revisions')->insert([...$revision, 'id' => (string) Str::uuid(), 'version' => 2]);
        });
        $this->assertDatabaseCount('composition_administration_revisions', 1);
    }
}
