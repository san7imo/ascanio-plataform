<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Jobs\ScanDocumentVersion;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Actions\SaveMasterOwnership;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SyntheticDocumentEnvironment;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class MasterOwnershipTest extends TestCase
{
    use WorkspaceFixtures;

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

    private function select(User $actor, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
    }

    private function scenario(?User $owner = null): array
    {
        $owner ??= User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $this->select($owner, $tenant);
        $party = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Titular sin crédito', 'email' => 'private@example.test', 'identifiers' => [], 'business_type_codes' => []]);
        $writer = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Autor sin titularidad', 'identifiers' => [], 'business_type_codes' => []]);
        $work = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Master sin composición ni audio', 'contributors' => [['tenant_party_id' => $writer->id, 'role_code' => 'producer']]]);

        return [$owner, $tenant, $party, $work];
    }

    private function values(string $work, ?string $party = null, ?string $percentage = null): array
    {
        return ['recording_id' => $work, 'holders' => $party ? [['tenant_party_id' => $party, 'percentage' => $percentage]] : [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null];
    }

    private function save(User $actor, Tenant $tenant, array $data, ?MasterOwnership $record = null): MasterOwnership
    {
        $this->select($actor, $tenant);
        if ($record) {
            unset($data['recording_id']);
            $data['version'] = $record->fresh()->version;
        }

        return app(SaveMasterOwnership::class)->execute($actor, $tenant, $record?->id, $data);
    }

    private function evidence(User $owner, Tenant $tenant, ?DocumentVersion $previous = null, bool $scan = true): DocumentVersion
    {
        if (! config('documents.uploads_enabled')) {
            SyntheticDocumentEnvironment::configure();
        }
        $this->select($owner, $tenant);
        Queue::fake();
        $v = app(UploadDocumentVersion::class)->execute($owner, $tenant, $previous?->document_id, ['title' => 'Evidencia privada R1 sintética', 'upload_key' => (string) Str::uuid(), 'expected_version' => $previous?->number], UploadedFile::fake()->createWithContent('evidence.txt', 'Synthetic ownership evidence '.($previous ? 'two' : 'one')));
        if ($scan) {
            app()->call([Queue::pushed(ScanDocumentVersion::class)->first(fn ($job) => $job->versionId === $v->id), 'handle']);
        }

        return $v->fresh();
    }

    public function test_drafts_never_infer_holders_percentages_accounts_or_authority(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $this->assertDatabaseCount('master_ownerships', 0);
        $this->actingAs($owner)->post(route('master-ownerships.store', $tenant), $this->values($work->id))->assertRedirect();
        $record = MasterOwnership::query()->sole();
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.status', 'draft')->has('record.holders', 0)->where('record.allocation.state', 'incomplete')->where('record.territory_mode', 'unspecified')->where('record.valid_from', null)->where('record.end_mode', 'unspecified')->where('record.base_percentage', '100.000000')->has('revisions.data', 1));
        $this->save($owner, $tenant, $this->values($work->id, $party->id), $record);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.holders.0.percentage', null)->where('record.holders.0.party_name', 'Titular sin crédito')->missing('record.holders.0.email')->missing('record.recorded_by')->missing('record.confirmed_at')->where('record.can_update', true));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('tenant_memberships', 1);
        $this->assertDatabaseCount('resource_grants', 0);
        $this->assertNull($party->fresh()->party_id);
    }

    public function test_exact_six_decimal_values_and_partial_or_overallocated_drafts_are_preserved(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $values = $this->values($work->id, $party->id);
        $record = $this->save($owner, $tenant, $values);
        foreach (['0' => 'below', '100' => 'exact', '33.333333' => 'below', '0.000001' => 'below', '99.999999' => 'below'] as $percentage => $state) {
            $values['holders'][0]['percentage'] = (string) $percentage;
            $record = $this->save($owner, $tenant, $values, $record);
            $this->actingAs($owner)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.allocation.state', $state));
        }
        $this->select($owner, $tenant);
        $other = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Otro titular', 'identifiers' => [], 'business_type_codes' => []]);
        $values['holders'] = [['tenant_party_id' => $party->id, 'percentage' => '100'], ['tenant_party_id' => $other->id, 'percentage' => '0.000001']];
        $record = $this->save($owner, $tenant, $values, $record);
        $this->actingAs($owner)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.allocation.state', 'over')->where('record.allocation.known_total', '100.000001')->where('record.status', 'draft'));
        $rows = DB::select("SELECT data_type,numeric_precision,numeric_scale FROM information_schema.columns WHERE table_name='master_ownership_holders' AND column_name='percentage'");
        $this->assertSame('numeric', $rows[0]->data_type);
        $this->assertSame(9, $rows[0]->numeric_precision);
        $this->assertSame(6, $rows[0]->numeric_scale);
        foreach ([1, 0.5, '1e2', 'NaN', '100.000001', '33.3333333', '-1', '1,5', '01.5'] as $invalid) {
            $v = $this->values($work->id, $party->id);
            $v['holders'][0]['percentage'] = $invalid;
            $this->postJson(route('master-ownerships.store', $tenant), $v)->assertUnprocessable()->assertJsonValidationErrors('holders.0.percentage');
        }
        $v = $this->values($work->id, $party->id, '50');
        $v['holders'][] = $v['holders'][0];
        $this->postJson(route('master-ownerships.store', $tenant), $v)->assertUnprocessable();
        $v['holders'][1]['tenant_party_id'] = strtoupper($party->id);
        $this->postJson(route('master-ownerships.store', $tenant), $v)->assertUnprocessable();
    }

    public function test_territories_and_intervals_require_canonical_explicit_noncontradictory_input(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $values = $this->values($work->id, $party->id, '100');
        $this->actingAs($owner);
        foreach ([['territory_mode' => 'countries'], ['territory_mode' => 'worldwide', 'country_codes' => ['CO']], ['territory_mode' => 'countries', 'country_codes' => ['ZZ']], ['territory_mode' => 'countries', 'country_codes' => ['co']], ['territory_mode' => 'countries', 'country_codes' => ['CO', 'CO']], ['end_mode' => 'date'], ['end_mode' => 'open', 'valid_until' => '2027-01-01'], ['end_mode' => 'date', 'valid_from' => '2027-01-02', 'valid_until' => '2027-01-01'], ['valid_from' => '2027-02-30']] as $change) {
            $this->postJson(route('master-ownerships.store', $tenant), [...$values, ...$change])->assertUnprocessable();
        }
        $record = $this->save($owner, $tenant, [...$values, 'territory_mode' => 'countries', 'country_codes' => ['MX', 'CO'], 'valid_from' => '2027-01-01', 'end_mode' => 'date', 'valid_until' => '2027-01-01']);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.country_codes', ['CO', 'MX'])->where('record.valid_until', '2027-01-01'));
        $this->save($owner, $tenant, [...$values, 'territory_mode' => 'worldwide', 'end_mode' => 'open'], $record);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.country_codes', [])->where('record.valid_until', null)->where('record.end_mode', 'open'));
        $this->assertDatabaseCount('ownership_territory_codes', 248);
    }

    public function test_all_surfaces_and_foreign_keys_are_scoped_and_protected_fields_rejected(): void
    {
        [$owner,$a,$party,$work] = $this->scenario();
        [$other,$b,$foreignParty,$foreignWork] = $this->scenario();
        $ra = $this->save($owner, $a, $this->values($work->id, $party->id));
        $rb = $this->save($other, $b, $this->values($foreignWork->id, $foreignParty->id));
        $this->actingAs($owner)->get(route('master-ownerships.index', $a))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.id', $ra->id)->missing('records.data.0.tenant_id'));
        $this->get(route('master-ownerships.index', [$a, 'search' => 'private@example.test']))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route('master-ownerships.create', $a))->assertInertia(fn (Assert $p) => $p->has('choices.recordings', 1)->has('choices.parties', 2)->missing('choices.parties.0.email'));
        foreach (['show', 'edit'] as $action) {
            $this->get(route('master-ownerships.'.$action, [$a, $rb]))->assertNotFound();
        }
        $this->patchJson(route('master-ownerships.update', [$a, $rb]), ['version' => 1])->assertNotFound();
        $this->get(route('master-ownerships.index', $b))->assertNotFound();
        foreach ([$this->values($foreignWork->id, $party->id), $this->values($work->id, $foreignParty->id)] as $v) {
            $this->postJson(route('master-ownerships.store', $a), $v)->assertUnprocessable();
        }
        foreach (['tenant_id' => $b->id, 'created_by' => $other->id, 'status' => 'active', 'profile' => 'composition_general_v1', 'recording_version' => 500, 'work_id' => $work->id, 'base' => 'publisher_pool', 'confirmed_by' => $owner->id, 'recording_title' => 'Forged', 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '100', 'party_name' => 'Forged']]] as $key => $value) {
            $this->postJson(route('master-ownerships.store', $a), [...$this->values($work->id, $party->id), $key => $value])->assertUnprocessable();
        }
        app(TenantContext::class)->clear();
        $this->assertFalse(Gate::forUser($owner)->allows('view', [$ra, $a]));
    }

    public function test_rights_capabilities_are_current_tenant_bounded_and_not_inherited_from_recording_grants(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $record = $this->save($owner, $tenant, $this->values($work->id, $party->id, '100'));
        $reader = User::factory()->create();
        $membership = $this->memberFor($tenant, $reader, ['tenant.view', 'catalog.recording.view', 'rights.master.view']);
        $this->actingAs($reader)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false)->where('workspace.can_view_master_ownerships', true));
        $this->get(route('master-ownerships.create', $tenant))->assertForbidden();
        $this->patchJson(route('master-ownerships.update', [$tenant, $record]), ['version' => 1])->assertForbidden();
        $membership->update(['status' => 'suspended']);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertNotFound();
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        Queue::fake();
        $this->select($owner, $tenant);
        $invite = app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Recording, $work->id, $recipient->email, 'credits', 7, $proof);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => time() + 3600]);
        $this->actingAs($recipient)->get(route('shared-recordings.show', $grant))->assertOk()->assertDontSee($record->id, false)->assertInertia(fn (Assert $p) => $p->missing('ownerships')->missing('record.holders'));
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertNotFound();
        $local = User::factory()->create();
        $this->memberFor($tenant, $local, ['tenant.view', 'catalog.recording.view', 'parties.view', 'parties.view_private', 'parties.relationship.view']);
        $this->actingAs($local)->get(route('master-ownerships.index', $tenant))->assertForbidden();
        $assigned = User::factory()->create();
        $this->memberFor($tenant, $assigned, ['tenant.view', 'catalog.recording.view', 'rights.master.view'], false, 'assigned_resources');
        $this->actingAs($assigned)->get(route('master-ownerships.index', $tenant))->assertNotFound();
    }

    public function test_same_user_changes_workspaces_without_reusing_edit_or_read_authority(): void
    {
        [$actor,$a,$party,$work] = $this->scenario();
        [$other,$b,$pb,$wb] = $this->scenario();
        $ra = $this->save($actor, $a, $this->values($work->id, $party->id));
        $rb = $this->save($other, $b, $this->values($wb->id, $pb->id));
        $this->memberFor($b, $actor, ['tenant.view', 'catalog.recording.view', 'rights.master.view']);
        foreach ([[$a, $ra, true], [$b, $rb, false], [$a, $ra, true]] as [$tenant,$record,$canEdit]) {
            $this->actingAs($actor)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', $canEdit));
        }
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('record')->missing('workspace')->missing('auth')->missing('revisions'));
    }

    public function test_captured_sources_history_hashes_and_preparers_survive_edits_stale_requests_and_audit_failure(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $values = $this->values($work->id, $party->id, '100');
        $record = $this->save($owner, $tenant, $values);
        $old = DB::table('master_ownership_revisions')->where('version', 1)->sole();
        $party->update(['display_name' => 'Nombre posterior']);
        $work = app(SaveRecording::class)->execute($owner, $tenant, $work->id, ['title' => 'Título posterior', 'version' => 1, 'contributors' => []]);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.update']);
        $this->save($editor, $tenant, [...$values, 'source_note' => 'Edición documentada'], $record);
        $this->actingAs($editor)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.recording_title', 'Master sin composición ni audio')->where('record.recording_version', 1)->where('record.holders.0.party_name', 'Titular sin crédito')->where('revisions.data.1.snapshot.source_note', null));
        $update = $values;
        unset($update['recording_id']);
        $this->patchJson(route('master-ownerships.update', [$tenant, $record]), [...$update, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame($old->snapshot, DB::table('master_ownership_revisions')->where('version', 1)->value('snapshot'));
        $this->assertSame([$owner->id, $editor->id], DB::table('master_ownership_revisions')->orderBy('version')->pluck('recorded_by')->all());
        foreach (DB::table('master_ownership_revisions')->get() as $r) {
            $this->assertSame($r->payload_sha256, hash('sha256', OwnershipSnapshot::encode(json_decode($r->snapshot, true, flags: JSON_THROW_ON_ERROR))));
        }
        $this->select($editor, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('synthetic audit failure'));
        try {
            app(SaveMasterOwnership::class)->execute($editor, $tenant, $record->id, [...$update, 'version' => 2]);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('synthetic audit failure', $e->getMessage());
        }
        $this->assertSame(2, $record->fresh()->version);
        $this->assertDatabaseCount('master_ownership_revisions', 2);
    }

    public function test_exact_evidence_history_and_independent_projection_download_and_preservation(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $v1 = $this->evidence($owner, $tenant);
        $v2 = $this->evidence($owner, $tenant, $v1);
        $values = $this->values($work->id, $party->id, '100');
        $record = $this->save($owner, $tenant, [...$values, 'evidence_version_ids' => [$v1->id]]);
        $this->save($owner, $tenant, [...$values, 'evidence_version_ids' => [$v2->id]], $record);
        $this->actingAs($owner)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.version_id', $v2->id)->where('revisions.data.1.snapshot.evidence.0.version_id', $v1->id)->where('record.evidence.0.can_download', true)->missing('record.evidence.0.storage_path'));
        $reader = User::factory()->create();
        $this->memberFor($tenant, $reader, ['tenant.view', 'catalog.recording.view', 'rights.master.view', 'documents.view']);
        $this->actingAs($reader)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.can_download', false));
        $this->get(route('documents.download', [$tenant, $v1->document_id, $v1]))->assertForbidden();
        $hidden = User::factory()->create();
        $this->memberFor($tenant, $hidden, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.update']);
        $this->actingAs($hidden)->get(route('master-ownerships.edit', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('revisions')->has('choices.evidence', 0));
        $this->save($hidden, $tenant, $values, $record);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertDontSee($v1->id, false)->assertDontSee($v2->id, false)->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('revisions.data.0.snapshot.evidence'));
        $this->assertDatabaseCount('master_ownership_evidence', 3);
        $update = $values;
        unset($update['recording_id']);
        $this->patchJson(route('master-ownerships.update', [$tenant, $record]), [...$update, 'version' => 3, 'evidence_version_ids' => [$v1->id]])->assertUnprocessable();
    }

    public function test_new_pending_or_foreign_evidence_is_rejected_and_existing_blocked_source_retained(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $clean = $this->evidence($owner, $tenant);
        $pending = $this->evidence($owner, $tenant, null, false);
        [$other,$foreign] = $this->scenario();
        $vOther = $this->evidence($other, $foreign);
        $values = $this->values($work->id, $party->id, '100');
        $this->actingAs($owner);
        foreach ([$pending->id, $vOther->id, (string) Str::uuid()] as $id) {
            $this->postJson(route('master-ownerships.store', $tenant), [...$values, 'evidence_version_ids' => [$id]])->assertUnprocessable();
        }
        $record = $this->save($owner, $tenant, [...$values, 'evidence_version_ids' => [$clean->id]]);
        Storage::disk('documents')->delete($clean->storage_path);
        $this->get(route('documents.download', [$tenant, $clean->document_id, $clean]))->assertStatus(409);
        $this->save($owner, $tenant, [...$values, 'evidence_version_ids' => [$clean->id]], $record);
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.scan_status', 'blocked')->where('record.evidence.0.can_download', false));
    }

    public function test_composition_and_two_masters_remain_independent_even_with_the_same_work_and_repeated_release(): void
    {
        [$owner,$tenant,$party,$recording] = $this->scenario();
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Composición compartida', 'alternate_titles' => [], 'contributors' => []]);
        $composition = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, ['work_id' => $work->id, 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '100']], 'territory_mode' => 'worldwide', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null]);
        app(SaveRecording::class)->execute($owner, $tenant, $recording->id, ['title' => $recording->title, 'version' => 1, 'contributors' => [], 'work_ids' => [$work->id]]);
        $other = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => $recording->title, 'contributors' => [], 'work_ids' => [$work->id]]);
        app(SaveRelease::class)->execute($owner, $tenant, null, ['title' => 'Dos ocurrencias', 'tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1], ['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 2]]]);
        $this->assertDatabaseCount('master_ownerships', 0);
        $draft = $this->save($owner, $tenant, $this->values($recording->id));
        $this->assertSame(2, $draft->recording_version);
        $this->actingAs($owner)->get(route('master-ownerships.show', [$tenant, $draft]))->assertInertia(fn (Assert $p) => $p->where('record.base', 'whole_master')->where('record.profile', 'master_general_v1')->has('record.holders', 0)->missing('record.work_id')->missing('record.work_ids')->missing('record.isrc')->where('record.can_activate', false));
        $this->assertSame(0, DB::table('master_ownerships')->where('recording_id', $other->id)->count());
        $this->assertSame(1, $composition->fresh()->version);
        $this->assertDatabaseCount('composition_ownership_holders', 1);
        foreach (['review', 'activate'] as $action) {
            $this->postJson('/workspaces/'.$tenant->id.'/master-ownerships/'.$draft->id.'/'.$action, ['password' => 'password', 'code' => '123456'])->assertForbidden();
        }
        $this->postJson(route('master-ownerships.correct', [$tenant, $draft]), ['version' => 1])->assertUnprocessable();
        $this->assertSame(2, DB::table('permissions')->whereIn('code', ['rights.master.confirm', 'rights.master.activate'])->count());
    }

    public function test_source_requirements_are_explicit_exact_and_preserved_without_document_authority(): void
    {
        [$owner,$tenant,$party,$recording] = $this->scenario();
        $v1 = $this->evidence($owner, $tenant);
        $v2 = $this->evidence($owner, $tenant, $v1);
        $base = [...$this->values($recording->id, $party->id, '60.000001'), 'evidence_version_ids' => [$v1->id], 'requirements' => [['document_version_id' => $v1->id, 'code' => 'signature', 'description' => 'La fuente exige firma expresa.']]];
        $record = $this->save($owner, $tenant, $base);
        $this->actingAs($owner);
        foreach ([['document_version_id' => $v2->id, 'code' => 'signature', 'description' => 'Otra versión sin seleccionar'], ['document_version_id' => $v1->id, 'code' => 'unknown', 'description' => 'Código no admitido'], ['document_version_id' => $v1->id, 'code' => 'signature', 'description' => 'No'], [...$base['requirements'][0], 'actor_id' => $owner->id]] as $invalid) {
            $this->postJson(route('master-ownerships.store', $tenant), [...$base, 'requirements' => [$invalid]])->assertUnprocessable();
        }
        $this->postJson(route('master-ownerships.store', $tenant), [...$base, 'requirements' => [...$base['requirements'], ...$base['requirements']]])->assertUnprocessable();
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'parties.view', 'rights.master.view', 'rights.master.update']);
        $this->actingAs($editor)->get(route('master-ownerships.show', [$tenant, $record]))->assertDontSee($v1->id, false)->assertDontSee('La fuente exige firma expresa.', false)->assertInertia(fn (Assert $p) => $p->missing('record.requirements')->missing('record.evidence')->missing('revisions.data.0.snapshot.requirements'));
        $this->save($editor, $tenant, $this->values($recording->id, $party->id, '60.000001'), $record);
        $this->assertDatabaseCount('master_ownership_requirements', 2);
        $this->actingAs($owner)->get(route('master-ownerships.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.requirements.0.document_version_id', $v1->id)->where('record.requirements.0.code', 'signature')->where('record.status', 'draft'));
        $requirement = (array) DB::table('master_ownership_requirements')->first();
        $this->rejects(fn () => DB::table('master_ownership_requirements')->insert([...$requirement, 'id' => (string) Str::uuid(), 'code' => 'other']));
        $this->rejects(fn () => DB::table('master_ownership_requirements')->insert([...$requirement, 'id' => (string) Str::uuid(), 'document_version_id' => $v2->id]));
    }

    public function test_recording_grants_cannot_replace_tenant_catalog_authority_and_current_rights_revocation_hides_navigation(): void
    {
        [$owner,$tenant,$party,$recording] = $this->scenario();
        $record = $this->save($owner, $tenant, $this->values($recording->id, $party->id, '100'));
        $reader = User::factory()->create();
        $membership = $this->memberFor($tenant, $reader, ['tenant.view', 'rights.master.view']);
        Queue::fake();
        $this->select($owner, $tenant);
        $proof = $this->proofFor($owner);
        $invite = app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Recording, $recording->id, $reader->email, 'credits', 7, $proof);
        app(AcceptResourceInvitation::class)->execute($reader, ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => time() + 3600]);
        $this->actingAs($reader)->get(route('recordings.show', [$tenant, $recording]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.can_view_master_ownerships', false)->missing('ownerships'));
        $this->get(route('master-ownerships.index', $tenant))->assertForbidden();
        $this->get(route('master-ownerships.show', [$tenant, $record]))->assertForbidden();
        $reader2 = User::factory()->create();
        $membership2 = $this->memberFor($tenant, $reader2, ['tenant.view', 'catalog.recording.view', 'rights.master.view']);
        $this->actingAs($reader2)->get(route('master-ownerships.show', [$tenant, $record]))->assertOk();
        $role = DB::table('membership_roles')->where('tenant_id', $tenant->id)->where('membership_id', $membership2->id)->value('role_id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $role)->where('permission_id', DB::table('permissions')->where('code', 'rights.master.view')->value('id'))->delete();
        $this->get(route('master-ownerships.index', $tenant))->assertForbidden();
        $this->get(route('recordings.show', [$tenant, $recording]))->assertInertia(fn (Assert $p) => $p->where('workspace.can_view_master_ownerships', false));
    }

    public function test_postgresql_checks_recording_revision_foreign_keys_and_cannot_retarget_or_rewind_provenance(): void
    {
        [$owner,$tenant,$party,$recording] = $this->scenario();
        $record = $this->save($owner, $tenant, $this->values($recording->id));
        [$other,$foreign,$foreignParty,$foreignRecording] = $this->scenario();
        $parent = (array) DB::table('master_ownerships')->where('id', $record->id)->sole();
        $this->rejects(fn () => DB::table('master_ownerships')->insert([...$parent, 'id' => (string) Str::uuid(), 'recording_id' => $foreignRecording->id]), ['23503']);
        $this->rejects(fn () => DB::table('master_ownerships')->insert([...$parent, 'id' => (string) Str::uuid(), 'recording_version' => 999]), ['23503']);
        foreach (['recording_version' => 999, 'recording_title' => 'Título forjado', 'created_by' => $other->id, 'created_at' => now()->subDay(), 'version' => 4] as $key => $value) {
            $this->rejects(fn () => DB::table('master_ownerships')->where('tenant_id', $tenant->id)->where('id', $record->id)->update([$key => $value]), ['23514']);
        }
        $this->save($owner, $tenant, $this->values($recording->id), $record);
        $this->rejects(fn () => DB::table('master_ownerships')->where('id', $record->id)->update(['version' => 1]), ['23514']);
        $this->assertDatabaseCount('master_ownership_revisions', 2);
    }

    private function rejects(callable $mutation, array $codes = ['23503', '23514']): void
    {
        try {
            DB::transaction(function () use ($mutation) {
                $mutation();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Invalid database mutation accepted');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), $codes);
        }
    }

    public function test_postgresql_enforces_same_tenant_numeric_scope_history_and_complete_child_sets(): void
    {
        [$owner,$tenant,$party,$work] = $this->scenario();
        $v1 = $this->evidence($owner, $tenant);
        $v2 = $this->evidence($owner, $tenant, $v1);
        $record = $this->save($owner, $tenant, [...$this->values($work->id, $party->id, '100'), 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'evidence_version_ids' => [$v1->id], 'requirements' => [['document_version_id' => $v1->id, 'code' => 'signature', 'description' => 'Firma exigida por la fuente sintética']]]);
        [$other,$foreign,$foreignParty,$foreignWork] = $this->scenario();
        $this->rejects(fn () => DB::table('master_ownerships')->where('id', $record->id)->update(['recording_id' => $foreignWork->id]));
        $this->rejects(fn () => DB::table('master_ownerships')->where('id', $record->id)->update(['status' => 'active']));
        foreach (['revisions', 'holders', 'countries', 'evidence', 'requirements'] as $kind) {
            $table = 'master_ownership_'.$kind;
            foreach (["UPDATE {$table} SET tenant_id=tenant_id", "DELETE FROM {$table}"] as $sql) {
                $this->rejects(fn () => DB::statement($sql));
            }
        }
        $this->rejects(fn () => DB::statement('TRUNCATE master_ownership_revisions CASCADE'));
        $holder = (array) DB::table('master_ownership_holders')->sole();
        foreach (['-0.000001', '100.000001', 'NaN'] as $p) {
            $this->rejects(fn () => DB::table('master_ownership_holders')->insert([...$holder, 'id' => (string) Str::uuid(), 'tenant_party_id' => $foreignParty->id, 'percentage' => $p]));
        }
        $link = (array) DB::table('master_ownership_evidence')->sole();
        $this->rejects(fn () => DB::table('master_ownership_evidence')->insert([...$link, 'id' => (string) Str::uuid(), 'document_version_id' => $v2->id]));
        $country = (array) DB::table('master_ownership_countries')->sole();
        $this->rejects(fn () => DB::table('master_ownership_countries')->insert([...$country, 'id' => (string) Str::uuid(), 'country_code' => 'MX']));
        $this->rejects(fn () => DB::table('master_ownership_holders')->insert([...$holder, 'id' => (string) Str::uuid(), 'tenant_party_id' => $foreignParty->id]));
        $rev = (array) DB::table('master_ownership_revisions')->sole();
        foreach (['profile', 'base', 'base_percentage'] as $field) {
            $invalid = json_decode($rev['snapshot'], true, flags: JSON_THROW_ON_ERROR);
            $invalid[$field] = null;
            try {
                DB::transaction(fn () => DB::table('master_ownership_revisions')->insert([...$rev, 'id' => (string) Str::uuid(), 'snapshot' => OwnershipSnapshot::encode($invalid)]));
                $this->fail('A fixed profile/base cannot be null.');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
                $this->assertStringContainsString('master_ownership_snapshot_valid', $e->getMessage());
            }
        }

        $this->rejects(function () use ($record, $rev) {
            DB::table('master_ownerships')->where('id', $record->id)->update(['version' => 2]);
            DB::table('master_ownership_revisions')->insert([...$rev, 'id' => (string) Str::uuid(), 'version' => 2]);
        });
        $this->rejects(fn () => DB::table('master_ownerships')->where('id', $record->id)->update(['version' => 2]));
        $this->assertDatabaseCount('master_ownership_revisions', 1);
        $this->assertDatabaseCount('master_ownership_holders', 1);
        $this->assertDatabaseCount('master_ownership_evidence', 1);
    }
}
