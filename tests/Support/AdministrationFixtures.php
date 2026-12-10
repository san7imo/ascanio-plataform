<?php

namespace Tests\Support;

use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\AdministrationSourceQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait AdministrationFixtures
{
    private function administrationScenario(array $sourceScope = []): array
    {
        $scope = ['territory_mode' => 'countries', 'country_codes' => ['CO', 'MX'], 'valid_from' => now()->setTimezone('America/Bogota')->subDays(3)->toDateString(), 'end_mode' => 'date', 'valid_until' => now()->setTimezone('America/Bogota')->addDays(30)->toDateString(), ...$sourceScope];
        [$owner,$tenant,$source,$reviewer,$document,$values] = $this->ownershipScenario($scope);
        $this->selectOwnershipActor($owner, $tenant);
        $other = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Otro titular no administrado', 'identifiers' => [], 'business_type_codes' => []]);
        $administrator = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'organization', 'display_name' => 'Administrador sintético', 'email' => 'private-administrator@example.test', 'identifiers' => [], 'business_type_codes' => []]);
        $mandant = $values['holders'][0]['tenant_party_id'];
        unset($values['work_id']);
        app(SaveCompositionOwnership::class)->execute($owner, $tenant, $source->id, [...$values, ...$scope, 'version' => 1, 'holders' => [['tenant_party_id' => $mandant, 'percentage' => '60'], ['tenant_party_id' => $other->id, 'percentage' => '40']]]);
        $this->ownershipTransition($reviewer, $tenant, $source);
        $this->ownershipTransition($reviewer, $tenant, $source, true);
        $revision = DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $source->id)->where('version', 2)->sole();
        $this->selectOwnershipActor($owner, $tenant);
        $values = ['source_revision_id' => $revision->id, 'mandant_party_id' => $mandant, 'administrator_party_id' => $administrator->id, 'percentage' => '50', 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => null];

        return [$owner, $tenant, $source, $reviewer, $document, $mandant, $administrator, $values];
    }

    private function administrationSave($actor, $tenant, array $values, ?CompositionAdministration $record = null): CompositionAdministration
    {
        $this->selectOwnershipActor($actor, $tenant);
        if ($record) {
            unset($values['source_revision_id'], $values['mandant_party_id']);
            $values['version'] = $record->fresh()->version;
        }

        return app(SaveCompositionAdministration::class)->execute($actor, $tenant, $record?->id, $values);
    }

    private function insertHistoricalAdministrationDraft($owner, $tenant, $administrator, array $values): string
    {
        $origin = app(AdministrationSourceQueries::class)->selected($owner, $tenant, $values['source_revision_id'], $values['mandant_party_id']);
        $id = (string) Str::uuid();
        // Insert the executed C.1 columns directly, without caching Eloquent's historical column list.
        DB::transaction(function () use ($owner, $tenant, $origin, $administrator, $values, $id) {
            $s = $origin['source'];
            DB::table('composition_administrations')->insert(['id' => $id, 'tenant_id' => $tenant->id, 'work_id' => $origin['work_id'], 'work_title' => $origin['work_title'], 'source_ownership_id' => $s['ownership_id'], 'source_revision_id' => $s['revision_id'], 'source_activation_id' => $s['activation_id'], 'mandant_party_id' => $s['mandant_party_id'], 'mandant_name' => $s['mandant_name'], 'mandant_version' => $s['mandant_version'], 'source_percentage' => $s['percentage'], 'created_by' => $owner->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $snapshot = ['profile' => 'composition_administration_general_v1', 'base' => 'ownership_interest', 'base_percentage' => $s['percentage'], 'work_id' => $origin['work_id'], 'work_title' => $origin['work_title'], 'source' => $s, 'administrator' => ['tenant_party_id' => $administrator->id, 'name' => $administrator->display_name, 'party_version' => $administrator->version], 'percentage' => '50.000000', ...array_intersect_key($values, array_flip(['territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note'])), 'evidence_version_ids' => [], 'requirements' => []];
            $json = OwnershipSnapshot::encode($snapshot);
            DB::table('composition_administration_revisions')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'administration_id' => $id, 'version' => 1, 'administrator_party_id' => $administrator->id, 'administrator_name' => $administrator->display_name, 'administrator_version' => $administrator->version, 'percentage' => '50.000000', 'snapshot' => $json, 'payload_sha256' => hash('sha256', $json), 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        });

        return $id;
    }
}
