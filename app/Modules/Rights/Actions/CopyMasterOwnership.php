<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\MasterOwnership;
use App\Modules\Rights\Queries\MasterOwnershipQueries;
use App\Modules\Rights\Queries\MasterOwnershipReadiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CopyMasterOwnership
{
    public function __construct(private MasterOwnershipQueries $queries, private MasterOwnershipReadiness $readiness, private EvidenceVersionQueries $documents, private SaveMasterOwnership $save) {}

    public function execute(User $actor, Tenant $tenant, string $id, int $version): MasterOwnership
    {
        $record = $this->queries->find($actor, $tenant, $id);
        Gate::forUser($actor)->authorize('create', [MasterOwnership::class, $tenant]);
        if ($record->status === 'draft' || $record->version !== $version) {
            throw ValidationException::withMessages(['version' => 'La corrección requiere una versión congelada y actual.']);
        }
        $snapshot = $this->readiness->data($this->readiness->revision($tenant, $record));
        $values = array_intersect_key($snapshot, array_flip(['recording_id', 'holders', 'territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note', 'evidence_version_ids', 'requirements']));
        $values['holders'] = array_map(fn ($h) => array_intersect_key($h, array_flip(['tenant_party_id', 'percentage'])), $values['holders']);
        if (! $this->documents->allows($actor, $tenant)) {
            unset($values['evidence_version_ids'],$values['requirements']);
        }

        return $this->save->execute($actor, $tenant, null, $values, $record->id);
    }
}
