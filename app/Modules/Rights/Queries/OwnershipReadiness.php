<?php

namespace App\Modules\Rights\Queries;

use App\Models\User;
use App\Modules\Documents\Queries\ReviewEvidence;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Data\OwnershipPercentage;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\CompositionOwnership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OwnershipReadiness
{
    public function __construct(private ReviewEvidence $evidence) {}

    public function revision(Tenant $tenant, CompositionOwnership $record): object
    {
        return DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->where('version', $record->version)->sole();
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
        $total = 0;
        $unknown = false;
        foreach ($data['holders'] as $holder) {
            if ($holder['percentage'] === null) {
                $unknown = true;
            } else {
                $total += OwnershipPercentage::from($holder['percentage'])->units;
            }
        }
        if (! $data['holders'] || $unknown || $total !== 100000000) {
            $errors[] = 'Los titulares deben declarar exactamente el 100%, sin porcentajes desconocidos.';
        }
        if ($data['territory_mode'] === 'unspecified') {
            $errors[] = 'Declara el territorio.';
        }
        if (! $data['valid_from'] || $data['end_mode'] === 'unspecified') {
            $errors[] = 'Declara el inicio y el fin de vigencia, o elige fin abierto expresamente.';
        }
        if ($showEvidence && ! $data['evidence_version_ids']) {
            $errors[] = 'Vincula al menos una fuente exacta disponible en Documents.';
        }

        return $errors;
    }

    public function assertComplete(User $actor, Tenant $tenant, array $data): void
    {
        if ($errors = $this->blockers($data)) {
            throw ValidationException::withMessages(['readiness' => implode(' ', $errors)]);
        }
        $this->evidence->assertAvailable($actor, $tenant, $data['evidence_version_ids']);
    }

    public function conflict(Tenant $tenant, CompositionOwnership $record, array $data): bool
    {
        return DB::table('composition_ownership_activations as a')->join('composition_ownerships as o', function ($j) {
            $j->on('o.tenant_id', '=', 'a.tenant_id')->on('o.id', '=', 'a.ownership_id');
        })->join('composition_ownership_revisions as r', function ($j) {
            $j->on('r.tenant_id', '=', 'a.tenant_id')->on('r.id', '=', 'a.revision_id');
        })->where('a.tenant_id', $tenant->id)->where('o.work_id', $record->work_id)->where('o.profile', $record->profile)->where('a.ownership_id', '<>', $record->id)->where(fn ($q) => $q->whereNull('a.valid_until')->orWhere('a.valid_until', '>=', $data['valid_from']))->when($data['valid_until'], fn ($q) => $q->where('a.valid_from', '<=', $data['valid_until']))->where(function ($q) use ($data, $tenant) {
            if ($data['territory_mode'] !== 'worldwide') {
                $q->where(fn ($s) => $s->where('r.snapshot->territory_mode', 'worldwide')->orWhereExists(fn ($c) => $c->selectRaw('1')->from('composition_ownership_countries as c')->whereColumn('c.revision_id', 'a.revision_id')->where('c.tenant_id', $tenant->id)->whereIn('c.country_code', $data['country_codes'])));
            }
        })->exists();
    }
}
