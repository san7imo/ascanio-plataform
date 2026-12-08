<?php

namespace Tests\Feature\Parties;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Jobs\ScanDocumentVersion;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SyntheticDocumentEnvironment;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class PartyConnectionTest extends TestCase
{
    use WorkspaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    public static function kinds(): array
    {
        return [[ConnectionKind::Relationship], [ConnectionKind::Affiliation]];
    }

    private function select(User $actor, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
    }

    private function parties(User $owner, Tenant $tenant): array
    {
        $this->select($owner, $tenant);
        $a = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Persona sintética', 'email' => 'private@example.test', 'identifiers' => [], 'business_type_codes' => []]);
        $b = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Organización sintética', 'identifiers' => [], 'business_type_codes' => []]);

        return [$a, $b];
    }

    private function values(ConnectionKind $kind, TenantParty $a, TenantParty $b): array
    {
        return $kind === ConnectionKind::Relationship ? ['representative_id' => $b->id, 'represented_id' => $a->id, 'relationship_type' => 'management', 'scope_kind' => 'party', 'authority' => 'Facultad declarada pendiente de comprobación']
            : ['tenant_party_id' => $a->id, 'organization_id' => $b->id, 'affiliation_type' => 'collecting_society', 'membership_reference' => '000123', 'rights_scope' => 'PR y MR declarados; SR sin declarar'];
    }

    private function save(User $owner, Tenant $tenant, ConnectionKind $kind, array $values, ?string $id = null): Model
    {
        $this->select($owner, $tenant);

        return app(SavePartyConnection::class)->execute($owner, $tenant, $kind, $id, $values);
    }

    private function evidence(User $owner, Tenant $tenant, ?DocumentVersion $previous = null, bool $scan = true): DocumentVersion
    {
        if (! config('documents.uploads_enabled')) {
            SyntheticDocumentEnvironment::configure();
        }
        $this->select($owner, $tenant);
        Queue::fake();
        $v = app(UploadDocumentVersion::class)->execute($owner, $tenant, $previous?->document_id, ['title' => 'Evidencia sintética privada', 'upload_key' => (string) Str::uuid(), 'expected_version' => $previous?->number], UploadedFile::fake()->createWithContent('evidence.txt', 'Synthetic exact evidence '.($previous ? 'two' : 'one')));
        if ($scan) {
            app()->call([Queue::pushed(ScanDocumentVersion::class)->first(fn ($j) => $j->versionId === $v->id), 'handle']);
        }

        return $v->fresh();
    }

    protected function tearDown(): void
    {
        if (config('documents.uploads_enabled')) {
            Storage::disk('documents')->deleteDirectory('tenants');
        }
        try {
            $this->artisan('migrate:fresh')->assertSuccessful();
        } finally {
            RefreshDatabaseState::$migrated = false;
            parent::tearDown();
        }
    }

    #[DataProvider('kinds')]
    public function test_local_drafts_capture_counterparts_without_accounts_rights_or_access(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $values = $this->values($kind, $a, $b);
        $this->actingAs($owner)->post(route($kind->route().'.store', $tenant), $values)->assertRedirect();
        $model = $kind->model();
        $record = $model::query()->sole();
        $this->select($owner, $tenant);
        $otherKind = $kind === ConnectionKind::Relationship ? ConnectionKind::Affiliation : ConnectionKind::Relationship;
        $this->assertFalse(Gate::forUser($owner)->allows('view', [$record, $tenant, $otherKind]));
        $this->assertFalse(Gate::forUser($owner)->allows('update', [$record, $tenant, $otherKind]));
        $this->assertSame('draft', $record->status);
        $this->assertNull($record->valid_from);
        $this->assertNull($record->valid_until);
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('connectionKind', $kind->value)->where('record.version', 1)->has('revisions.data', 1)->missing('record.user_id')->missing('record.shares'));
        if ($kind === ConnectionKind::Affiliation) {
            $this->assertSame('000123', $record->membership_reference);
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('tenant_memberships', 1);
        $this->assertDatabaseCount('resource_grants', 0);
        $this->assertNull($a->fresh()->party_id);
    }

