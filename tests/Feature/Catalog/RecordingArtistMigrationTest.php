<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class RecordingArtistMigrationTest extends TestCase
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

    public function test_pristine_c2_rolls_back_and_reapplies_without_dropping_c1_g1_or_their_role_catalog(): void
    {
        // Remove C3 first, then exercise the historical C2 rollback/upgrade.
        $this->artisan('migrate:rollback', ['--step' => 5])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('recordings'));
        $this->assertFalse(Schema::hasTable('artist_profiles'));
        $this->assertTrue(Schema::hasTable('works'));
        $this->assertTrue(Schema::hasColumn('resource_grants', 'work_id'));
        $this->assertFalse(Schema::hasColumn('resource_grants', 'recording_id'));
        $this->assertFalse(Schema::hasColumn('contributor_roles', 'context'));
        $this->assertSame(4, DB::table('contributor_roles')->count());
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('recordings'));
        $this->assertTrue(Schema::hasTable('artist_profiles'));
    }

    public function test_upgrade_preserves_work_sharing_history_epochs_and_only_expands_the_owner_bundle(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.work.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Original C1 composition', 'alternate_titles' => [], 'contributors' => []]);
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        $invite = app(ShareWork::class)->invite($owner, $tenant, $work->id, $recipient->email, 'summary', 7, $proof);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => time() + 3600]);
        $history = DB::table('work_revisions')->orderBy('id')->get()->toJson();
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        // Remove C3 first, then exercise the historical C2 rollback/upgrade.
        $this->artisan('migrate:rollback', ['--step' => 5])->assertSuccessful();
        $before = DB::table('resource_grants')->where('id', $grant->id)->sole();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($history, DB::table('work_revisions')->orderBy('id')->get()->toJson());
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $this->assertSame($grant->id, app(WorkGrantAccess::class)->find($recipient, $grant->id)->id);
        $after = (array) DB::table('resource_grants')->where('id', $grant->id)->sole();
        unset($after['recording_id'],$after['artist_profile_id'],$after['release_id']);
        $this->assertEquals((array) $before, $after);
        $permissions = DB::table('permissions')->where('code', 'like', 'catalog.recording.%')->orWhere('code', 'like', 'catalog.artist_profile.%')->pluck('id');
        $this->assertCount(8, $permissions);
        $this->assertSame(8, DB::table('role_permissions')->whereIn('permission_id', $permissions)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $permissions)->count());
        try {
            $this->artisan('migrate:rollback', ['--step' => 5])->run();
            $this->fail('Upgrade provenance must survive.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('history must be preserved', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('recordings'));
    }
}
