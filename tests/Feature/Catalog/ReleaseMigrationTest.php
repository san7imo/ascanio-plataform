<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Queries\CatalogGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class ReleaseMigrationTest extends TestCase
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

    public function test_pristine_release_migration_rolls_back_without_dropping_c2_or_role_context(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 5])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('releases'));
        $this->assertFalse(Schema::hasColumn('resource_grants', 'release_id'));
        $this->assertTrue(Schema::hasTable('recordings'));
        $this->assertTrue(Schema::hasColumn('contributor_roles', 'context'));
        $this->assertSame(8, DB::table('contributor_roles')->count());
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('releases'));
        $this->assertTrue(Schema::hasColumn('resource_grants', 'release_id'));
    }

    public function test_upgrade_preserves_c2_grants_snapshots_epochs_and_only_expands_the_protected_owner(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.recording.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $r = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Before C3', 'contributors' => []]);
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        $i = app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Recording, $r->id, $recipient->email, 'credits', 7, $proof);
        $g = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $i->id, 'hash' => $i->token_hash, 'until' => time() + 3600]);
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        $snapshots = DB::table('recording_revisions')->get()->toJson();
        $this->artisan('migrate:rollback', ['--step' => 5])->assertSuccessful();
        $before = (array) DB::table('resource_grants')->sole();
        $this->artisan('migrate')->assertSuccessful();
        $after = (array) DB::table('resource_grants')->sole();
        unset($after['release_id']);
        $this->assertSame($before, $after);
        $this->assertSame($snapshots, DB::table('recording_revisions')->get()->toJson());
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $this->assertSame($g->id, app(CatalogGrantAccess::class)->find($recipient, CatalogKind::Recording, $g->id)->id);
        $permissions = DB::table('permissions')->where('code', 'like', 'catalog.release.%')->pluck('id');
        $this->assertCount(4, $permissions);
        $this->assertSame(4, DB::table('role_permissions')->whereIn('permission_id', $permissions)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $permissions)->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.releases.upgraded')->count());
        try {
            $this->artisan('migrate:rollback', ['--step' => 5])->run();
            $this->fail('Cannot discard provenance');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('history must be preserved', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('releases'));
    }
}
