<?php

namespace App\Modules\Rights\Queries;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\CompositionOwnership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AdministrationSourceQueries
{
    private function rows(Tenant $tenant)
    {
        return DB::table('composition_ownerships as o')
            ->join('composition_ownership_activations as a', fn ($j) => $j->on('a.tenant_id', '=', 'o.tenant_id')->on('a.ownership_id', '=', 'o.id')->on('a.id', '=', 'o.activation_id'))
            ->join('composition_ownership_revisions as r', fn ($j) => $j->on('r.tenant_id', '=', 'a.tenant_id')->on('r.ownership_id', '=', 'a.ownership_id')->on('r.id', '=', 'a.revision_id')->on('r.version', '=', 'o.version'))
            ->join('composition_ownership_holders as h', fn ($j) => $j->on('h.tenant_id', '=', 'r.tenant_id')->on('h.revision_id', '=', 'r.id'))
            ->where('o.tenant_id', $tenant->id)->where('o.status', 'active')->where('o.profile', 'composition_general_v1')->where('h.percentage', '>', 0)
            ->select(['o.work_id', 'o.work_title', 'o.id as ownership_id', 'r.id as revision_id', 'a.id as activation_id', 'r.snapshot', 'r.payload_sha256', 'h.tenant_party_id', 'h.party_name', 'h.party_version', 'h.percentage']);
    }

    private function project(object $row): array
    {
        $data = app(OwnershipReadiness::class)->data($row);

        return ['work_id' => $row->work_id, 'work_title' => $row->work_title,
            'source' => ['ownership_id' => $row->ownership_id, 'revision_id' => $row->revision_id, 'activation_id' => $row->activation_id,
                'mandant_party_id' => $row->tenant_party_id, 'mandant_name' => $row->party_name, 'mandant_version' => $row->party_version,
                'percentage' => $row->percentage, ...array_intersect_key($data, array_flip(['territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until']))]];
    }

    public function selected(User $actor, Tenant $tenant, string $revision, string $mandant): array
    {
        Gate::forUser($actor)->authorize('viewAny', [CompositionOwnership::class, $tenant]);
        $row = $this->rows($tenant)->where('r.id', $revision)->where('h.tenant_party_id', $mandant)->first();
        if (! $row) {
            throw ValidationException::withMessages(['source_revision_id' => 'Elige un interés positivo de una titularidad activada de este espacio.']);
        }
        // Only lock the mutable aggregate: runtime has SELECT/INSERT on immutable history.
        CompositionOwnership::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($row->ownership_id);
        $row = $this->rows($tenant)->where('r.id', $revision)->where('h.tenant_party_id', $mandant)->first();
        if (! $row) {
            throw ValidationException::withMessages(['source_revision_id' => 'La fuente cambió o dejó de estar disponible.']);
        }

        return $this->project($row);
    }

    public function choices(User $actor, Tenant $tenant): array
    {
        Gate::forUser($actor)->authorize('viewAny', [CompositionOwnership::class, $tenant]);

        return $this->rows($tenant)->orderBy('o.work_title')->orderBy('r.id')->orderBy('h.tenant_party_id')->limit(200)->get()->map(fn ($r) => $this->project($r))->all();
    }
}
