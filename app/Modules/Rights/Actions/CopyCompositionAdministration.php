<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\CompositionAdministrationQueries;
use App\Modules\Rights\Queries\CompositionAdministrationReadiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CopyCompositionAdministration
{
    public function __construct(private CompositionAdministrationQueries $queries, private CompositionAdministrationReadiness $readiness, private EvidenceVersionQueries $documents, private SaveCompositionAdministration $save) {}

    public function execute(User $actor, Tenant $tenant, string $id, int $version): CompositionAdministration
    {
        $record = $this->queries->find($actor, $tenant, $id);
        Gate::forUser($actor)->authorize('create', [CompositionAdministration::class, $tenant]);
        if ($record->status === 'draft' || $record->version !== $version) {
            throw ValidationException::withMessages(['version' => 'La corrección requiere una versión congelada y actual.']);
        }
        $snapshot = $this->readiness->data($this->readiness->revision($tenant, $record));
        $values = array_intersect_key($snapshot, array_flip(['percentage', 'territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note', 'evidence_version_ids', 'requirements']));
        $values['source_revision_id'] = $record->source_revision_id;
        $values['mandant_party_id'] = $record->mandant_party_id;
        $values['administrator_party_id'] = $snapshot['administrator']['tenant_party_id'] ?? null;
        if (! $this->documents->allows($actor, $tenant)) {
            unset($values['evidence_version_ids'],$values['requirements']);
        }

        return $this->save->execute($actor, $tenant, null, $values, $record->id);
    }
}
