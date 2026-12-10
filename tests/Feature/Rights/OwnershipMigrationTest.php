<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Parties\Data\ConnectionKind;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class OwnershipMigrationTest extends TestCase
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

    public function test_pristine_rights_rollback_preserves_existing_modules_and_reapplies_pinned_catalogue(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('composition_ownerships'));
        foreach (['party_relationships', 'party_affiliations', 'works', 'document_versions', 'resource_grants'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->artisan('migrate')->assertSuccessful();
        $this->assertDatabaseCount('ownership_territory_codes', 248);
        $this->assertSame('Colombia', DB::table('ownership_territory_codes')->where('code', 'CO')->value('name'));
    }

    public function test_upgrade_preserves_p2_revisions_work_grants_epochs_and_only_expands_protected_owner(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.work.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $one = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Previous person', 'identifiers' => [], 'business_type_codes' => []]);
        $two = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Previous organization', 'identifiers' => [], 'business_type_codes' => []]);
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Previous work', 'alternate_titles' => [], 'contributors' => []]);
        app(SavePartyConnection::class)->execute($owner, $tenant, ConnectionKind::Relationship, null, ['representative_id' => $two->id, 'represented_id' => $one->id, 'relationship_type' => 'management', 'scope_kind' => 'work', 'work_id' => $work->id]);
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        $invitation = app(ShareWork::class)->invite($owner, $tenant, $work->id, $recipient->email, 'credits', 7, $proof);
        $grant = app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invitation->id, 'hash' => $invitation->token_hash, 'until' => time() + 3600]);
        $snapshot = DB::table('party_relationship_revisions')->get()->toJson();
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        $before = DB::table('resource_grants')->get()->toJson();
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($before, DB::table('resource_grants')->get()->toJson());
        $this->assertSame($snapshot, DB::table('party_relationship_revisions')->get()->toJson());
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $this->assertSame($grant->id, app(WorkGrantAccess::class)->find($recipient, $grant->id)->id);
        $permissions = DB::table('permissions')->whereIn('code', ['rights.composition.view', 'rights.composition.create', 'rights.composition.update'])->pluck('id');
        $this->assertCount(3, $permissions);
        $this->assertSame(3, DB::table('role_permissions')->whereIn('permission_id', $permissions)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $permissions)->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.composition_ownership.upgraded')->count());
        try {
            $this->artisan('migrate:rollback', ['--step' => 1])->run();
            $this->fail('Cannot discard upgrade provenance');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('history must be preserved', $e->getMessage());
        }
    }
}
