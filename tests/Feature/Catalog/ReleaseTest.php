<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\Release;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Jobs\SendResourceInvitation;
use App\Modules\IdentityAccess\Mail\ResourceInvitationMail;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class ReleaseTest extends TestCase
{
    use RefreshDatabase, WorkspaceFixtures;

    private function select(User $actor, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
    }

    private function recording(User $actor, Tenant $tenant, string $title = 'Grabación sintética')
    {
        $this->select($actor, $tenant);

        return app(SaveRecording::class)->execute($actor, $tenant, null, ['title' => $title, 'version_name' => 'Versión original', 'contributors' => []]);
    }

    private function release(User $actor, Tenant $tenant, array $values = []): Release
    {
        $this->select($actor, $tenant);

        return app(SaveRelease::class)->execute($actor, $tenant, null, ['title' => 'Lanzamiento sintético', ...$values]);
    }

    private function invitation(User $owner, Tenant $tenant, Release $release, User $recipient, string $projection = 'summary'): ResourceInvitation
    {
        $this->select($owner, $tenant);

        $proof = $this->proofFor($owner);

        return app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Release, $release->id, $recipient->email, $projection, 7, $proof);
    }

    private function proof(ResourceInvitation $invite): array
    {
        return ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => now()->addHour()->timestamp];
    }

    private function grant(User $recipient, ResourceInvitation $invite)
    {
        return app(AcceptResourceInvitation::class)->execute($recipient, $this->proof($invite));
    }

    public function test_reusable_occurrences_are_ordered_per_disc_and_drafts_need_no_upc_audio_or_tracks(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $recording = $this->recording($owner, $tenant);
        $this->actingAs($owner)->post(route('releases.store', $tenant), ['title' => 'Un lanzamiento', 'tracks' => [
            ['recording_id' => $recording->id, 'disc_number' => 2, 'position' => 1],
            ['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 2],
            ['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1],
        ]])->assertRedirect();
        $release = Release::query()->sole();
        $this->assertNull($release->upc);
        $this->assertNull($release->release_date);
        $this->assertSame('draft', $release->status);
        $this->get(route('releases.show', [$tenant, $release]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('record.tracks.0.disc_number', 1)->where('record.tracks.0.position', 1)->where('record.tracks.2.disc_number', 2)->where('record.tracks.0.recording_title', 'Grabación sintética')->where('record.can_update', true)->has('revisions.data', 1));
        $this->release($owner, $tenant, ['tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1]]]);
        $this->release($owner, $tenant);
        $this->assertSame(4, DB::table('release_recordings')->where('recording_id', $recording->id)->count());
        $this->assertSame(3, DB::table('release_revisions')->count());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('document_versions', 0);
    }

    public function test_scoped_lists_counts_choices_and_routes_reject_other_tenants_and_client_types(): void
    {
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner, 'A');
        $other = User::factory()->create();
        $b = $this->workspaceFor($other, 'B');
        $ra = $this->recording($owner, $a, 'Grabación A');
        $rb = $this->recording($other, $b, 'Secreto B');
        $one = $this->release($owner, $a, ['title' => 'Visible A']);
        $two = $this->release($other, $b, ['title' => 'Secreto B']);
        $this->actingAs($owner)->get(route('releases.index', $a))->assertInertia(fn (Assert $p) => $p->where('records.total', 1)->where('records.data.0.id', $one->id));
        $this->get(route('releases.index', [$a, 'search' => 'Secreto B']))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $this->get(route('releases.create', $a))->assertInertia(fn (Assert $p) => $p->component('catalog/ReleaseEdit')->has('choices.recordings', 1)->where('choices.recordings.0.id', $ra->id));
        foreach (['show', 'edit', 'sharing.index'] as $action) {
            $this->get(route('releases.'.$action, [$a, $two]))->assertNotFound();
        }
        $this->patchJson(route('releases.update', [$a, $two]), ['title' => 'Ataque', 'version' => 1])->assertNotFound();
        $this->postJson(route('releases.store', $a), ['title' => 'Ataque', 'tracks' => [['recording_id' => $rb->id, 'disc_number' => 1, 'position' => 1]]])->assertUnprocessable();
        foreach (['tenant_id' => $b->id, 'catalog_kind' => 'recording', 'status' => 'published', 'user_id' => $other->id] as $key => $value) {
            $this->postJson(route('releases.store', $a), ['title' => 'Ataque', $key => $value])->assertUnprocessable();
        }
        $this->get(route('releases.show', [$a, $one, 'catalog_kind' => 'recording']))->assertInertia(fn (Assert $p) => $p->where('catalogKind', 'release'));
        $this->get(route('releases.index', $b))->assertNotFound();
        $this->assertSame('Secreto B', $two->fresh()->title);
    }

    public function test_summary_and_tracklist_grants_never_open_recording_or_other_related_resources(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $recording = $this->recording($owner, $tenant);
        $release = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1]]]);
        $recipient = User::factory()->create();
        $summary = $this->grant($recipient, $this->invitation($owner, $tenant, $release, $recipient));
        $this->actingAs($recipient)->get(route('shared-releases.show', $summary))->assertOk()->assertInertia(fn (Assert $p) => $p->where('record.title', $release->title)->missing('record.tracks')->missing('record.id')->missing('revisions')->missing('workspace'));
        $full = $this->grant($recipient, $this->invitation($owner, $tenant, $release, $recipient, 'tracks'));
        $this->get(route('shared-releases.show', $full))->assertInertia(fn (Assert $p) => $p->has('record.tracks', 1)->where('record.tracks.0.recording_title', $recording->title)->missing('record.tracks.0.recording_id')->missing('record.tracks.0.id')->missing('record.contributors')->missing('record.works'));
        $this->get(route('shared-releases.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 2)->where('records.data.0.display_name', $release->title));
        foreach (['recordings', 'artists', 'works', 'documents'] as $type) {
            $this->get('/shared-'.$type)->assertInertia(fn (Assert $p) => $p->where($type === 'documents' ? 'documents.total' : ($type === 'works' ? 'works.total' : 'records.total'), 0));
        }
        $this->get(route('recordings.show', [$tenant, $recording]))->assertNotFound();
        $this->get(route('releases.show', [$tenant, $release]))->assertNotFound();
        $this->get(route('shared-recordings.show', $full))->assertNotFound();
        $this->assertSame(1, $tenant->memberships()->count());
    }

    public function test_assigned_editor_preserves_hidden_references_and_cannot_rewrite_tracks_or_browse_catalog(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $recording = $this->recording($owner, $tenant);
        $release = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 1]]]);
        $other = $this->release($owner, $tenant, ['title' => 'Otro lanzamiento']);
        $editor = User::factory()->create();
        $member = $this->memberFor($tenant, $editor, ['tenant.view']);
        $assigned = $this->memberRole($tenant, $member->id, ['catalog.release.view', 'catalog.release.update']);
        $this->actingAs($editor)->get(route('releases.index', $tenant))->assertForbidden();
        $grant = $this->grant($editor, $this->invitation($owner, $tenant, $release, $editor, 'editor'));
        $this->get(route('releases.index', $tenant))->assertInertia(fn (Assert $p) => $p->where('records.total', 1));
        $this->get(route('releases.edit', [$tenant, $release]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true)->where('choices.can_link_recordings', false)->has('choices.recordings', 0)->missing('record.tracks.0.recording_id')->missing('record.tracks.0.id'));
        $before = DB::table('release_recordings')->get()->toJson();
        $this->patchJson(route('releases.update', [$tenant, $release]), ['title' => 'Metadata editada', 'version' => 1, 'tracks' => []])->assertRedirect();
        $this->assertSame($before, DB::table('release_recordings')->get()->toJson());
        $this->patchJson(route('releases.update', [$tenant, $release]), ['title' => 'Ataque', 'version' => 2, 'tracks' => [['recording_id' => $recording->id, 'disc_number' => 1, 'position' => 9]]])->assertUnprocessable();
        $this->get(route('releases.show', [$tenant, $other]))->assertNotFound();
        $this->get(route('recordings.show', [$tenant, $recording]))->assertNotFound();
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $assigned)->where('permission_id', DB::table('permissions')->where('code', 'catalog.release.update')->value('id'))->delete();
        $this->get(route('releases.edit', [$tenant, $release]))->assertForbidden();
        $member->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->get(route('shared-releases.show', $grant))->assertNotFound();
    }

    private function memberRole(Tenant $tenant, string $member, array $codes): string
    {
        $role = Role::create(['tenant_id' => $tenant->id, 'code' => (string) Str::uuid(), 'name' => 'Editor asignado']);
        foreach ($codes as $code) {
            DB::table('role_permissions')->insert(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id'), 'is_delegable' => false]);
        }
        DB::table('membership_roles')->insert(['tenant_id' => $tenant->id, 'membership_id' => $member, 'role_id' => $role->id, 'access_scope' => 'assigned_resources']);

        return $role->id;
    }

    public function test_occurrence_names_survive_source_edits_and_reordering_but_new_recording_captures_new_name(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $r1 = $this->recording($owner, $tenant, 'Original');
        $r2 = $this->recording($owner, $tenant, 'Segunda');
        $release = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $r1->id, 'disc_number' => 1, 'position' => 1], ['recording_id' => $r2->id, 'disc_number' => 1, 'position' => 2]]]);
        $tracks = DB::table('release_recordings')->orderBy('position')->get()->all();
        $firstHistory = DB::table('release_revisions')->value('snapshot');
        $this->select($owner, $tenant);
        app(SaveRecording::class)->execute($owner, $tenant, $r1->id, ['title' => 'Nombre posterior', 'version_name' => 'Nueva versión', 'version' => 1, 'contributors' => []]);
        $this->actingAs($owner)->patch(route('releases.update', [$tenant, $release]), ['title' => $release->title, 'version' => 1, 'tracks' => [
            ['id' => $tracks[0]->id, 'recording_id' => $r1->id, 'disc_number' => 2, 'position' => 1],
            ['id' => $tracks[1]->id, 'recording_id' => $r2->id, 'disc_number' => 1, 'position' => 1],
        ]])->assertRedirect();
        $this->assertSame('Original', DB::table('release_recordings')->where('id', $tracks[0]->id)->value('recording_title'));
        $this->assertSame('Versión original', DB::table('release_recordings')->where('id', $tracks[0]->id)->value('version_name'));
        $this->assertSame($firstHistory, DB::table('release_revisions')->where('version', 1)->value('snapshot'));
        $this->get(route('releases.show', [$tenant, $release]))->assertInertia(fn (Assert $p) => $p->where('record.tracks.0.recording_title', 'Segunda')->missing('revisions.data.0.snapshot.tracks.0.recording_id')->missing('revisions.data.0.snapshot.tracks.0.id'));
        $this->patch(route('releases.update', [$tenant, $release]), ['title' => $release->title, 'version' => 2, 'tracks' => [['id' => $tracks[1]->id, 'recording_id' => $r1->id, 'disc_number' => 1, 'position' => 1]]])->assertRedirect();
        $this->assertSame('Nombre posterior', DB::table('release_recordings')->sole()->recording_title);
        $this->assertSame(3, DB::table('release_revisions')->count());
    }

    public function test_invalid_positions_dates_duplicate_ids_and_cross_release_occurrences_are_rejected(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $r = $this->recording($owner, $tenant);
        $one = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 1]]]);
        $two = $this->release($owner, $tenant);
        $id = DB::table('release_recordings')->value('id');
        $this->actingAs($owner);
        foreach ([['release_date' => '2026-02-30'], ['tracks' => [['recording_id' => $r->id, 'disc_number' => 0, 'position' => 1]]], ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 0]]], ['tracks' => [['id' => $id, 'recording_id' => $r->id, 'disc_number' => 1, 'position' => 1]]], ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 1], ['recording_id' => $r->id, 'disc_number' => '01', 'position' => '1']]]] as $changes) {
            $this->patchJson(route('releases.update', [$tenant, $two]), ['title' => 'Inválido', 'version' => 1, ...$changes])->assertUnprocessable();
        }
        $this->assertSame(1, $two->fresh()->version);
        $this->assertDatabaseCount('release_recordings', 1);
    }

    public function test_stale_edit_and_audit_failure_do_not_overwrite_metadata_or_track_history(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $r = $this->recording($owner, $tenant);
        $release = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 1]]]);
        $this->actingAs($owner)->patchJson(route('releases.update', [$tenant, $release]), ['title' => 'Otro', 'version' => 5, 'tracks' => []])->assertUnprocessable();
        $this->select($owner, $tenant);
        $this->mock(RecordAudit::class)->shouldReceive('execute')->once()->andThrow(new \RuntimeException('synthetic failure'));
        try {
            app(SaveRelease::class)->execute($owner, $tenant, $release->id, ['title' => 'Rollback', 'version' => 1, 'tracks' => []]);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('synthetic failure', $e->getMessage());
        }
        $this->assertSame($release->title, $release->fresh()->title);
        $this->assertSame(1, $release->fresh()->version);
        $this->assertDatabaseCount('release_recordings', 1);
        $this->assertDatabaseCount('release_revisions', 1);
    }

    public function test_postgresql_protects_order_same_tenant_typed_targets_and_immutable_history(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $a = $this->workspaceFor($owner);
        $other = User::factory()->create();
        $b = $this->workspaceFor($other);
        $r = $this->recording($owner, $a);
        $rb = $this->recording($other, $b);
        $one = $this->release($owner, $a, ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 1]]]);
        $two = $this->release($owner, $a);
        $foreign = $this->release($other, $b);
        $track = (array) DB::table('release_recordings')->sole();
        foreach ([['recording_id' => $rb->id], ['release_id' => $foreign->id], [], ['position' => 0]] as $change) {
            try {
                DB::transaction(fn () => DB::table('release_recordings')->insert([...$track, ...$change, 'id' => (string) Str::uuid()]));
                $this->fail('Bad track accepted');
            } catch (QueryException $e) {
                $this->assertContains($e->getCode(), ['23503', '23505', '23514']);
            }
        }
        foreach (["UPDATE release_revisions SET snapshot='{}'", 'DELETE FROM release_revisions', 'TRUNCATE release_revisions'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('History mutated');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
        $recipient = User::factory()->create();
        $i = $this->invitation($owner, $a, $one, $recipient, 'tracks');
        $j = $this->invitation($owner, $a, $two, $recipient);
        $g = $this->grant($recipient, $i);
        foreach ([['recording_id' => $r->id], ['release_id' => $foreign->id], ['projection' => 'credits'], ['release_id' => null], ['purpose' => 'recording_access']] as $change) {
            try {
                DB::transaction(fn () => DB::table('resource_invitations')->insert([...$j->getAttributes(), ...$change, 'id' => (string) Str::uuid()]));
                $this->fail('Bad target accepted');
            } catch (QueryException $e) {
                $this->assertContains($e->getCode(), ['23503', '23514']);
            }
        }
        try {
            DB::transaction(fn () => DB::table('resource_grants')->insert([...$g->getAttributes(), 'id' => (string) Str::uuid(), 'invitation_id' => $j->id]));
            $this->fail('Mismatched invitation accepted');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }
        $this->assertDatabaseCount('release_revisions', 3);
    }

    public function test_invitation_review_recipient_replay_expiry_and_revocation_are_bounded(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $r = $this->recording($owner, $tenant);
        $release = $this->release($owner, $tenant, ['tracks' => [['recording_id' => $r->id, 'disc_number' => 1, 'position' => 1]]]);
        $recipient = User::factory()->create();
        $wrong = User::factory()->create();
        $invite = $this->invitation($owner, $tenant, $release, $recipient, 'tracks');
        $this->actingAs($wrong)->withSession(['resource_invitation_proof' => $this->proof($invite)])->getJson(route('resource-invitations.review'))->assertUnprocessable();
        $this->actingAs($recipient)->withSession(['resource_invitation_proof' => $this->proof($invite)])->get(route('resource-invitations.review'))->assertInertia(fn (Assert $p) => $p->where('catalogKind', 'release')->where('invitation.projection', 'tracks')->where('invitation.title', $release->title)->missing('record')->missing('tracks')->missing('workspace'));
        $this->post(route('resource-invitations.accept'), ['confirmation' => true])->assertRedirect();
        $this->withSession(['resource_invitation_proof' => $this->proof($invite)])->postJson(route('resource-invitations.accept'), ['confirmation' => true])->assertUnprocessable();
        $this->get(route('shared-releases.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 1));
        $this->select($owner, $tenant);
        app(ShareCatalogResource::class)->manage($owner, $tenant, CatalogKind::Release, $release->id, $invite->id, false);
        $this->get(route('shared-releases.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
        $expired = $this->invitation($owner, $tenant, $release, $recipient);
        $this->travel(8)->days();
        $this->actingAs($recipient)->withSession(['resource_invitation_proof' => $this->proof($expired)])->getJson(route('resource-invitations.review'))->assertUnprocessable();
    }

    public function test_source_authority_is_current_and_membership_independent_read_survives_recipient_membership_revocation(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $release = $this->release($owner, $tenant);
        $recipient = User::factory()->create();
        $member = $this->memberFor($tenant, $recipient);
        $grant = $this->grant($recipient, $this->invitation($owner, $tenant, $release, $recipient, 'tracks'));
        $member->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->actingAs($recipient)->get(route('shared-releases.show', $grant))->assertOk();
        $permission = DB::table('permissions')->where('code', 'catalog.release.view')->value('id');
        DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('permission_id', $permission)->update(['is_delegable' => false]);
        $this->get(route('shared-releases.show', $grant))->assertNotFound();
        $this->get(route('shared-releases.index'))->assertInertia(fn (Assert $p) => $p->where('records.total', 0));
    }

    public function test_mail_is_encrypted_revalidated_after_commit_and_clears_context(): void
    {
        Queue::fake();
        Mail::fake();
        config(['mail.default' => 'array']);
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $release = $this->release($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invitation($owner, $tenant, $release, $recipient, 'tracks');
        $old = Queue::pushed(SendResourceInvitation::class)->first();
        $this->assertInstanceOf(ShouldBeEncrypted::class, $old);
        $this->select($owner, $tenant);
        app(ShareCatalogResource::class)->manage($owner, $tenant, CatalogKind::Release, $release->id, $invite->id, true);
        app()->call([$old, 'handle']);
        Mail::assertNothingSent();
        $job = Queue::pushed(SendResourceInvitation::class)->last();
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        Mail::assertSent(ResourceInvitationMail::class, fn ($mail) => $mail->build()->subject === 'Un recurso de catálogo compartido contigo en Ascanio');
        $this->assertSame('simulated', $invite->fresh()->delivery_status);
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->tenant();
    }

    public function test_one_account_switches_workspaces_without_reusing_permissions_and_upc_is_not_globally_unique(): void
    {
        $actor = User::factory()->create();
        $a = $this->workspaceFor($actor, 'A');
        $other = User::factory()->create();
        $b = $this->workspaceFor($other, 'B');
        $this->memberFor($b, $actor, ['tenant.view', 'catalog.release.view']);
        $ra = $this->release($actor, $a, ['upc' => 'SYNTHETIC']);
        $rb = $this->release($other, $b, ['upc' => 'SYNTHETIC']);
        $this->actingAs($actor)->get(route('releases.show', [$a, $ra]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
        $this->get(route('releases.show', [$b, $rb]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', false));
        $this->patchJson(route('releases.update', [$b, $rb]), ['title' => 'Ataque', 'version' => 1])->assertForbidden();
        $this->get(route('releases.show', [$a, $ra]))->assertInertia(fn (Assert $p) => $p->where('record.can_update', true));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth')->missing('record')->missing('records')->missing('workspace'));
    }

    public function test_sharing_requires_fresh_mfa_and_rejects_client_targets_before_creating_invitation(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $release = $this->release($owner, $tenant);
        $recipient = User::factory()->create();
        $this->actingAs($owner)->postJson(route('releases.sharing.store', [$tenant, $release]), ['email' => $recipient->email, 'projection' => 'tracks', 'days' => 7, 'password' => 'password', 'code' => '000000'])->assertUnprocessable();
        $proof = $this->sensitiveData($owner);
        $this->postJson(route('releases.sharing.store', [$tenant, $release]), ['email' => $recipient->email, 'projection' => 'tracks', 'days' => 7, ...$proof, 'release_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('resource_invitations', 0);
        $this->postJson(route('releases.sharing.store', [$tenant, $release]), ['email' => $recipient->email, 'projection' => 'tracks', 'days' => 7, ...$proof])->assertRedirect();
        $this->postJson(route('releases.sharing.store', [$tenant, $release]), ['email' => $recipient->email, 'projection' => 'tracks', 'days' => 7, ...$proof])->assertUnprocessable();
        $this->assertDatabaseCount('resource_invitations', 1);
        $this->assertStringNotContainsString($recipient->email, DB::table('audit_events')->where('action', 'resource_invitation.created')->value('changes'));
    }

    public function test_queued_release_mail_and_pending_invitation_fail_after_source_authority_is_withdrawn(): void
    {
        Queue::fake();
        Mail::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $release = $this->release($owner, $tenant);
        $recipient = User::factory()->create();
        $invite = $this->invitation($owner, $tenant, $release, $recipient, 'tracks');
        $job = Queue::pushed(SendResourceInvitation::class)->sole();
        $tenant->memberships()->where('user_id', $owner->id)->increment('access_version');
        app()->call([$job, 'handle']);
        Mail::assertNothingSent();
        $this->assertSame('blocked', $invite->fresh()->delivery_status);
        $this->actingAs($recipient)->withSession(['resource_invitation_proof' => $this->proof($invite)])->getJson(route('resource-invitations.review'))->assertUnprocessable();
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->tenant();
    }
}
