<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\Catalog\Models\Work;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkQueries
{
    public function __construct(private WorkAccess $access, private WorkspaceAccess $memberships, private RecordAudit $audit) {}

    public function listing(User $actor, Tenant $tenant, string $search = ''): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', [Work::class, $tenant]);

        return $this->access->listing($actor, $tenant)->when($search !== '', fn ($q) => $q->where('title', 'ilike', '%'.mb_substr($search, 0, 120).'%'))
            ->select(['works.id', 'works.title', 'works.language', 'works.iswc', 'works.status', 'works.version'])->orderBy('works.title')->orderBy('works.id')->paginate(10)->withQueryString();
    }

    public function find(User $actor, Tenant $tenant, string $id): Work
    {
        $work = $this->access->listing($actor, $tenant)->findOrFail($id);
        Gate::forUser($actor)->authorize('view', [$work, $tenant]);

        return $work;
    }

    public function detail(User $actor, Tenant $tenant, Work $work): array
    {
        Gate::forUser($actor)->authorize('view', [$work, $tenant]);

        $projection = $this->access->projection($actor, $tenant, $work);
        $this->audit->execute($actor, $tenant, 'work.viewed', 'work', $work->id, ['version' => $work->version, 'projection' => $projection]);

        return [...$this->project($work, $projection),
            'can_update' => Gate::forUser($actor)->allows('update', [$work, $tenant]),
            'can_share' => Gate::forUser($actor)->allows('share', [$work, $tenant])];
    }

    public function project(Work $work, string $projection): array
    {
        // Callers first resolve either an authorized membership query or a live typed grant.
        $result = $work->only(['id', 'title', 'alternate_titles', 'language', 'iswc', 'status', 'version']);
        $result['projection'] = $projection;
        if (in_array($projection, ['credits', 'editor'], true)) {
            $result['contributors'] = DB::table('work_contributors as c')->join('contributor_roles as r', 'r.id', '=', 'c.contributor_role_id')
                ->where('c.tenant_id', $work->tenant_id)->where('c.work_id', $work->id)->orderBy('c.position')
                ->get($projection === 'editor' ? ['c.tenant_party_id', 'c.credited_name', 'r.code as role_code', 'r.name as role_name'] : ['c.credited_name', 'r.code as role_code', 'r.name as role_name'])->all();
        }
        if ($projection === 'editor') {
            $result['lyrics'] = $work->lyrics;
        }

        return $result;
    }

    public function formChoices(User $actor, Tenant $tenant, ?Work $work): array
    {
        Gate::forUser($actor)->authorize($work ? 'update' : 'create', $work ? [$work, $tenant] : [Work::class, $tenant]);
        $query = DB::table('tenant_parties')->where('tenant_id', $tenant->id);
        if (! $this->memberships->allows($actor, $tenant, 'parties.view')) {
            $query->whereIn('id', DB::table('work_contributors')->where('tenant_id', $tenant->id)->where('work_id', $work?->id)->select('tenant_party_id'));
        }

        $choices = $query->orderBy('display_name')->limit(200)->get(['id', 'display_name']);
        if ($work) {
            $currentIds = DB::table('work_contributors')->where('tenant_id', $tenant->id)->where('work_id', $work->id)->select('tenant_party_id');
            $choices = $choices->concat(DB::table('tenant_parties')->where('tenant_id', $tenant->id)->whereIn('id', $currentIds)->get(['id', 'display_name']))->unique('id')->values();
        }

        return ['parties' => $choices->all(),
            'roles' => DB::table('contributor_roles')->where('context', 'work')->orderBy('name')->get(['code', 'name'])->all()];
    }

    public function revisions(User $actor, Tenant $tenant, Work $work): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('view', [$work, $tenant]);
        abort_unless($this->access->projection($actor, $tenant, $work) === 'editor', 403);
        // History is not included in external grants: it may contain older disclosures.
        abort_unless($this->memberships->allows($actor, $tenant, 'catalog.work.view'), 403);

        return DB::table('work_revisions')->where('tenant_id', $tenant->id)->where('work_id', $work->id)->orderByDesc('version')
            ->paginate(5, ['version', 'snapshot', 'recorded_at'])->through(fn ($row) => ['version' => $row->version, 'snapshot' => json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR), 'recorded_at' => CarbonImmutable::parse($row->recorded_at)->setTimezone($tenant->timezone)->format('Y-m-d H:i')]);
    }

    public function sharing(User $actor, Tenant $tenant, Work $work): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('share', [$work, $tenant]);

        return ResourceInvitation::query()->where('tenant_id', $tenant->id)->where('work_id', $work->id)->orderByDesc('created_at')->paginate(10)
            ->through(fn ($row) => ['id' => $row->id, 'recipient_email' => $row->recipient_email, 'projection' => $row->projection, 'status' => $row->status,
                'delivery_status' => $row->delivery_status, 'expires_at' => $row->expires_at->setTimezone($tenant->timezone)->format('Y-m-d H:i'),
                'can_resend' => $row->inviter_id === $actor->id && $row->isAvailable()]);
    }
}
