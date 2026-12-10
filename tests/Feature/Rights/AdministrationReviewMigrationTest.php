<?php

namespace Tests\Feature\Rights;

use App\Models\User;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AdministrationFixtures;
use Tests\Support\OwnershipReviewFixtures;
use Tests\Support\WorkspaceFixtures;
use Tests\TestCase;

class AdministrationReviewMigrationTest extends TestCase
{
    use AdministrationFixtures, OwnershipReviewFixtures, WorkspaceFixtures;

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

    public function test_pristine_rollback_restores_draft_guard_without_changing_ownership_or_reference_catalogue(): void
    {
        $before = DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS body")->body;
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('composition_administration_reviews'));
        $this->assertTrue(Schema::hasTable('composition_administration_revisions'));
        $this->assertFalse(Schema::hasColumn('composition_administrations', 'activation_id'));
        $this->assertSame($before, DB::selectOne("SELECT pg_get_functiondef('protect_ownership_workflow'::regproc) AS body")->body);
        $this->assertDatabaseCount('ownership_territory_codes', 248);
        $guard = DB::selectOne("SELECT pg_get_functiondef('protect_administration_source'::regproc) AS body")->body;
        $this->assertStringContainsString('OR NEW.version<>OLD.version+1 THEN', $guard);
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('composition_administration_activations'));
    }

    public function test_upgrade_preserves_executed_c1_snapshot_source_and_epochs_and_expands_only_owner(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        [$owner,$tenant,$source,$reviewer,$document,$mandant,$administrator,$values] = $this->administrationScenario();
        $ordinary = $this->memberFor($tenant, User::factory()->create(), ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view']);
        $id = $this->insertHistoricalAdministrationDraft($owner, $tenant, $administrator, $values);
        $codes = ['rights.composition_administration.confirm', 'rights.composition_administration.activate'];
        $caps = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $caps)->delete();
        DB::table('permissions')->whereIn('id', $caps)->delete();
        $tables = ['composition_administration_revisions', 'composition_ownership_revisions', 'composition_ownership_activations', 'master_ownerships', 'resource_grants', 'tenant_memberships'];
        $before = [];
        foreach ($tables as $t) {
            $before[$t] = DB::table($t)->orderBy('id')->get()->toJson();
        }
        $this->artisan('migrate')->assertSuccessful();
        foreach ($tables as $t) {
            $this->assertSame($before[$t], DB::table($t)->orderBy('id')->get()->toJson());
        }
        $caps = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
        $this->assertCount(2, $caps);
        $this->assertSame(2, DB::table('role_permissions')->whereIn('permission_id', $caps)->count());
        $this->assertSame(0, DB::table('membership_roles as m')->join('role_permissions as p', 'p.role_id', '=', 'm.role_id')->where('m.membership_id', $ordinary->id)->whereIn('p.permission_id', $caps)->count());
        $record = CompositionAdministration::findOrFail($id);
        $this->assertSame('draft', $record->status);
        $this->assertNull($record->activation_id);
        $this->administrationSave($owner, $tenant, $values, $record);
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'access.administration_review.upgraded')->count());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('history must be preserved');
        $this->artisan('migrate:rollback', ['--step' => 1])->run();
    }
}
