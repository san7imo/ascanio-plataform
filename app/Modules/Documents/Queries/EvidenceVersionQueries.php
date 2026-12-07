<?php

namespace App\Modules\Documents\Queries;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\IdentityAccess\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class EvidenceVersionQueries
{
    public function allows(User $actor, Tenant $tenant): bool
    {
        return Gate::forUser($actor)->allows('viewAny', [Document::class, $tenant]);
    }

    public function validate(User $actor, Tenant $tenant, array $ids, array $existing): array
    {
        Gate::forUser($actor)->authorize('viewAny', [Document::class, $tenant]);
        $versions = DocumentVersion::query()->where('tenant_id', $tenant->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'scan_status']);
        if ($versions->count() !== count($ids) || $versions->contains(fn ($v) => $v->scan_status !== 'clean' && ! in_array($v->id, $existing, true))) {
            throw ValidationException::withMessages(['evidence_version_ids' => 'Elige versiones disponibles de este espacio. Una evidencia nueva debe estar analizada y limpia.']);
        }

        return $versions->pluck('id')->sort()->values()->all();
    }

    private function query(Tenant $tenant)
    {
        return DB::table('document_versions as v')->join('documents as d', function ($j) {
            $j->on('d.tenant_id', '=', 'v.tenant_id')->on('d.id', '=', 'v.document_id');
        })->where('v.tenant_id', $tenant->id);
    }

    public function project(User $actor, Tenant $tenant, array $ids): array
    {
        if (! $this->allows($actor, $tenant)) {
            return [];
        }
        $rows = $this->query($tenant)->whereIn('v.id', $ids)->orderBy('d.title')->orderBy('v.number')->get(['v.id as version_id', 'v.document_id', 'd.title', 'v.number', 'v.filename', 'v.scan_status', 'v.sha256']);

        return $rows->map(function ($row) use ($actor, $tenant) {
            $doc = Document::query()->where('tenant_id', $tenant->id)->findOrFail($row->document_id);

            return [...(array) $row, 'can_download' => $row->scan_status === 'clean' && Gate::forUser($actor)->allows('download', [$doc, $tenant])];
        })->all();
    }

    public function choices(User $actor, Tenant $tenant, array $current): array
    {
        if (! $this->allows($actor, $tenant)) {
            return [];
        }
        $ids = $this->query($tenant)->where('v.scan_status', 'clean')->orderBy('d.title')->orderByDesc('v.number')->limit(200)->pluck('v.id')->concat($current)->unique()->all();

        return $this->project($actor, $tenant, $ids);
    }
}
