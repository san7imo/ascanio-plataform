<?php

namespace App\Modules\Parties\Queries;

use App\Models\User;
use App\Modules\Catalog\Queries\CatalogReferenceQueries;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Parties\Models\TenantParty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PartyConnectionQueries
{
    public function __construct(private CatalogReferenceQueries $references, private EvidenceVersionQueries $documents, private RecordAudit $audit) {}

    public function listing(User $actor, Tenant $tenant, ConnectionKind $kind, string $search = '')
    {
        $model = $kind->model();
        Gate::forUser($actor)->authorize('viewAny', [$model, $tenant, $kind]);
        $names = $kind === ConnectionKind::Relationship ? ['representative_name', 'represented_name'] : ['party_name', 'organization_name'];

        return $model::query()->where('tenant_id', $tenant->id)->select($kind->summary())->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where($names[0], 'ilike', '%'.$search.'%')->orWhere($names[1], 'ilike', '%'.$search.'%')))->orderBy($names[0])->orderBy('id')->paginate(10)->withQueryString()->through(fn ($r) => array_diff_key($r->only($kind->summary()), ['tenant_id' => true]));
    }

    public function find(User $actor, Tenant $tenant, ConnectionKind $kind, string $id): Model
    {
        $model = $kind->model();
        Gate::forUser($actor)->authorize('viewAny', [$model, $tenant, $kind]);
        $record = $model::query()->where('tenant_id', $tenant->id)->findOrFail($id);
        Gate::forUser($actor)->authorize('view', [$record, $tenant, $kind]);

        return $record;
    }

    private function project(User $actor, Tenant $tenant, ConnectionKind $kind, array $data): array
    {
        if ($kind === ConnectionKind::Relationship && ! $this->references->allows($actor, $tenant, $data['scope_kind'])) {
            unset($data['scope_label']);
        }
        unset($data['evidence_version_ids']);
        foreach (CatalogReferenceQueries::TARGETS as [$fk]) {
            unset($data[$fk]);
        }

        return $data;
    }

    private function evidenceIds(Tenant $tenant, ConnectionKind $kind, string $revision): array
    {
        return DB::table($kind->evidence())->where('tenant_id', $tenant->id)->where('revision_id', $revision)->orderBy('document_version_id')->pluck('document_version_id')->all();
    }

    public function detail(User $actor, Tenant $tenant, ConnectionKind $kind, Model $record): array
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant, $kind]);
        $result = $this->project($actor, $tenant, $kind, $record->only(['id', 'version', 'status', ...$kind->attributes()]));
        $canScope = $kind === ConnectionKind::Relationship && $this->references->allows($actor, $tenant, $record->scope_kind);
        if ($canScope) {
            foreach (CatalogReferenceQueries::TARGETS as [$fk]) {
                $result[$fk] = $record->{$fk};
            }
        }
        $result['can_edit_scope'] = $canScope;
        $result['can_view_evidence'] = $this->documents->allows($actor, $tenant);
        if ($result['can_view_evidence']) {
            $revision = DB::table($kind->revisions())->where('tenant_id', $tenant->id)->where($kind->foreign(), $record->id)->where('version', $record->version)->value('id');
            $result['evidence'] = $this->documents->project($actor, $tenant, $this->evidenceIds($tenant, $kind, $revision));
        }
        $result['can_update'] = Gate::forUser($actor)->allows('update', [$record, $tenant, $kind]);
        $this->audit->execute($actor, $tenant, 'party_'.$kind->value.'.viewed', 'party_'.$kind->value, $record->id, ['version' => $record->version]);

        return $result;
    }

    public function choices(User $actor, Tenant $tenant, ConnectionKind $kind, ?Model $record): array
    {
        Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant, $kind] : [$kind->model(), $tenant, $kind]);
        $ids = $record ? array_filter($record->only(['representative_id', 'represented_id', 'tenant_party_id', 'organization_id'])) : [];
        $parties = TenantParty::query()->where('tenant_id', $tenant->id)->orderBy('display_name')->limit(200)->get(['id', 'display_name', 'kind'])->concat(TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', $ids)->get(['id', 'display_name', 'kind']))->unique('id')->values()->all();
        $evidence = [];
        if ($record && $this->documents->allows($actor, $tenant)) {
            $revision = DB::table($kind->revisions())->where('tenant_id', $tenant->id)->where($kind->foreign(), $record->id)->where('version', $record->version)->value('id');
            $evidence = $this->evidenceIds($tenant, $kind, $revision);
        }

        return ['parties' => $parties, 'resources' => $kind === ConnectionKind::Relationship ? $this->references->choices($actor, $tenant, $record?->getAttributes()) : [],
            'can_edit_scope' => ! $record || ($kind === ConnectionKind::Relationship && $this->references->allows($actor, $tenant, $record->scope_kind)),
            'can_view_evidence' => $this->documents->allows($actor, $tenant), 'evidence' => $this->documents->choices($actor, $tenant, $evidence)];
    }

    public function revisions(User $actor, Tenant $tenant, ConnectionKind $kind, Model $record)
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant, $kind]);

        return DB::table($kind->revisions())->where('tenant_id', $tenant->id)->where($kind->foreign(), $record->id)->orderByDesc('version')->paginate(5, ['id', 'version', 'snapshot', 'recorded_at'])->through(function ($r) use ($actor, $tenant, $kind) {
            $data = $this->project($actor, $tenant, $kind, json_decode($r->snapshot, true, flags: JSON_THROW_ON_ERROR));
            if ($this->documents->allows($actor, $tenant)) {
                $data['evidence'] = $this->documents->project($actor, $tenant, $this->evidenceIds($tenant, $kind, $r->id));
            }

            return ['version' => $r->version, 'recorded_at' => CarbonImmutable::parse($r->recorded_at)->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'snapshot' => $data];
        });
    }
}
