<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Data\OwnershipSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class MasterOwnershipMigrationTest extends TestCase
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

    public function test_pristine_master_rollback_leaves_composition_schema_functions_and_territories_intact(): void
    {
        $before = DB::selectOne("SELECT pg_get_functiondef('protect_ownership_identity'::regproc) AS source")->source;
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('master_ownerships'));
        $this->assertTrue(Schema::hasTable('composition_ownership_activations'));
        $this->assertDatabaseCount('ownership_territory_codes', 248);
        $this->assertSame($before, DB::selectOne("SELECT pg_get_functiondef('protect_ownership_identity'::regproc) AS source")->source);
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('master_ownership_requirements'));
        $this->assertSame($before, DB::selectOne("SELECT pg_get_functiondef('protect_ownership_identity'::regproc) AS source")->source);
    }

    public function test_upgrade_preserves_a2_rights_catalog_grants_epochs_and_expands_only_owner(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        Queue::fake();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.recording.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Previous composition', 'alternate_titles' => [], 'contributors' => []]);
        app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, ['work_id' => $work->id, 'holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null]);
        $recording = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Previous master', 'contributors' => []]);
        $recipient = User::factory()->create();
        $proof = $this->proofFor($owner);
        $invite = app(ShareCatalogResource::class)->invite($owner, $tenant, CatalogKind::Recording, $recording->id, $recipient->email, 'summary', 7, $proof);
        app(AcceptResourceInvitation::class)->execute($recipient, ['id' => $invite->id, 'hash' => $invite->token_hash, 'until' => time() + 3600]);
        $before = [];
        foreach (['composition_ownerships', 'composition_ownership_revisions', 'recording_revisions', 'resource_grants', 'tenant_memberships'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        // The running code knows B1; the executed historical schema has no B1 permission catalogue.
        $caps = DB::table('permissions')->whereIn('code', ['rights.master.view', 'rights.master.create', 'rights.master.update'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $caps)->delete();
        DB::table('permissions')->whereIn('id', $caps)->delete();
        $this->artisan('migrate')->assertSuccessful();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson());
        }
        $caps = DB::table('permissions')->whereIn('code', ['rights.master.view', 'rights.master.create', 'rights.master.update'])->pluck('id');
        $this->assertCount(3, $caps);
        $this->assertSame(3, DB::table('role_permissions')->whereIn('permission_id', $caps)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $caps)->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.master_ownership.upgraded')->count());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('history must be preserved');
        $this->artisan('migrate:rollback', ['--step' => 1])->run();
    }

    public function test_existing_master_history_blocks_rollback_even_without_upgrade_audit(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $recording = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Master without audio', 'contributors' => []]);
        // Reconstruct executed B1 directly: the current model also knows B2 workflow columns.
        // Instantiating it against B1 would cache an obsolete column list for later tests.
        DB::transaction(function () use ($owner, $tenant, $recording) {
            $id = (string) Str::uuid();
            DB::table('master_ownerships')->insert(['id' => $id, 'tenant_id' => $tenant->id, 'recording_id' => $recording->id, 'recording_title' => $recording->title, 'recording_version' => 1, 'created_by' => $owner->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $snapshot = ['profile' => 'master_general_v1', 'base' => 'whole_master', 'base_percentage' => '100.000000', 'recording_id' => $recording->id, 'recording_title' => $recording->title, 'recording_version' => 1, 'holders' => [], 'country_codes' => [], 'territory_mode' => 'unspecified', 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => [], 'requirements' => []];
            $json = OwnershipSnapshot::encode($snapshot);
            DB::table('master_ownership_revisions')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'ownership_id' => $id, 'version' => 1, 'snapshot' => $json, 'payload_sha256' => hash('sha256', $json), 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        });
        $this->assertSame(0, DB::table('audit_events')->where('action', 'access.master_ownership.upgraded')->count());
        $this->expectException(\RuntimeException::class);
        $this->artisan('migrate:rollback', ['--step' => 1])->run();
    }
}
