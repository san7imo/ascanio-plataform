<?php

namespace Tests\Feature\Parties;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRelease;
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

class ConnectionMigrationTest extends TestCase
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
        RefreshDatabaseState::$migrated = false;
        // Remove the pristine R1-A.1 layer before reconstructing historical schemas.
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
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

    public function test_pristine_p2_rolls_back_and_reapplies_without_changing_catalog_or_documents(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('party_relationships'));
        $this->assertFalse(Schema::hasTable('party_affiliations'));
        $this->assertTrue(Schema::hasTable('releases'));
        $this->assertTrue(Schema::hasTable('document_versions'));
        $this->assertTrue(Schema::hasColumn('resource_grants', 'release_id'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('party_relationship_evidence'));
        $this->assertTrue(Schema::hasTable('party_affiliation_evidence'));
    }

    public function test_upgrade_preserves_c3_grants_epochs_and_snapshots_and_only_expands_owner_bundle(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.release.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $release = app(SaveRelease::class)->execute($owner, $tenant, null, ['title' => 'C3 before P2']);
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        $invitation = app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Release, $release->id, $recipient->email, 'tracks', 7, $proof);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invitation->id, 'hash' => $invitation->token_hash, 'until' => time() + 3600]);
        $snapshot = DB::table('release_revisions')->get()->toJson();
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $before = DB::table('resource_grants')->get()->toJson();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($before, DB::table('resource_grants')->get()->toJson());
        $this->assertSame($snapshot, DB::table('release_revisions')->get()->toJson());
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $this->assertSame($grant->id, app(CatalogGrantAccess::class)->find($recipient, CatalogKind::Release, $grant->id)->id);
        $permissions = DB::table('permissions')->where('code', 'like', 'parties.relationship.%')->orWhere('code', 'like', 'parties.affiliation.%')->pluck('id');
        $this->assertCount(6, $permissions);
        $this->assertSame(6, DB::table('role_permissions')->whereIn('permission_id', $permissions)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $permissions)->count());
        try {
            $this->artisan('migrate:rollback', ['--step' => 1])->run();
            $this->fail('Provenance cannot be dropped');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('history must be preserved', $e->getMessage());
        }
    }
}
