<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\CompositionOwnership;
use App\Modules\Rights\Queries\CompositionOwnershipQueries;
use App\Modules\Rights\Queries\OwnershipReadiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CopyCompositionOwnership
{
    public function __construct(private CompositionOwnershipQueries $queries, private OwnershipReadiness $readiness, private EvidenceVersionQueries $documents, private SaveCompositionOwnership $save) {}

    public function execute(User $actor, Tenant $tenant, string $id, int $version): CompositionOwnership
    {
        $record = $this->queries->find($actor, $tenant, $id);
        Gate::forUser($actor)->authorize('create', [CompositionOwnership::class, $tenant]);
        if ($record->status === 'draft' || $record->version !== $version) {
            throw ValidationException::withMessages(['version' => 'La corrección requiere una versión congelada y actual.']);
        }
        $snapshot = $this->readiness->data($this->readiness->revision($tenant, $record));
        $values = array_intersect_key($snapshot, array_flip(['work_id', 'holders', 'territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note', 'evidence_version_ids', 'requirements']));
        $values['holders'] = array_map(fn ($h) => array_intersect_key($h, array_flip(['tenant_party_id', 'percentage'])), $values['holders']);
        if (! $this->documents->allows($actor, $tenant)) {
            unset($values['evidence_version_ids'],$values['requirements']);
        }

        return $this->save->execute($actor, $tenant, null, $values, $record->id);
    }
}
