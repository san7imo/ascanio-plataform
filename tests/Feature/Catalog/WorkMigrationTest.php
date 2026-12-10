<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class WorkMigrationTest extends TestCase
{
    use WorkspaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
        // Remove the pristine administration workflow before testing prior migration layers.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove the pristine administration layer before exercising historical migrations.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove pristine master review before exercising executed historical schemas.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove the pristine R1-B.1 layer before exercising historical schemas.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove the pristine R1-A.2 workflow before reconstructing historical schemas.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove the pristine R1-A.1 layer before reconstructing historical schemas.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove P2 before its referenced historical catalog/document schema.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Remove the C3 dependency before reconstructing this historical schema.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        // Reconstruct the pre-C2 baseline for this historical upgrade.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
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

    public function test_pristine_catalog_rolls_back_and_reapplies_without_dropping_document_access(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('works'));
        $this->assertTrue(Schema::hasTable('resource_grants'));
        $this->assertFalse(Schema::hasColumn('resource_grants', 'work_id'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('works'));
        $this->assertTrue(Schema::hasColumn('resource_grants', 'work_id'));
    }

    public function test_upgrade_only_adds_catalog_permissions_to_protected_owner_preserving_existing_epochs_and_audit(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $member = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'documents.view']);
        // Current CreateWorkspace knows C1: reconstruct the preceding G1 bundle.
        $permissions = Permission::query()->where('code', 'like', 'catalog.work.%')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
        $audit = DB::table('audit_events')->orderBy('id')->get()->toJson();
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($audit, DB::table('audit_events')->where('actor_type', 'user')->orderBy('id')->get()->toJson());
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $this->assertSame(0, (int) $member->fresh()->access_version);
        $permissions = Permission::query()->where('code', 'like', 'catalog.work.%')->pluck('id');
        $this->assertCount(4, $permissions);
        $this->assertSame(4, DB::table('role_permissions')->whereIn('permission_id', $permissions)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $member->id)->whereIn('rp.permission_id', $permissions)->count());
        $this->assertSame('migration', DB::table('audit_events')->where('action', 'access.works.upgraded')->sole()->actor_type);
        try {
            $this->artisan('migrate:rollback', ['--step' => 1])->run();
            $this->fail('Recorded upgrade provenance must survive.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('history must be preserved', $exception->getMessage());
        }
        $this->assertTrue(Schema::hasTable('works'));
    }
}
