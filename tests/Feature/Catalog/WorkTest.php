<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Models\Work;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\Jobs\SendResourceInvitation;
use App\Modules\IdentityAccess\Mail\ResourceInvitationMail;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class WorkTest extends TestCase
{
    use RefreshDatabase, WorkspaceFixtures;

    private function select(User $user, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $user->id)->sole());
    }

    private function values(string $title = 'Obra sintética sin grabación', array $credits = []): array
    {
        return ['title' => $title, 'alternate_titles' => [], 'language' => null, 'iswc' => null, 'lyrics' => 'Letra privada sintética', 'contributors' => $credits];
    }

    private function work(User $owner, Tenant $tenant, string $title = 'Obra sintética sin grabación', array $credits = []): Work
    {
        $this->select($owner, $tenant);

        return app(SaveWork::class)->execute($owner, $tenant, null, $this->values($title, $credits));
    }

    private function party(Tenant $tenant, User $owner, string $name = 'Compositora sintética'): TenantParty
    {
        return TenantParty::create(['tenant_id' => $tenant->id, 'created_by' => $owner->id, 'display_name' => $name, 'kind' => 'person', 'source' => 'manual', 'verification_status' => 'provisional', 'version' => 1, 'email' => 'private@example.test', 'notes' => 'Nota privada no compartida']);
    }

    private function invite(User $owner, Tenant $tenant, Work $work, User $recipient, string $projection = 'summary'): ResourceInvitation
    {
        $this->select($owner, $tenant);

        $proof = $this->proofFor($owner);

        return app(ShareWork::class)->invite($owner, $tenant, $work->id, $recipient->email, $projection, 7, $proof);
    }

    private function proof(ResourceInvitation $invitation): array
    {
        return ['id' => $invitation->id, 'hash' => $invitation->token_hash, 'until' => now()->addHour()->timestamp];
    }

    public function test_owner_can_create_a_composition_without_recording_or_identifiers_with_local_credits(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($tenant, $owner);
        $payload = $this->values(credits: [['tenant_party_id' => $party->id, 'role_code' => 'composer', 'credited_name' => 'Crédito declarado']]);
        $this->actingAs($owner)->post(route('works.store', $tenant), $payload)->assertRedirect();
        $work = Work::query()->sole();
        $this->assertNull($work->iswc);
        $this->assertSame($tenant->id, $work->tenant_id);
        $this->assertDatabaseHas('work_contributors', ['tenant_id' => $tenant->id, 'work_id' => $work->id, 'tenant_party_id' => $party->id, 'credited_name' => 'Crédito declarado']);
        $this->assertDatabaseCount('work_revisions', 1);
        $this->assertSame('draft', json_decode(DB::table('work_revisions')->where('work_id', $work->id)->value('snapshot'), true)['status']);
        $this->get(route('works.index', $tenant))->assertOk()->assertInertia(fn (Assert $p) => $p->where('works.total', 1)->where('workspace.can_view_works', true));
        $this->get(route('works.show', [$tenant, $work]))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.can_update', true)->where('work.contributors.0.credited_name', 'Crédito declarado')->missing('work.contributors.0.email')->missing('work.contributors.0.share')->missing('recording'));
        $this->assertSame(1, $tenant->memberships()->count());
    }

    public function test_private_routes_search_counts_and_credit_references_are_tenant_scoped(): void
    {
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner, 'A');
        $outsider = User::factory()->create();
        $b = $this->workspaceFor($outsider, 'B');
        $wa = $this->work($owner, $a, 'Visible A');
        $wb = $this->work($outsider, $b, 'Secret B');
        $partyB = $this->party($b, $outsider);
        $this->actingAs($owner)->get(route('works.index', $a).'?search=Secret')->assertInertia(fn (Assert $p) => $p->where('works.total', 0));
        $this->get(route('works.show', [$a, $wb]))->assertNotFound();
        $this->get(route('works.show', [$b, $wb]))->assertNotFound();
        $this->get(route('works.edit', [$a, $wb]))->assertNotFound();
        $this->patchJson(route('works.update', [$a, $wb]), [...$this->values(), 'version' => 1])->assertNotFound();
        $this->postJson(route('works.store', $a), $this->values(credits: [['tenant_party_id' => $partyB->id, 'role_code' => 'composer']]))->assertUnprocessable();
        $this->postJson(route('works.store', $a), [...$this->values(), 'tenant_id' => $b->id, 'created_by' => $outsider->id])->assertUnprocessable();
        $this->get(route('works.index', $a))->assertInertia(fn (Assert $p) => $p->where('works.total', 1)->where('works.data.0.id', $wa->id));
        $this->actingAs($outsider)->get(route('works.index', $a))->assertNotFound();
        $this->assertDatabaseCount('works', 2);
    }

    public function test_updates_keep_immutable_revisions_and_reject_stale_or_duplicate_credits(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($tenant, $owner);
        $credit = ['tenant_party_id' => $party->id, 'role_code' => 'lyricist'];
        $work = $this->work($owner, $tenant, credits: [$credit]);
        $this->actingAs($owner)->patch(route('works.update', [$tenant, $work]), [...$this->values('Título revisado', [$credit]), 'version' => 1])->assertRedirect();
        $this->patchJson(route('works.update', [$tenant, $work]), [...$this->values('Cambio obsoleto'), 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson(route('works.update', [$tenant, $work]), [...$this->values('Duplicado', [$credit, $credit]), 'version' => 2])->assertUnprocessable();
        $this->assertSame(2, $work->fresh()->version);
        $this->assertDatabaseCount('work_revisions', 2);
        $party->update(['display_name' => 'Nombre posterior']);
        $snapshot = json_decode(DB::table('work_revisions')->where('work_id', $work->id)->where('version', 1)->value('snapshot'), true);
        $this->assertSame('Compositora sintética', $snapshot['contributors'][0]['credited_name']);
        foreach (['update', 'delete', 'truncate'] as $operation) {
            try {
                DB::transaction(function () use ($operation, $work) {
                    $query = DB::table('work_revisions')->where('work_id', $work->id);
                    match ($operation) {
                        'update' => $query->update(['version' => 9]),
                        'delete' => $query->delete(),
                        'truncate' => DB::statement('TRUNCATE work_revisions'),
                    };
                });
                $this->fail('Revision mutation must fail.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->getCode());
            }
        }
    }

    public function test_audit_failure_rolls_back_work_credit_and_revision_changes(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        try {
            app(SaveWork::class)->execute($owner, $tenant, $work->id, [...$this->values('Must roll back'), 'version' => 1]);
            $this->fail('Audit failure must roll back.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic audit failure', $exception->getMessage());
        }
        $this->assertSame(1, $work->fresh()->version);
        $this->assertSame('Obra sintética sin grabación', $work->fresh()->title);
        $this->assertDatabaseCount('work_revisions', 1);
    }

    public function test_external_summary_and_explicit_credits_never_expose_lyrics_private_parties_or_documents(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $party = $this->party($tenant, $owner);
        $work = $this->work($owner, $tenant, credits: [['tenant_party_id' => $party->id, 'role_code' => 'composer']]);
        $recipient = User::factory()->create();
        $own = $this->workspaceFor($recipient, 'Otro espacio');
        $invitation = $this->invite($owner, $tenant, $work, $recipient);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invitation));
        $this->assertNull($grant->document_version_id);
        $this->assertSame($work->id, $grant->work_id);
        $this->actingAs($recipient)->withSession(['current_workspace_id' => $own->id])->get(route('shared-works.show', $grant))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.title', $work->title)->missing('work.lyrics')->missing('work.contributors')->missing('work.tenant_id')->missing('work.id')->missing('revisions'));
        $this->get(route('shared-documents.show', $grant))->assertNotFound();
        $this->get(route('shared-documents.download', $grant))->assertNotFound();
        $this->get(route('shared-works.index'))->assertInertia(fn (Assert $p) => $p->where('works.data.0.title', $work->title));
        $this->get(route('shared-documents.index'))->assertInertia(fn (Assert $p) => $p->where('documents.total', 0));
        $this->get(route('works.index', $tenant))->assertNotFound();
        $this->get(route('parties.show', [$tenant, $party]))->assertNotFound();
        $credits = $this->invite($owner, $tenant, $work, $recipient, 'credits');
        $explicit = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($credits));
        $this->actingAs($recipient)->get(route('shared-works.show', $explicit))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.contributors.0.credited_name', $party->display_name)->missing('work.contributors.0.tenant_party_id')->missing('work.lyrics'))
            ->assertDontSee('private@example.test')->assertDontSee('Nota privada no compartida');
        $this->assertSame(1, $tenant->memberships()->count());
        $this->actingAs($owner)->get(route('shared-works.show', $grant))->assertNotFound();
    }

    public function test_resource_scope_and_edit_capability_are_both_required_without_catalog_wide_visibility(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $allowed = $this->work($owner, $tenant, 'Asignada');
        $hidden = $this->work($owner, $tenant, 'Oculta');
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view']);
        $this->memberFor($this->workspaceFor(User::factory()->create()), $editor, ['tenant.view']);
        $membership = $tenant->memberships()->where('user_id', $editor->id)->sole();
        $role = DB::table('membership_roles')->where('membership_id', $membership->id)->value('role_id');
        $permission = DB::table('permissions')->where('code', 'catalog.work.update')->value('id');
        DB::table('role_permissions')->insert(['tenant_id' => $tenant->id, 'role_id' => $role, 'permission_id' => $permission, 'is_delegable' => false]);
        // Keep tenant.view in its own tenant-wide role, and editing scoped to assigned resources.
        $assigned = Role::create(['tenant_id' => $tenant->id, 'code' => 'assigned', 'name' => 'Edición asignada']);
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $role)->where('permission_id', $permission)->delete();
        DB::table('role_permissions')->insert(['tenant_id' => $tenant->id, 'role_id' => $assigned->id, 'permission_id' => $permission, 'is_delegable' => false]);
        DB::table('membership_roles')->insert(['tenant_id' => $tenant->id, 'membership_id' => $membership->id, 'role_id' => $assigned->id, 'access_scope' => 'assigned_resources']);
        $this->actingAs($editor)->get(route('works.index', $tenant))->assertForbidden();
        $invite = $this->invite($owner, $tenant, $allowed, $editor, 'editor');
        $grant = app(AcceptResourceInvitation::class)->execute($editor, $this->proof($invite));
        $this->actingAs($editor)->get(route('works.index', $tenant))->assertOk()->assertInertia(fn (Assert $p) => $p->where('works.total', 1)->where('works.data.0.id', $allowed->id));
        $this->get(route('works.index', $tenant).'?search=Oculta')->assertInertia(fn (Assert $p) => $p->where('works.total', 0));
        $this->get(route('works.show', [$tenant, $hidden]))->assertNotFound();
        $this->get(route('works.edit', [$tenant, $allowed]))->assertOk();
        $this->patch(route('works.update', [$tenant, $allowed]), [...$this->values('Edición autorizada'), 'version' => 1])->assertRedirect();
        $this->patchJson(route('works.update', [$tenant, $hidden]), [...$this->values(), 'version' => 1])->assertNotFound();
        $this->postJson(route('works.store', $tenant), $this->values())->assertForbidden();
        $this->get(route('works.sharing.index', [$tenant, $allowed]))->assertForbidden();
        $membership->update(['status' => 'revoked', 'revoked_at' => now(), 'access_version' => $membership->access_version + 1]);
        $this->get(route('shared-works.show', $grant))->assertNotFound();
        $this->get(route('works.show', [$tenant, $allowed]))->assertNotFound();
    }

    public function test_revoked_expired_or_withdrawn_source_authority_filters_details_search_and_counts(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $work, $recipient);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invite));
        $this->actingAs($recipient)->get(route('shared-works.index'))->assertInertia(fn (Assert $p) => $p->where('works.total', 1));
        $this->select($owner, $tenant);
        app(ShareWork::class)->manage($owner, $tenant, $work->id, $invite->id, false);
        $this->get(route('shared-works.show', $grant))->assertNotFound();
        $this->get(route('shared-works.index').'?search=Obra')->assertInertia(fn (Assert $p) => $p->where('works.total', 0));
        $other = $this->invite($owner, $tenant, $work, $recipient);
        $otherGrant = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($other));
        $view = DB::table('permissions')->where('code', 'catalog.work.view')->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $view)->update(['is_delegable' => false]);
        $this->get(route('shared-works.show', $otherGrant))->assertNotFound();
        $this->assertSame(0, app(WorkGrantAccess::class)->query($recipient)->count());
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $view)->update(['is_delegable' => true]);
        $this->travel(8)->days();
        $this->get(route('shared-works.show', $otherGrant))->assertNotFound();
        $this->assertSame(0, app(WorkGrantAccess::class)->query($recipient)->count());
    }

    public function test_recipient_token_type_and_single_use_are_revalidated_before_acceptance(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $work, $recipient);
        $this->actingAs($recipient)->withSession(['resource_invitation_proof' => $this->proof($invite)])
            ->get(route('resource-invitations.review'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('invitations/WorkReview')->where('invitation.title', $work->title)->missing('invitation.lyrics'));
        $this->post(route('resource-invitations.accept'), ['confirmation' => true])->assertRedirect();
        $this->assertDatabaseCount('resource_grants', 1);
        foreach ([$recipient, User::factory()->create()] as $user) {
            try {
                app(AcceptResourceInvitation::class)->execute($user, $this->proof($invite));
                $this->fail('Consumed invitation must fail.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('resource_grants', 1);
            }
        }
    }

    public function test_postgresql_checks_reject_missing_multiple_or_cross_tenant_targets_and_credits(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $work, $recipient);
        $foreignOwner = User::factory()->create();
        $foreign = $this->workspaceFor($foreignOwner);
        $otherWork = $this->work($foreignOwner, $foreign);
        foreach ([['work_id' => null], ['work_id' => $otherWork->id], ['document_version_id' => (string) Str::uuid()], ['projection' => 'file'], ['purpose' => 'document_version_access']] as $changes) {
            try {
                DB::transaction(fn () => DB::table('resource_invitations')->insert([...$invite->getAttributes(), ...$changes, 'id' => (string) Str::uuid()]));
                $this->fail('Typed target must be checked.');
            } catch (QueryException $exception) {
                $this->assertContains($exception->getCode(), ['23514', '23503']);
            }
        }
        $party = $this->party($foreign, $foreignOwner);
        try {
            DB::transaction(fn () => DB::table('work_contributors')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'work_id' => $work->id, 'tenant_party_id' => $party->id, 'contributor_role_id' => DB::table('contributor_roles')->value('id'), 'credited_name' => 'Cross tenant', 'position' => 1]));
            $this->fail('Cross-tenant credit must fail.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }
    }

    public function test_credit_editing_without_party_directory_access_only_accepts_existing_references(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $existing = $this->party($tenant, $owner, 'Crédito visible');
        $hidden = $this->party($tenant, $owner, 'Contraparte fuera del acceso');
        $credit = ['tenant_party_id' => $existing->id, 'role_code' => 'composer'];
        $work = $this->work($owner, $tenant, credits: [$credit]);
        $editor = User::factory()->create();
        $this->memberFor($tenant, $editor, ['tenant.view', 'catalog.work.view', 'catalog.work.update']);
        $this->actingAs($editor)->get(route('works.edit', [$tenant, $work]))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('choices.parties', 1)->where('choices.parties.0.id', $existing->id)->missing('choices.parties.0.email'));
        foreach ([$hidden->id, (string) Str::uuid()] as $id) {
            $this->patchJson(route('works.update', [$tenant, $work]), [...$this->values(credits: [['tenant_party_id' => $id, 'role_code' => 'composer']]), 'version' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('contributors.0.tenant_party_id');
        }
        $this->patch(route('works.update', [$tenant, $work]), [...$this->values('Metadata autorizada', [$credit]), 'version' => 1])->assertRedirect();
        $this->assertSame(2, $work->fresh()->version);
    }

    public function test_pending_work_invitation_rejects_wrong_recipient_tampered_proof_and_unverified_account(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $invitation = $this->invite($owner, $tenant, $work, $recipient);
        $wrong = User::factory()->create();
        foreach ([[$wrong, $this->proof($invitation)], [$recipient, [...$this->proof($invitation), 'hash' => str_repeat('0', 64)]], [$recipient, [...$this->proof($invitation), 'until' => now()->subMinute()->timestamp]]] as [$account, $proof]) {
            try {
                app(AcceptResourceInvitation::class)->execute($account, $proof);
                $this->fail('Invalid proof must fail.');
            } catch (ValidationException) {
                $this->assertSame('pending', $invitation->fresh()->status);
            }
        }
        $recipient->forceFill(['email_verified_at' => null])->save();
        try {
            app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invitation));
            $this->fail('Unverified recipient must fail.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('resource_grants', 0);
        }
    }

    public function test_membership_revocation_keeps_an_independent_read_grant_but_removes_member_edit_grants(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $membership = $this->memberFor($tenant, $recipient, ['tenant.view', 'catalog.work.update']);
        $summary = $this->invite($owner, $tenant, $work, $recipient);
        $read = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($summary));
        $editInvitation = $this->invite($owner, $tenant, $work, $recipient, 'editor');
        $edit = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($editInvitation));
        $membership->update(['status' => 'revoked', 'revoked_at' => now(), 'access_version' => $membership->access_version + 1]);
        $this->actingAs($recipient)->get(route('shared-works.show', $read))->assertOk()->assertInertia(fn (Assert $p) => $p->missing('work.lyrics'));
        $this->get(route('shared-works.show', $edit))->assertNotFound();
        $this->get(route('shared-works.index'))->assertInertia(fn (Assert $p) => $p->where('works.total', 1));
    }

    public function test_grant_target_must_match_the_exact_invitation_work(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $other = $this->work($owner, $tenant, 'Otra obra');
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $work, $recipient);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invite));
        $another = $this->invite($owner, $tenant, $work, $recipient);
        $attributes = [...$grant->getAttributes(), 'id' => (string) Str::uuid(), 'invitation_id' => $another->id, 'work_id' => $other->id];
        try {
            DB::transaction(fn () => DB::table('resource_grants')->insert($attributes));
            $this->fail('Grant must target the invitation work.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }
    }

    public function test_work_invitation_mail_is_encrypted_idempotent_and_checks_authority_and_context(): void
    {
        Queue::fake();
        Mail::fake();
        config(['mail.default' => 'array']);
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $work = $this->work($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $tenant, $work, $recipient);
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
