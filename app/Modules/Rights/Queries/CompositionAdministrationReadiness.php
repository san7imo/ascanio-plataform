<?php

namespace App\Modules\Rights\Queries;

use App\Models\User;
use App\Modules\Documents\Queries\ReviewEvidence;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Data\AdministrationScope;
use App\Modules\Rights\Data\OwnershipPercentage;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompositionAdministrationReadiness
{
    public function __construct(private ReviewEvidence $evidence, private AdministrationSourceQueries $sources) {}

    public function revision(Tenant $tenant, CompositionAdministration $record): object
    {
        return DB::table('composition_administration_revisions')->where('tenant_id', $tenant->id)->where('administration_id', $record->id)->where('version', $record->version)->sole();
    }

    public function data(object $revision): array
    {
        $data = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(hash_equals($revision->payload_sha256, hash('sha256', OwnershipSnapshot::encode($data))), 409, 'El contenido no coincide con su checksum.');

        return $data;
    }

    public function blockers(array $data, bool $showEvidence = true): array
    {
        $errors = [];
        if (! $data['administrator']) {
            $errors[] = 'Declara el administrador.';
        }
        if ($data['percentage'] === null || OwnershipPercentage::from($data['percentage'])->units === 0) {
            $errors[] = 'Declara un porcentaje administrado mayor que cero y hasta 100 sobre el interés fuente.';
        }
        if ($data['territory_mode'] === 'unspecified') {
            $errors[] = 'Declara el territorio.';
        }
        if (! $data['valid_from'] || $data['end_mode'] === 'unspecified') {
            $errors[] = 'Declara el inicio y el fin de vigencia, o elige fin abierto expresamente.';
        }
        if ($showEvidence && ! $data['evidence_version_ids']) {
            $errors[] = 'Vincula al menos una fuente exacta del mandato disponible en Documents.';
        }

        return $errors;
    }

    public function assertComplete(User $actor, Tenant $tenant, array $data): void
    {
        if ($errors = $this->blockers($data)) {
            throw ValidationException::withMessages(['readiness' => implode(' ', $errors)]);
        }
        $origin = $this->sources->selected($actor, $tenant, $data['source']['revision_id'], $data['source']['mandant_party_id']);
        if (OwnershipSnapshot::encode($origin['source']) !== OwnershipSnapshot::encode($data['source']) || $origin['work_id'] !== $data['work_id']) {
            throw ValidationException::withMessages(['source_revision_id' => 'La participación fuente ya no coincide con la procedencia capturada.']);
        }
        AdministrationScope::validate($data, $origin['source']);
        $this->evidence->assertAvailable($actor, $tenant, $data['evidence_version_ids']);
    }

    public function conflict(Tenant $tenant, CompositionAdministration $record, array $data): bool
    {
        // selected() already locks the common ownership aggregate, serializing
        // competing administrations of the same exact interest, not just this draft.
        return DB::table('composition_administration_activations as a')
            ->join('composition_administrations as p', fn ($j) => $j->on('p.tenant_id', '=', 'a.tenant_id')->on('p.id', '=', 'a.administration_id'))
            ->join('composition_administration_revisions as r', fn ($j) => $j->on('r.tenant_id', '=', 'a.tenant_id')->on('r.id', '=', 'a.revision_id'))
            ->where('a.tenant_id', $tenant->id)->where('p.profile', $record->profile)->where('p.source_ownership_id', $record->source_ownership_id)->where('p.source_revision_id', $record->source_revision_id)->where('p.mandant_party_id', $record->mandant_party_id)->where('p.id', '<>', $record->id)
            ->where(fn ($q) => $q->whereNull('a.valid_until')->orWhere('a.valid_until', '>=', $data['valid_from']))
            ->when($data['valid_until'], fn ($q) => $q->where('a.valid_from', '<=', $data['valid_until']))
            ->where(function ($q) use ($data, $tenant) {
                if ($data['territory_mode'] !== 'worldwide') {
                    $q->where(fn ($s) => $s->where('r.snapshot->territory_mode', 'worldwide')->orWhereExists(fn ($c) => $c->selectRaw('1')->from('composition_administration_countries as c')->whereColumn('c.revision_id', 'a.revision_id')->where('c.tenant_id', $tenant->id)->whereIn('c.country_code', $data['country_codes'])));
                }
            })->exists();
    }
}