    #[DataProvider('kinds')]
    public function test_scoped_crud_search_counts_and_choices_never_return_other_tenants(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner, 'A');
        [$a1,$a2] = $this->parties($owner, $a);
        $other = User::factory()->create();
        $b = $this->workspaceFor($other, 'B');
        [$b1,$b2] = $this->parties($other, $b);
        $ra = $this->save($owner, $a, $kind, $this->values($kind, $a1, $a2));
        $rb = $this->save($other, $b, $kind, $this->values($kind, $b1, $b2));
        $this->actingAs($owner)->get(route($kind->route().'.index', $a))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.id', $ra->id)->missing('records.data.0.authority')->missing('records.data.0.membership_reference'));
        $this->get(route($kind->route().'.index', [$a, 'search' => 'private@example.test']))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route($kind->route().'.create', $a))->assertInertia(fn (Assert $p) => $p->has('choices.parties', 2));
        foreach (['show', 'edit'] as $action) {
            $this->get(route($kind->route().'.'.$action, [$a, $rb]))->assertNotFound();
        }
        $this->patchJson(route($kind->route().'.update', [$a, $rb]), [...$this->values($kind, $a1, $a2), 'version' => 1])->assertNotFound();
        $this->postJson(route($kind->route().'.store', $a), $this->values($kind, $a1, $b2))->assertUnprocessable();
        foreach (['tenant_id' => $b->id, 'user_id' => $other->id, 'party_id' => (string) Str::uuid(), 'status' => 'verified', 'verification_status' => 'verified', 'connection_kind' => $kind === ConnectionKind::Relationship ? 'affiliation' : 'relationship'] as $key => $value) {
            $this->postJson(route($kind->route().'.store', $a), [...$this->values($kind, $a1, $a2), $key => $value])->assertUnprocessable();
        }
        $this->get(route($kind->route().'.show', [$a, $ra, 'connection_kind' => 'other']))->assertInertia(fn (Assert $p) => $p->where('connectionKind', $kind->value));
        $this->get(route($kind->route().'.index', $b))->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_private_read_and_tenant_scope_are_required_and_revocation_is_immediate(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind, $a, $b));
        $basic = User::factory()->create();
        $this->memberFor($tenant, $basic, ['tenant.view', 'parties.view', $kind->capability('view')]);
        $this->actingAs($basic)->get(route($kind->route().'.index', $tenant))->assertForbidden();
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertForbidden();
        $assigned = User::factory()->create();
        $this->memberFor($tenant, $assigned, ['tenant.view', 'parties.view', 'parties.view_private', $kind->capability('view')], false, 'assigned_resources');
        $this->actingAs($assigned)->get(route($kind->route().'.index', $tenant))->assertNotFound();
        $viewer = User::factory()->create();
        $membership = $this->memberFor($tenant, $viewer, ['tenant.view', 'parties.view', 'parties.view_private', $kind->capability('view')]);
        $this->actingAs($viewer)->get(route($kind->route().'.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false));
        $this->patchJson(route($kind->route().'.update', [$tenant, $record]), [...$this->values($kind, $a, $b), 'version' => 1])->assertForbidden();
        $membership->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_names_and_history_survive_counterpart_edits_and_stale_or_failed_updates(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $values = $this->values($kind, $a, $b);
        $record = $this->save($owner, $tenant, $kind, $values);
        $old = DB::table($kind->revisions())->value('snapshot');
        $name = $kind === ConnectionKind::Relationship ? 'represented_name' : 'party_name';
        $a->update(['display_name' => 'Nuevo nombre provisional']);
        $this->actingAs($owner)->patch(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 1, 'source_note' => 'Nueva procedencia'])->assertRedirect();
        $this->assertSame('Persona sintética', $record->fresh()->{$name});
        $this->assertSame($old, DB::table($kind->revisions())->where('version', 1)->value('snapshot'));
        $this->patchJson(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 1])->assertUnprocessable();
        $this->select($owner, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('synthetic audit failure'));
        try {
            app(SavePartyConnection::class)->execute($owner, $tenant, $kind, $record->id, [...$values, 'version' => 2, 'source_note' => 'Rollback']);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('synthetic audit failure', $e->getMessage());
        }
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame('Nueva procedencia', $record->fresh()->source_note);
        $this->assertSame(2, DB::table($kind->revisions())->count());
    }

    public function test_hidden_catalog_scope_is_preserved_without_exposing_ids_labels_or_resources(): void
    {
        $kind = ConnectionKind::Relationship;
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Obra reservada', 'alternate_titles' => [], 'contributors' => []]);
        $record = $this->save($owner, $tenant, $kind, [...$this->values($kind, $a, $b), 'scope_kind' => 'work', 'work_id' => $work->id]);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'parties.view', 'parties.view_private', $kind->capability('view'), $kind->capability('update')]);
        $this->actingAs($editor)->get(route($kind->route().'.edit', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_edit_scope', false)->missing('record.work_id')->missing('record.scope_label')->missing('choices.resources.work'));
        $values = $this->values($kind, $a, $b);
        unset($values['scope_kind']);
        $this->patch(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 1, 'source_note' => 'Cambio limitado'])->assertRedirect();
        $this->assertSame($work->id, $record->fresh()->work_id);
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertDontSee($work->id, false)->assertDontSee('Obra reservada', false)->assertInertia(fn (Assert $p) => $p->missing('revisions.data.0.snapshot.scope_label'));
        $this->patchJson(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 2, 'scope_kind' => 'party'])->assertUnprocessable();
        $this->get(route('works.show', [$tenant, $work]))->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_exact_evidence_versions_are_append_only_and_document_permissions_remain_independent(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $v1 = $this->evidence($owner, $tenant);
        $v2 = $this->evidence($owner, $tenant, $v1);
        $values = $this->values($kind, $a, $b);
        $record = $this->save($owner, $tenant, $kind, [...$values, 'evidence_version_ids' => [$v1->id]]);
        $this->save($owner, $tenant, $kind, [...$values, 'version' => 1, 'evidence_version_ids' => [$v2->id]], $record->id);
        $this->assertSame(2, DB::table($kind->evidence())->count());
        $this->actingAs($owner)->get(route($kind->route().'.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.version_id', $v2->id)->where('revisions.data.1.snapshot.evidence.0.version_id', $v1->id)->where('record.evidence.0.can_download', true)->missing('record.evidence.0.storage_path'));
        $viewer = User::factory()->create();
        $this->memberFor($tenant, $viewer, ['tenant.view', 'parties.view', 'parties.view_private', $kind->capability('view'), 'documents.view']);
        $this->actingAs($viewer)->get(route($kind->route().'.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.can_download', false));
        $this->get(route('documents.download', [$tenant, $v1->document_id, $v1]))->assertForbidden();
        $hidden = User::factory()->create();
        $this->memberFor($tenant, $hidden, ['tenant.view', 'parties.view', 'parties.view_private', $kind->capability('view'), $kind->capability('update')]);
        $this->actingAs($hidden)->get(route($kind->route().'.edit', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.can_view_evidence', false)->missing('record.evidence')->has('choices.evidence', 0));
        $this->patch(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 2, 'evidence_version_ids' => []])->assertRedirect();
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertDontSee($v1->id, false)->assertDontSee($v2->id, false)->assertInertia(fn (Assert $p) => $p->missing('record.evidence')->missing('revisions.data.0.snapshot.evidence'));
        $this->assertSame(3, DB::table($kind->evidence())->count());
        $this->patchJson(route($kind->route().'.update', [$tenant, $record]), [...$values, 'version' => 3, 'evidence_version_ids' => [$v1->id]])->assertUnprocessable();
    }

    #[DataProvider('kinds')]
    public function test_new_quarantined_or_foreign_evidence_is_denied_and_unavailable_old_evidence_is_preserved(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $clean = $this->evidence($owner, $tenant);
        $pending = $this->evidence($owner, $tenant, null, false);
        $other = User::factory()->create();
        $foreign = $this->workspaceFor($other);
        $vOther = $this->evidence($other, $foreign);
        $values = $this->values($kind, $a, $b);
        $this->actingAs($owner);
        foreach ([$pending->id, $vOther->id, (string) Str::uuid()] as $id) {
            $this->postJson(route($kind->route().'.store', $tenant), [...$values, 'evidence_version_ids' => [$id]])->assertUnprocessable();
        }
        $record = $this->save($owner, $tenant, $kind, [...$values, 'evidence_version_ids' => [$clean->id]]);
        Storage::disk('documents')->delete($clean->storage_path);
        $this->get(route('documents.download', [$tenant, $clean->document_id, $clean]))->assertStatus(409);
        $this->assertSame('blocked', $clean->fresh()->scan_status);
        $this->save($owner, $tenant, $kind, [...$values, 'version' => 1, 'evidence_version_ids' => [$clean->id]], $record->id);
        $this->get(route($kind->route().'.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('record.evidence.0.can_download', false));
        $this->assertSame(2, DB::table($kind->evidence())->count());
        $this->get(route('documents.download', [$tenant, $clean->document_id, $clean]))->assertStatus(409);
    }

    #[DataProvider('kinds')]
    public function test_database_enforces_same_tenant_endpoints_dates_and_immutable_revisions_and_evidence(ConnectionKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        [$a,$b] = $this->parties($owner, $tenant);
        $v = $this->evidence($owner, $tenant);
        $record = $this->save($owner, $tenant, $kind, [...$this->values($kind, $a, $b), 'evidence_version_ids' => [$v->id]]);
        $other = User::factory()->create();
        $foreign = $this->workspaceFor($other);
        [$c,$d] = $this->parties($other, $foreign);
        $foreignField = $kind === ConnectionKind::Relationship ? 'representative_id' : 'organization_id';
        foreach ([[$foreignField => $d->id], ['valid_from' => '2027-01-02', 'valid_until' => '2027-01-01'], ['status' => 'active']] as $change) {
            try {
                DB::transaction(fn () => DB::table($kind->table())->insert([...$record->getAttributes(), ...$change, 'id' => (string) Str::uuid()]));
                $this->fail('Bad data accepted');
            } catch (QueryException $e) {
                $this->assertContains($e->getCode(), ['23503', '23514']);
            }
        }
        foreach ([$kind->revisions(), $kind->evidence()] as $table) {
            foreach (["UPDATE {$table} SET tenant_id=tenant_id", "DELETE FROM {$table}", ($table === $kind->revisions() ? 'TRUNCATE '.$kind->revisions().', '.$kind->evidence() : 'TRUNCATE '.$table)] as $sql) {
                try {
                    DB::transaction(fn () => DB::statement($sql));
                    $this->fail('Immutable history modified');
                } catch (QueryException $e) {
                    $this->assertSame('23514', $e->getCode());
                }
            }
        }
        $v2 = $this->evidence($owner, $tenant, $v);
        $link = (array) DB::table($kind->evidence())->sole();
        try {
            DB::transaction(function () use ($kind, $link, $v2) {
                DB::table($kind->evidence())->insert([...$link, 'id' => (string) Str::uuid(), 'document_version_id' => $v2->id]);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('An old revision cannot gain another evidence.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        $revision = (array) DB::table($kind->revisions())->sole();
        try {
            DB::transaction(function () use ($kind, $revision, $v2) {
                $snapshot = json_decode($revision['snapshot'], true, flags: JSON_THROW_ON_ERROR);
                $snapshot['evidence_version_ids'] = [$v2->id];
                DB::table($kind->revisions())->insert([...$revision, 'id' => (string) Str::uuid(), 'version' => 99, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('A revision must commit its complete evidence set.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        $this->assertSame(1, DB::table($kind->revisions())->count());
        $this->assertSame(1, DB::table($kind->evidence())->count());
    }

    public function test_relationship_scopes_require_one_authorized_typed_target_and_no_self_representation(): void
    {
        $kind = ConnectionKind::Relationship;
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner);
        [$one,$two] = $this->parties($owner, $a);
        $other = User::factory()->create();
        $b = $this->workspaceFor($other);
        $this->select($other, $b);
        $w = app(SaveWork::class)->execute($other, $b, null, ['title' => 'Foreign', 'alternate_titles' => [], 'contributors' => []]);
        $this->actingAs($owner);
        foreach ([['representative_id' => $one->id], ['scope_kind' => 'work'], ['scope_kind' => 'work', 'work_id' => $w->id], ['scope_kind' => 'party', 'work_id' => $w->id], ['valid_from' => '2027-01-02', 'valid_until' => '2027-01-01']] as $change) {
            $this->postJson(route($kind->route().'.store', $a), [...$this->values($kind, $one, $two), ...$change])->assertUnprocessable();
        }
        $this->assertDatabaseCount('party_relationships', 0);
    }

    public function test_a_matching_existing_account_gets_no_membership_grants_or_catalog_and_workspace_permissions_do_not_leak(): void
    {
        $actor = User::factory()->create();
        $a = $this->workspaceFor($actor);
        [$p1,$p2] = $this->parties($actor, $a);
        $counterpartAccount = User::factory()->create(['email' => 'private@example.test']);
        $kind = ConnectionKind::Relationship;
        $one = $this->save($actor, $a, $kind, $this->values($kind, $p1, $p2));
        $this->actingAs($counterpartAccount)->get(route('party-relationships.show', [$a, $one]))->assertNotFound();
        $this->assertSame(1, $a->memberships()->count());
        $this->assertDatabaseCount('resource_grants', 0);
        $this->assertNull($p1->fresh()->party_id);
        $owner = User::factory()->create();
        $b = $this->workspaceFor($owner);
        [$b1,$b2] = $this->parties($owner, $b);
        $two = $this->save($owner, $b, $kind, $this->values($kind, $b1, $b2));
        $this->memberFor($b, $actor, ['tenant.view', 'parties.view', 'parties.view_private', 'parties.relationship.view']);
        $this->actingAs($actor)->get(route('party-relationships.show', [$a, $one]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
        $this->get(route('party-relationships.show', [$b, $two]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false));
        $this->patchJson(route('party-relationships.update', [$b, $two]), [...$this->values($kind, $b1, $b2), 'version' => 1])->assertForbidden();
        $this->get(route('party-relationships.show', [$a, $one]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth')->missing('record')->missing('workspace')->missing('records'));
    }
}
