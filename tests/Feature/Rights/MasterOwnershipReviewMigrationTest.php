<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class MasterOwnershipReviewMigrationTest extends TestCase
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

    public function test_pristine_workflow_rollback_preserves_draft_schema_and_reapplies(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('master_ownership_revisions'));
        $this->assertTrue(Schema::hasTable('master_ownership_requirements'));
        $this->assertTrue(Schema::hasTable('composition_ownership_activations'));
        $this->assertDatabaseCount('ownership_territory_codes', 248);
        $this->assertFalse(Schema::hasTable('master_ownership_reviews'));
        $this->assertFalse(Schema::hasColumn('master_ownerships', 'activation_id'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('master_ownership_activations'));
    }

    public function test_upgrade_preserves_executed_b1_snapshots_and_epochs_and_expands_only_owner(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.recording.view', 'rights.master.view']);
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $owner->id)->sole());
        $work = app(SaveRecording::class)->execute($owner, $tenant, null, ['title' => 'Executed B1 recording', 'contributors' => []]);
        // Simulate the genuinely executed historical B1 schema/payload, without new workflow fields.
        $record = DB::transaction(function () use ($owner, $tenant, $work) {
            $record = (object) ['id' => (string) Str::uuid()];
            DB::table('master_ownerships')->insert(['id' => $record->id, 'tenant_id' => $tenant->id, 'recording_id' => $work->id, 'recording_title' => $work->title, 'recording_version' => 1, 'profile' => 'master_general_v1', 'status' => 'draft', 'created_by' => $owner->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $snapshot = ['profile' => 'master_general_v1', 'base' => 'whole_master', 'base_percentage' => '100.000000', 'recording_id' => $work->id, 'recording_title' => $work->title, 'recording_version' => 1, 'requirements' => [], 'holders' => [], 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null, 'evidence_version_ids' => []];
            $json = OwnershipSnapshot::encode($snapshot);
            DB::table('master_ownership_revisions')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'ownership_id' => $record->id, 'version' => 1, 'snapshot' => $json, 'payload_sha256' => hash('sha256', $json), 'recorded_by' => $owner->id, 'recorded_at' => now()]);

            return $record;
        });
        $caps = DB::table('permissions')->whereIn('code', ['rights.master.confirm', 'rights.master.activate'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $caps)->delete();
        DB::table('permissions')->whereIn('id', $caps)->delete();
        $before = DB::table('master_ownership_revisions')->get()->toJson();
        $catalogBefore = DB::table('recording_revisions')->get()->toJson();
        $compositionFunction = DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS source")->source;
        $epoch = $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version;
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($before, DB::table('master_ownership_revisions')->get()->toJson());
        $this->assertSame($catalogBefore, DB::table('recording_revisions')->get()->toJson());
        $this->assertSame($compositionFunction, DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS source")->source);
        $this->assertSame($epoch, $tenant->memberships()->where('user_id', $owner->id)->sole()->access_version);
        $record = MasterOwnership::query()->findOrFail($record->id);
        $this->assertSame('draft', $record->fresh()->status);
        $this->assertNull($record->fresh()->confirmed_review_id);
        $caps = DB::table('permissions')->whereIn('code', ['rights.master.confirm', 'rights.master.activate'])->pluck('id');
        $this->assertCount(2, $caps);
        $this->assertSame(2, DB::table('role_permissions')->whereIn('permission_id', $caps)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $caps)->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.master_review.upgraded')->count());
        try {
            $this->artisan('migrate:rollback', ['--step' => 1])->run();
            $this->fail('History cannot be removed');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('history must be preserved', $e->getMessage());
        }
    }
}
