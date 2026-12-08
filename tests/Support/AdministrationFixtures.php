<?php

namespace Tests\Support;

use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Support\Facades\DB;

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
}
