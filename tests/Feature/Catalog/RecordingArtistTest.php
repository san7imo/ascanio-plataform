<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveArtistProfile;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\Recording;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Jobs\SendResourceInvitation;
use App\Modules\IdentityAccess\Mail\ResourceInvitationMail;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\CatalogGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class RecordingArtistTest extends TestCase
{
    use RefreshDatabase, WorkspaceFixtures;

    public static function kinds(): array
    {
        return [[CatalogKind::Recording], [CatalogKind::ArtistProfile]];
    }

    private function select(User $actor, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
    }

    private function values(CatalogKind $kind, string $title = 'Synthetic catalog'): array
    {
        return $kind === CatalogKind::Recording ? ['title' => $title, 'version_name' => null, 'duration_ms' => null, 'isrc' => null, 'explicit' => null, 'contributors' => []] : ['name' => $title, 'kind' => 'group', 'aliases' => [], 'bio' => 'Biografía privada sintética', 'members' => []];
    }

    private function save(User $actor, Tenant $tenant, CatalogKind $kind, array $values, ?string $id = null): Model
    {
        $this->select($actor, $tenant);

        return app($kind === CatalogKind::Recording ? SaveRecording::class : SaveArtistProfile::class)->execute($actor, $tenant, $id, $values);
    }

    private function party(User $actor, Tenant $tenant, string $name = 'Contraparte sintética'): TenantParty
    {
        return TenantParty::create(['tenant_id' => $tenant->id, 'created_by' => $actor->id, 'kind' => 'person', 'display_name' => $name, 'email' => 'private@example.test', 'notes' => 'Notas privadas no compartidas', 'version' => 1, 'source' => 'manual', 'verification_status' => 'provisional']);
    }

    private function work(User $actor, Tenant $tenant, string $title): Model
    {
        $this->select($actor, $tenant);

        return app(SaveWork::class)->execute($actor, $tenant, null, ['title' => $title, 'alternate_titles' => [], 'lyrics' => 'Letra privada de composición', 'contributors' => []]);
    }

    private function invite(User $owner, Tenant $tenant, CatalogKind $kind, Model $record, User $recipient, string $projection = 'summary'): ResourceInvitation
    {
        $this->select($owner, $tenant);
        $proof = $this->proofFor($owner);

        return app(ShareCatalogResource::class)->invite($owner, $tenant, $kind, $record->id, $recipient->email, $projection, 7, $proof);
    }

    private function proof(ResourceInvitation $i): array
    {
        return ['id' => $i->id, 'hash' => $i->token_hash, 'until' => now()->addHour()->timestamp];
    }

    private function accept(User $recipient, ResourceInvitation $invitation): ResourceGrant
    {
        return app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invitation));
    }

    public function test_recording_work_many_to_many_and_group_members_are_independent_declared_records(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $one = $this->party($owner, $tenant, 'Una persona');
        $two = $this->party($owner, $tenant, 'Otra persona');
        $profile = $this->save($owner, $tenant, CatalogKind::ArtistProfile, [...$this->values(CatalogKind::ArtistProfile, 'Grupo sintético'), 'members' => [['tenant_party_id' => $one->id], ['tenant_party_id' => $two->id]]]);
        $w1 = $this->work($owner, $tenant, 'Composición sin grabación');
        $w2 = $this->work($owner, $tenant, 'Segunda composición');
        $values = [...$this->values(CatalogKind::Recording, 'Medley declarado'), 'work_ids' => [$w1->id, $w2->id], 'contributors' => [['tenant_party_id' => $one->id, 'role_code' => 'performer', 'artist_profile_id' => $profile->id]]];
        $this->actingAs($owner)->post(route('recordings.store', $tenant), $values)->assertRedirect();
        $record = Recording::query()->sole();
        $this->assertNull($record->isrc);
        $this->assertNull($record->duration_ms);
        $this->assertNull($record->explicit);
        $this->get(route('recordings.show', [$tenant, $record]))->assertOk()->assertInertia(fn (Assert $p) => $p->has('record.works', 2)->where('record.contributors.0.artist_name', 'Grupo sintético')->where('record.can_update', true));
        $this->get(route('artists.show', [$tenant, $profile]))->assertOk()->assertInertia(fn (Assert $p) => $p->has('record.members', 2)->where('record.kind', 'group')->missing('record.members.0.email'));
        $this->save($owner, $tenant, CatalogKind::Recording, [...$this->values(CatalogKind::Recording, 'Otra grabación'), 'work_ids' => [$w1->id]]);
        $this->assertSame(2, DB::table('recording_works')->where('work_id', $w1->id)->count());
        $this->assertDatabaseCount('users', 1);
        $this->assertSame(1, $tenant->memberships()->count());
        $this->get(route('works.create', $tenant))->assertInertia(fn (Assert $p) => $p->has('choices.roles', 4));
        $this->assertSame('draft', json_decode(DB::table('recording_revisions')->where('recording_id', $record->id)->value('snapshot'), true)['status']);
    }

    #[DataProvider('kinds')]
    public function test_scope_applies_to_crud_search_counts_forms_and_client_type_input(CatalogKind $kind): void
    {
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner);
        $outsider = User::factory()->create();
        $b = $this->workspaceFor($outsider);
        $one = $this->save($owner, $a, $kind, $this->values($kind, 'Visible A'));
        $hidden = $this->save($outsider, $b, $kind, $this->values($kind, 'Secret B'));
        $prefix = $kind->route();
        $this->actingAs($owner)->get(route($prefix.'.index', $a).'?search=Secret')->assertOk()->assertInertia(fn (Assert $p) => $p->where('records.total', 0)->where('catalogKind', $kind->value));
        $this->get(route($prefix.'.index', $a).'?catalog_kind=work')->assertInertia(fn (Assert $p) => $p->where('catalogKind', $kind->value)->where('records.total', 1));
        foreach ([$a, $b] as $workspace) {
            $this->get(route($prefix.'.show', [$workspace, $hidden]))->assertNotFound();
            $this->patchJson(route($prefix.'.update', [$workspace, $hidden]), [...$this->values($kind), 'version' => 1])->assertNotFound();
        }
        $this->postJson(route($prefix.'.store', $a), [...$this->values($kind), 'tenant_id' => $b->id, 'catalog_kind' => 'work'])->assertUnprocessable();
        $party = $this->party($outsider, $b);
        $field = $kind === CatalogKind::Recording ? 'contributors' : 'members';
        $entry = ['tenant_party_id' => $party->id, ...($kind === CatalogKind::Recording ? ['role_code' => 'performer'] : [])];
        $this->postJson(route($prefix.'.store', $a), [...$this->values($kind), $field => [$entry]])->assertUnprocessable();
        $this->get(route($prefix.'.edit', [$a, $one]))->assertOk()->assertDontSee('private@example.test');
    }

    public function test_recording_links_reject_cross_tenant_targets_and_role_context_is_checked_by_postgresql(): void
    {
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner);
        $other = User::factory()->create();
        $b = $this->workspaceFor($other);
        $party = $this->party($owner, $a);
        $work = $this->work($owner, $a, 'Obra local');
        $foreignWork = $this->work($other, $b, 'Obra ajena');
        $profile = $this->save($other, $b, CatalogKind::ArtistProfile, $this->values(CatalogKind::ArtistProfile));
        $this->actingAs($owner)->postJson(route('recordings.store', $a), [...$this->values(CatalogKind::Recording), 'work_ids' => [$foreignWork->id]])->assertUnprocessable();
        $this->postJson(route('recordings.store', $a), [...$this->values(CatalogKind::Recording), 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'performer', 'artist_profile_id' => $profile->id]]])->assertUnprocessable();
        $record = $this->save($owner, $a, CatalogKind::Recording, $this->values(CatalogKind::Recording));
        foreach ([['work_contributors', 'work_id', $work->id, 'producer'], ['recording_contributors', 'recording_id', $record->id, 'composer']] as [$table,$target,$id,$role]) {
            try {
                DB::transaction(fn () => DB::table($table)->insert(['id' => (string) Str::uuid(), 'tenant_id' => $a->id, $target => $id, 'tenant_party_id' => $party->id, 'contributor_role_id' => DB::table('contributor_roles')->where('code', $role)->value('id'), 'credited_name' => 'Synthetic', 'position' => 1]));
                $this->fail('Credit role context must be checked.');
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode());
            }
        }
    }

    public function test_profile_grant_never_propagates_to_matching_or_linked_recordings(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($owner, $tenant);
        $profile = $this->save($owner, $tenant, CatalogKind::ArtistProfile, [...$this->values(CatalogKind::ArtistProfile, 'Mismo nombre'), 'members' => [['tenant_party_id' => $party->id]]]);
        $record = $this->save($owner, $tenant, CatalogKind::Recording, [...$this->values(CatalogKind::Recording, 'Mismo nombre'), 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'performer', 'artist_profile_id' => $profile->id]]]);
        $recipient = User::factory()->create();
        $this->memberFor($tenant, $recipient, ['tenant.view']);
        $grant = $this->accept($recipient, $this->invite($owner, $tenant, CatalogKind::ArtistProfile, $profile, $recipient, 'credits'));
        $this->actingAs($recipient)->get(route('shared-artists.show', $grant))->assertOk()->assertInertia(fn (Assert $p) => $p->has('record.members', 1)->missing('record.bio')->missing('record.members.0.tenant_party_id')->missing('recordings'));
        $this->get(route('recordings.index', $tenant))->assertForbidden();
        $this->get(route('recordings.show', [$tenant, $record]))->assertNotFound();
        $this->get(route('shared-recordings.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route('shared-recordings.show', $grant))->assertNotFound();
        $this->get(route('artists.index', $tenant))->assertOk()->assertInertia(fn (Assert $p) => $p->where('records.total', 1));
    }

    public function test_recording_credit_grant_only_discloses_names_not_related_aggregates(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($owner, $tenant);
        $work = $this->work($owner, $tenant, 'Obra privada vinculada');
        $profile = $this->save($owner, $tenant, CatalogKind::ArtistProfile, [...$this->values(CatalogKind::ArtistProfile, 'Artista declarado'), 'members' => [['tenant_party_id' => $party->id]]]);
        $record = $this->save($owner, $tenant, CatalogKind::Recording, [...$this->values(CatalogKind::Recording, 'Grabación compartida'), 'work_ids' => [$work->id], 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'performer', 'artist_profile_id' => $profile->id]]]);
        $recipient = User::factory()->create();
        $own = $this->workspaceFor($recipient, 'Espacio del destinatario');
        $grant = $this->accept($recipient, $this->invite($owner, $tenant, CatalogKind::Recording, $record, $recipient, 'credits'));
        $this->actingAs($recipient)->withSession(['current_workspace_id' => $own->id])->get(route('shared-recordings.show', $grant))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('record.contributors.0.artist_name', 'Artista declarado')->missing('record.contributors.0.artist_profile_id')->missing('record.contributors.0.tenant_party_id')->missing('record.works')->missing('record.work_ids')->missing('revisions')->missing('record.id'))
            ->assertDontSee('private@example.test')->assertDontSee('Biografía privada sintética')->assertDontSee('Letra privada de composición')->assertDontSee($work->id);
        $this->get(route('shared-recordings.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.display_name', 'Grabación compartida'));
        $this->get(route('shared-works.index'))->assertInertia(fn (Assert $p) => $p->where('works.total', 0));
        $this->get(route('shared-artists.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route('shared-documents.index'))->assertInertia(fn (Assert $p) => $p->where('documents.total', 0));
        $this->get(route('shared-documents.download', $grant))->assertNotFound();
        $this->assertSame(1, $tenant->memberships()->count());
    }

    #[DataProvider('kinds')]
    public function test_assigned_editor_needs_both_grant_and_capability_without_catalog_wide_visibility(CatalogKind $kind): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind, 'Asignado'));
        $hidden = $this->save($owner, $tenant, $kind, $this->values($kind, 'Oculto'));
        $editor = User::factory()->create();
        $membership = $this->memberFor($tenant, $editor, ['tenant.view']);
        $role = Role::create(['tenant_id' => $tenant->id, 'code' => 'assigned', 'name' => 'Edición asignada']);
        DB::table('role_permissions')->insert(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('code', $kind->capability('update'))->value('id'), 'is_delegable' => false]);
        DB::table('membership_roles')->insert(['tenant_id' => $tenant->id, 'membership_id' => $membership->id, 'role_id' => $role->id, 'access_scope' => 'assigned_resources']);
        $prefix = $kind->route();
        $this->actingAs($editor)->get(route($prefix.'.index', $tenant))->assertForbidden();
        $grant = $this->accept($editor, $this->invite($owner, $tenant, $kind, $record, $editor, 'editor'));
        $this->actingAs($editor)->get(route($prefix.'.index', $tenant))->assertOk()->assertInertia(fn (Assert $p) => $p->where('records.total', 1));
        $this->get(route($prefix.'.index', $tenant).'?search=Oculto')->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route($prefix.'.show', [$tenant, $hidden]))->assertNotFound();
        $this->patch(route($prefix.'.update', [$tenant, $record]), [...$this->values($kind, 'Edición autorizada'), 'version' => 1])->assertRedirect();
        $this->postJson(route($prefix.'.store', $tenant), $this->values($kind))->assertForbidden();
        $this->get(route($prefix.'.sharing.index', [$tenant, $record]))->assertForbidden();
        $this->get(route($prefix.'.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->where('revisions', null));
        $membership->update(['status' => 'revoked', 'revoked_at' => now(), 'access_version' => $membership->access_version + 1]);
        $this->get(route('shared-'.$prefix.'.show', $grant))->assertNotFound();
        $this->get(route($prefix.'.show', [$tenant, $record]))->assertNotFound();
    }

    public function test_metadata_editor_preserves_opaque_links_and_captured_names_without_directory_permissions(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($owner, $tenant);
        $work = $this->work($owner, $tenant, 'Obra oculta al editor');
        $profile = $this->save($owner, $tenant, CatalogKind::ArtistProfile, $this->values(CatalogKind::ArtistProfile, 'Alias capturado'));
        $credit = ['tenant_party_id' => $party->id, 'role_code' => 'performer', 'artist_profile_id' => $profile->id];
        $record = $this->save($owner, $tenant, CatalogKind::Recording, [...$this->values(CatalogKind::Recording), 'work_ids' => [$work->id], 'contributors' => [$credit]]);
        $party->update(['display_name' => 'Nombre posterior']);
        $this->save($owner, $tenant, CatalogKind::ArtistProfile, [...$this->values(CatalogKind::ArtistProfile, 'Alias posterior'), 'version' => 1], $profile->id);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.recording.view', 'catalog.recording.update']);
        $this->actingAs($editor)->get(route('recordings.edit', [$tenant, $record]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('choices.can_link_works', false)->where('choices.can_link_profiles', false)->missing('record.works')->missing('record.contributors.0.artist_profile_id')->has('choices.parties', 1)->missing('record.contributors.0.email'));
        $this->patch(route('recordings.update', [$tenant, $record]), [...$this->values(CatalogKind::Recording, 'Metadata revisada'), 'contributors' => [['tenant_party_id' => $party->id, 'role_code' => 'performer']], 'version' => 1])->assertRedirect();
        $this->assertDatabaseHas('recording_works', ['recording_id' => $record->id, 'work_id' => $work->id]);
        $this->assertDatabaseHas('recording_contributors', ['recording_id' => $record->id, 'artist_profile_id' => $profile->id, 'artist_name' => 'Alias capturado', 'credited_name' => 'Contraparte sintética']);
        foreach ([$work->id, (string) Str::uuid()] as $id) {
            $this->patchJson(route('recordings.update', [$tenant, $record]), [...$this->values(CatalogKind::Recording), 'work_ids' => [$id], 'version' => 2])->assertUnprocessable()->assertJsonValidationErrors('work_ids');
        }
        $this->get(route('recordings.show', [$tenant, $record]))->assertInertia(fn (Assert $p) => $p->missing('revisions.data.0.snapshot.work_ids')->missing('revisions.data.0.snapshot.contributors.0.artist_profile_id')->missing('revisions.data.0.snapshot.contributors.0.tenant_party_id'));
    }

    #[DataProvider('kinds')]
    public function test_stale_updates_revision_mutations_and_audit_failure_cannot_corrupt_history(CatalogKind $kind): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind));
        $prefix = $kind->route();
        $this->actingAs($owner)->patch(route($prefix.'.update', [$tenant, $record]), [...$this->values($kind, 'Revisión dos'), 'version' => 1])->assertRedirect();
        $this->patchJson(route($prefix.'.update', [$tenant, $record]), [...$this->values($kind, 'Obsoleto'), 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame(2, $record->fresh()->version);
        // Exercise the immutable trigger even when master ownership references a Recording revision.
        foreach (['update', 'delete', 'truncate'] as $operation) {
            try {
                DB::transaction(function () use ($kind, $operation) {
                    $table = $kind->value.'_revisions';
                    match ($operation) {
                        'update' => DB::table($table)->update(['snapshot' => '{}']),'delete' => DB::table($table)->delete(),'truncate' => DB::statement('TRUNCATE '.$table.' CASCADE')
                    };
                });
                $this->fail('Revision mutation must fail.');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
        $this->select($owner, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        try {
            $this->save($owner, $tenant, $kind, [...$this->values($kind, 'Rollback'), 'version' => 2], $record->id);
            $this->fail('Audit failure must roll back.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        }
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame(2, DB::table($kind->value.'_revisions')->count());
    }

    #[DataProvider('kinds')]
    public function test_invitation_recipient_revocation_source_authority_expiry_and_counts_fail_closed(CatalogKind $kind): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind));
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $wrong = User::factory()->create();
        try {
            $this->accept($wrong, $invite);
            $this->fail('Wrong recipient must fail.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('resource_grants', 0);
        }
        $this->actingAs($recipient)->withSession(['resource_invitation_proof' => $this->proof($invite)])->get(route('resource-invitations.review'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('catalog/InvitationReview')->where('catalogKind', $kind->value)->missing('invitation.bio'));
        $this->post(route('resource-invitations.accept'), ['confirmation' => true])->assertRedirect();
        $grant = ResourceGrant::query()->sole();
        try {
            $this->accept($recipient, $invite);
            $this->fail('Consumed invitation must fail.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('resource_grants', 1);
        }
        $prefix = 'shared-'.$kind->route();
        $this->get(route($prefix.'.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.display_name', 'Synthetic catalog'));
        $this->select($owner, $tenant);
        app(ShareCatalogResource::class)->manage($owner, $tenant, $kind, $record->id, $invite->id, false);
        $this->get(route($prefix.'.show', $grant))->assertNotFound();
        $this->get(route($prefix.'.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $other = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $newGrant = $this->accept($recipient, $other);
        $permission = DB::table('permissions')->where('code', $kind->capability('view'))->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $permission)->update(['is_delegable' => false]);
        $this->get(route($prefix.'.show', $newGrant))->assertNotFound();
        $this->get(route($prefix.'.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $permission)->update(['is_delegable' => true]);
        $this->travel(8)->days();
        $this->get(route($prefix.'.show', $newGrant))->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_database_rejects_multiple_cross_tenant_and_invitation_mismatched_typed_targets(CatalogKind $kind): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind));
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $grant = $this->accept($recipient, $invite);
        $another = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $other = $this->save($owner, $tenant, $kind, $this->values($kind, 'Otro'));
        try {
            DB::transaction(fn () => DB::table('resource_grants')->insert([...$grant->getAttributes(), 'id' => (string) Str::uuid(), 'invitation_id' => $another->id, $kind->target() => $other->id]));
            $this->fail('Grant target mismatch must fail.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }
        foreach ([[$kind->target() => null], ['work_id' => (string) Str::uuid()], ['projection' => 'file'], ['purpose' => 'work_access']] as $changes) {
            try {
                DB::transaction(fn () => DB::table('resource_invitations')->insert([...$another->getAttributes(), ...$changes, 'id' => (string) Str::uuid()]));
                $this->fail('Invalid typed target must fail.');
            } catch (QueryException $e) {
                $this->assertContains($e->getCode(), ['23503', '23514']);
            }
        }
    }

    #[DataProvider('kinds')]
    public function test_summary_and_membership_independent_read_grants_do_not_reveal_rosters_or_credits(CatalogKind $kind): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($owner, $tenant);
        $field = $kind === CatalogKind::Recording ? 'contributors' : 'members';
        $entry = ['tenant_party_id' => $party->id, ...($kind === CatalogKind::Recording ? ['role_code' => 'producer'] : [])];
        $record = $this->save($owner, $tenant, $kind, [...$this->values($kind), $field => [$entry]]);
        $recipient = User::factory()->create();
        $membership = $this->memberFor($tenant, $recipient, ['tenant.view']);
        $grant = $this->accept($recipient, $this->invite($owner, $tenant, $kind, $record, $recipient));
        $membership->update(['status' => 'revoked', 'revoked_at' => now(), 'access_version' => $membership->access_version + 1]);
        $this->actingAs($recipient)->get(route('shared-'.$kind->route().'.show', $grant))->assertOk()->assertInertia(fn (Assert $p) => $p->missing('record.contributors')->missing('record.members')->missing('record.bio')->missing('record.works')->missing('revisions'));
        $recipient->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(0, app(CatalogGrantAccess::class)->query($recipient, $kind)->count());
    }

    #[DataProvider('kinds')]
    public function test_one_account_changes_workspaces_without_reusing_an_owner_permission(CatalogKind $kind): void
    {
        $actor = User::factory()->create();
        $a = $this->workspaceFor($actor);
        $other = User::factory()->create();
        $b = $this->workspaceFor($other);
        $this->memberFor($b, $actor, ['tenant.view', $kind->capability('view')]);
        $ra = $this->save($actor, $a, $kind, $this->values($kind, 'A'));
        $rb = $this->save($other, $b, $kind, $this->values($kind, 'B'));
        $prefix = $kind->route();
        $this->actingAs($actor)->get(route($prefix.'.show', [$a, $ra]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
        $this->get(route($prefix.'.show', [$b, $rb]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false));
        $this->patchJson(route($prefix.'.update', [$b, $rb]), [...$this->values($kind), 'version' => 1])->assertForbidden();
        $this->get(route($prefix.'.show', [$a, $ra]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
    }

    #[DataProvider('kinds')]
    public function test_catalog_mail_blocks_a_withdrawn_source_and_an_old_delivery_generation(CatalogKind $kind): void
    {
        Queue::fake();
        Mail::fake();
        config(['mail.default' => 'array']);
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind));
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $old = Queue::pushed(SendResourceInvitation::class)->first();
        $this->select($owner, $tenant);
        app(ShareCatalogResource::class)->manage($owner, $tenant, $kind, $record->id, $invite->id, true);
        app()->call([$old, 'handle']);
        Mail::assertNothingSent();
        $permission = DB::table('permissions')->where('code', $kind->capability('view'))->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $permission)->update(['is_delegable' => false]);
        $job = Queue::pushed(SendResourceInvitation::class)->last();
        app()->call([$job, 'handle']);
        $this->assertSame('blocked', $invite->fresh()->delivery_status);
        Mail::assertNothingSent();
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->tenant();
    }

    #[DataProvider('kinds')]
    public function test_encrypted_catalog_mail_revalidates_authority_and_clears_context(CatalogKind $kind): void
    {
        Queue::fake();
        Mail::fake();
        config(['mail.default' => 'array']);
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $record = $this->save($owner, $tenant, $kind, $this->values($kind));
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $kind, $record, $recipient);
        $job = Queue::pushed(SendResourceInvitation::class)->first();
        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        Mail::assertSent(ResourceInvitationMail::class, 1);
        $this->assertSame('simulated', $invite->fresh()->delivery_status);
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->tenant();
    }
}
