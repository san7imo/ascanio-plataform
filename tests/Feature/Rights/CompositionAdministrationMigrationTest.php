<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AdministrationFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class CompositionAdministrationMigrationTest extends TestCase
{
    use AdministrationFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
        // Remove the pristine administration workflow before testing prior migration layers.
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

    public function test_pristine_rollback_preserves_ownership_schema_functions_and_territories(): void
    {
        $before = DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS source")->source;
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('composition_administrations'));
        $this->assertTrue(Schema::hasTable('composition_ownership_activations'));
        $this->assertTrue(Schema::hasTable('master_ownership_activations'));
        $this->assertDatabaseCount('ownership_territory_codes', 248);
        $this->assertSame($before, DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS source")->source);
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('composition_administration_requirements'));
    }

    public function test_upgrade_preserves_sources_grants_and_epochs_and_adds_only_three_owner_capabilities(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        [$owner, $tenant, $source, $reviewer, $doc, $values] = $this->ownershipScenario();
        $this->ownershipTransition($reviewer, $tenant, $source);
        $this->ownershipTransition($reviewer, $tenant, $source, true);
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.work.view', 'rights.composition.view']);
        // New owner roles follow the current capability catalog even on the historical schema;
        // remove the three future entries to model an actually executed pre-C.1 role.
        $codes = ['rights.composition_administration.view', 'rights.composition_administration.create', 'rights.composition_administration.update'];
        $caps = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $caps)->delete();
        DB::table('permissions')->whereIn('id', $caps)->delete();
        $tables = ['composition_ownerships', 'composition_ownership_revisions', 'composition_ownership_holders', 'composition_ownership_activations', 'master_ownerships', 'resource_grants', 'tenant_memberships'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $this->artisan('migrate')->assertSuccessful();
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson());
        }
        $caps = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
        $this->assertCount(3, $caps);
        $this->assertSame(3, DB::table('role_permissions')->whereIn('permission_id', $caps)->count());
        $this->assertSame(0, DB::table('membership_roles as mr')->join('role_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('mr.membership_id', $ordinary->id)->whereIn('rp.permission_id', $caps)->count());
        $this->assertDatabaseCount('composition_administrations', 0);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.composition_administration.upgraded')->count());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('history must be preserved');
        $this->artisan('migrate:rollback', ['--step' => 1])->run();
    }

    public function test_existing_draft_history_blocks_rollback_without_an_upgrade_audit(): void
    {
        [$owner, $tenant, $source, $reviewer, $doc, $mandant, $administrator, $values] = $this->administrationScenario();
        $this->insertHistoricalAdministrationDraft($owner, $tenant, $administrator, $values);
        $this->assertSame(0, DB::table('audit_events')->where('action', 'access.composition_administration.upgraded')->count());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('history must be preserved');
        $this->artisan('migrate:rollback', ['--step' => 1])->run();
    }
}
