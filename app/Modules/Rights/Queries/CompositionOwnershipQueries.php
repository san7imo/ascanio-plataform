<?php

namespace App\Modules\Rights\Queries;

use App\Models\User;
use App\Modules\Catalog\Queries\CatalogReferenceQueries;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Parties\Models\TenantParty;
use App\Modules\Rights\Data\OwnershipPercentage;
use App\Modules\Rights\Models\CompositionOwnership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CompositionOwnershipQueries
{
    public function __construct(private EvidenceVersionQueries $documents, private CatalogReferenceQueries $catalog, private RecordAudit $audit) {}

    public function listing(User $actor, Tenant $tenant, string $search = '')
    {
        Gate::forUser($actor)->authorize('viewAny', [CompositionOwnership::class, $tenant]);

        return CompositionOwnership::query()->where('tenant_id', $tenant->id)->select(['id', 'work_title', 'status', 'version'])->when($search !== '', fn ($q) => $q->where('work_title', 'ilike', '%'.$search.'%'))->orderBy('work_title')->orderBy('id')->paginate(10)->withQueryString();
    }

    public function find(User $actor, Tenant $tenant, string $id): CompositionOwnership
    {
        Gate::forUser($actor)->authorize('viewAny', [CompositionOwnership::class, $tenant]);
        $record = CompositionOwnership::query()->where('tenant_id', $tenant->id)->findOrFail($id);
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);

        return $record;
    }

    private function revision(Tenant $tenant, CompositionOwnership $record): object
    {
        return DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->where('version', $record->version)->sole();
    }

    private function project(User $actor, Tenant $tenant, object $revision): array
    {
        $data = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $ids = $data['evidence_version_ids'];
        unset($data['evidence_version_ids']);
        $data['requirements'] = $data['requirements'] ?? [];
        if (! $this->documents->allows($actor, $tenant)) {
            unset($data['requirements']);
        }
        $total = 0;
        $unknown = 0;
        foreach ($data['holders'] as $holder) {
            if ($holder['percentage'] === null) {
                $unknown++;
            } else {
                $total += OwnershipPercentage::from($holder['percentage'])->units;
            }
        }
        $data['allocation'] = ['known_total' => OwnershipPercentage::format($total), 'unknown_count' => $unknown, 'state' => $unknown || ! $data['holders'] ? 'incomplete' : ($total === 100000000 ? 'exact' : ($total > 100000000 ? 'over' : 'below'))];
        $data['can_view_evidence'] = $this->documents->allows($actor, $tenant);
        if ($data['can_view_evidence']) {
            $data['evidence'] = $this->documents->project($actor, $tenant, $ids);
        }

        return $data;
    }

    public function detail(User $actor, Tenant $tenant, CompositionOwnership $record): array
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);
        $revision = $this->revision($tenant, $record);
        $activation = $record->activation_id ? DB::table('composition_ownership_activations')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->where('id', $record->activation_id)->value('recorded_at') : null;
        $this->audit->execute($actor, $tenant, 'composition_ownership.viewed', 'composition_ownership', $record->id, ['version' => $record->version]);

        return [...$record->only(['id', 'version', 'status']), ...$this->project($actor, $tenant, $revision), 'revision_id' => $revision->id, 'source_ownership_id' => $record->source_ownership_id, 'activated_at' => $activation ? CarbonImmutable::parse($activation)->setTimezone($tenant->timezone)->format('Y-m-d H:i') : null, 'can_review' => $record->status === 'draft' && Gate::forUser($actor)->allows('operateReview', [$record, $tenant]), 'can_activate' => $record->status === 'confirmed' && Gate::forUser($actor)->allows('operateActivation', [$record, $tenant]), 'can_correct' => $record->status !== 'draft' && Gate::forUser($actor)->allows('create', [CompositionOwnership::class, $tenant]), 'is_preparer' => DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->where('recorded_by', $actor->id)->exists(), 'preparation_blockers' => app(OwnershipReadiness::class)->blockers(json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR), $this->documents->allows($actor, $tenant)), 'payload_sha256' => $revision->payload_sha256, 'can_update' => Gate::forUser($actor)->allows('update', [$record, $tenant])];
    }

    public function choices(User $actor, Tenant $tenant, ?CompositionOwnership $record): array
    {
        Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [CompositionOwnership::class, $tenant]);
        $data = $record ? json_decode($this->revision($tenant, $record)->snapshot, true, flags: JSON_THROW_ON_ERROR) : [];
        $parties = TenantParty::query()->where('tenant_id', $tenant->id)->orderBy('display_name')->limit(200)->get(['id', 'display_name']);
        $current = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($data['holders'] ?? [], 'tenant_party_id'))->get(['id', 'display_name']);

        // Only bounded cross-module read contracts; no contacts/global identities.
        return ['parties' => $parties->concat($current)->unique('id')->values()->all(), 'works' => $record ? [] : ($this->catalog->choices($actor, $tenant)['work'] ?? []),
            'territories' => DB::table('ownership_territory_codes')->orderBy('code')->get(['code', 'name'])->all(),
            'can_view_evidence' => $this->documents->allows($actor, $tenant), 'evidence' => $this->documents->choices($actor, $tenant, $data['evidence_version_ids'] ?? [])];
    }

    public function revisions(User $actor, Tenant $tenant, CompositionOwnership $record)
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);

        return DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->orderByDesc('version')->paginate(5, ['version', 'snapshot', 'payload_sha256', 'recorded_at'])->through(fn ($r) => ['version' => $r->version, 'payload_sha256' => $r->payload_sha256, 'recorded_at' => CarbonImmutable::parse($r->recorded_at)->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'snapshot' => $this->project($actor, $tenant, $r)]);
    }

    public function reviews(User $actor, Tenant $tenant, CompositionOwnership $record): array
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);

        return DB::table('composition_ownership_reviews')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->orderByDesc('recorded_at')->orderByDesc('id')->paginate(5, ['revision_id', 'payload_sha256', 'decision', 'conditions', 'justification', 'recorded_at'], 'reviews_page')->through(function ($r) use ($actor, $tenant) {
            $result = ['decision' => $r->decision, 'recorded_at' => CarbonImmutable::parse($r->recorded_at)->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'payload_sha256' => $r->payload_sha256];
            if ($this->documents->allows($actor, $tenant) && app(WorkspaceAccess::class)->allows($actor, $tenant, 'documents.download')) {
                $result['conditions'] = json_decode($r->conditions, true, flags: JSON_THROW_ON_ERROR);
                $result['justification'] = $r->justification;
            }

            return $result;
        })->toArray();
    }
}
