<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CatalogQueries
{
    public function __construct(private CatalogAccess $access, private WorkspaceAccess $memberships, private RecordAudit $audit, private ReleaseQueries $releases) {}

    public function listing(User $actor, Tenant $tenant, CatalogKind $kind, string $search = ''): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', [$kind->model(), $tenant]);
        $column = $kind->titleColumn();
        $columns = $kind === CatalogKind::Recording ? ['id', 'title', 'version_name', 'isrc', 'status', 'version'] : ['id', 'name', 'kind', 'status', 'version'];

        if ($kind === CatalogKind::Release) {
            $columns = ['id', 'title', 'release_type', 'upc', 'status', 'version'];
        }

        return $this->access->listing($actor, $tenant, $kind)->when($search !== '', fn ($q) => $q->where($column, 'ilike', '%'.$search.'%'))
            ->select($columns)->orderBy($column)->orderBy('id')->paginate(10)->withQueryString();
    }

    public function find(User $actor, Tenant $tenant, CatalogKind $kind, string $id): Model
    {
        $record = $this->access->listing($actor, $tenant, $kind)->findOrFail($id);
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);

        return $record;
    }

    public function detail(User $actor, Tenant $tenant, CatalogKind $kind, Model $record): array
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);
        $projection = $this->access->projection($actor, $tenant, $kind, $record);
        $result = $this->project($kind, $record, $projection, true);
        if ($kind === CatalogKind::Recording) {
            $canWorks = $this->memberships->allows($actor, $tenant, 'catalog.work.view');
            $canProfiles = $this->memberships->allows($actor, $tenant, 'catalog.artist_profile.view');
            $result['can_link_works'] = $canWorks;
            $result['can_link_profiles'] = $canProfiles;
            if ($projection === 'editor') {
                if ($canWorks) {
                    $result['works'] = DB::table('recording_works as rw')->join('works as w', function ($j) {
                        $j->on('w.tenant_id', '=', 'rw.tenant_id')->on('w.id', '=', 'rw.work_id');
                    })->where('rw.tenant_id', $tenant->id)->where('rw.recording_id', $record->id)->orderBy('w.title')->get(['w.id', 'w.title'])->all();
                }
                if (! $canProfiles) {
                    foreach ($result['contributors'] as &$credit) {
                        unset($credit['artist_profile_id']);
                    }
                    unset($credit);
                }
            }
        }
        if ($kind === CatalogKind::Release) {
            $result = $this->releases->detailReferences($actor, $tenant, $result);
        }
        $this->audit->execute($actor, $tenant, $kind->value.'.viewed', $kind->value, $record->id, ['version' => $record->version, 'projection' => $projection]);

        return [...$result, 'can_update' => Gate::forUser($actor)->allows('update', [$record, $tenant]), 'can_share' => Gate::forUser($actor)->allows('share', [$record, $tenant])];
    }

    public function project(CatalogKind $kind, Model $record, string $projection, bool $internal = false): array
    {
        if ($kind === CatalogKind::Release) {
            return $this->releases->project($record, $projection, $internal);
        }
        // Only called after a policy check or a current, recipient-bounded typed grant.
        $fields = $kind === CatalogKind::Recording ? ['id', 'title', 'version_name', 'duration_ms', 'isrc', 'explicit', 'status', 'version'] : ['id', 'name', 'kind', 'aliases', 'status', 'version'];
        $result = [...$record->only($fields), 'projection' => $projection];
        if (! in_array($projection, ['credits', 'editor'], true)) {
            return $result;
        }
        $editing = $internal && $projection === 'editor';
        if ($kind === CatalogKind::ArtistProfile) {
            $columns = $editing ? ['credited_name', 'tenant_party_id'] : ['credited_name'];
            $result['members'] = DB::table('artist_profile_parties')->where('tenant_id', $record->tenant_id)->where('artist_profile_id', $record->id)->orderBy('position')->get($columns)->map(fn ($c) => (array) $c)->all();
            if ($projection === 'editor') {
                $result['bio'] = $record->bio;
            }
        } else {
            $columns = ['c.credited_name', 'c.artist_name', 'r.code as role_code', 'r.name as role_name'];
            if ($editing) {
                $columns = [...$columns, 'c.tenant_party_id', 'c.artist_profile_id'];
            }
            $result['contributors'] = DB::table('recording_contributors as c')->join('contributor_roles as r', 'r.id', '=', 'c.contributor_role_id')
                ->where('c.tenant_id', $record->tenant_id)->where('c.recording_id', $record->id)->orderBy('c.position')->get($columns)->map(fn ($c) => (array) $c)->all();
        }

        return $result;
    }

    public function choices(User $actor, Tenant $tenant, CatalogKind $kind, ?Model $record): array
    {
        Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [$kind->model(), $tenant]);
        if ($kind === CatalogKind::Release) {
            return $this->releases->choices($actor, $tenant, $record);
        }
        $table = $kind === CatalogKind::Recording ? 'recording_contributors' : 'artist_profile_parties';
        $current = $record ? DB::table($table)->where('tenant_id', $tenant->id)->where($kind->target(), $record->id)->pluck('tenant_party_id')->all() : [];
        $parties = DB::table('tenant_parties')->where('tenant_id', $tenant->id);
        if (! $this->memberships->allows($actor, $tenant, 'parties.view')) {
            $parties->whereIn('id', $current);
        }
        $result = ['parties' => $parties->orderBy('display_name')->limit(200)->get(['id', 'display_name'])
            ->concat(DB::table('tenant_parties')->where('tenant_id', $tenant->id)->whereIn('id', $current)->get(['id', 'display_name']))->unique('id')->values()->all()];
        if ($kind === CatalogKind::Recording) {
            $result['roles'] = DB::table('contributor_roles')->where('context', 'recording')->orderBy('name')->get(['code', 'name'])->all();
            foreach (['works' => ['catalog.work.view', 'works', 'work_id', 'title'], 'profiles' => ['catalog.artist_profile.view', 'artist_profiles', 'artist_profile_id', 'name']] as $key => [$capability,$parent,$foreign,$label]) {
                $result['can_link_'.$key] = $this->memberships->allows($actor, $tenant, $capability);
                $result[$key] = [];
                if ($result['can_link_'.$key]) {
                    $ids = ! $record ? [] : DB::table($key === 'works' ? 'recording_works' : 'recording_contributors')->where('tenant_id', $tenant->id)->where('recording_id', $record->id)->whereNotNull($foreign)->pluck($foreign)->all();
                    $result[$key] = DB::table($parent)->where('tenant_id', $tenant->id)->orderBy($label)->limit(200)->get(['id', $label])
                        ->concat(DB::table($parent)->where('tenant_id', $tenant->id)->whereIn('id', $ids)->get(['id', $label]))->unique('id')->values()->all();
                }
            }
        }

        return $result;
    }

    public function revisions(User $actor, Tenant $tenant, CatalogKind $kind, Model $record): ?LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('view', [$record, $tenant]);
        if (! $this->memberships->allows($actor, $tenant, $kind->capability('view'))) {
            return null;
        }

        return DB::table($kind->value.'_revisions')->where('tenant_id', $tenant->id)->where($kind->target(), $record->id)->orderByDesc('version')->paginate(5, ['version', 'snapshot', 'recorded_at'])->through(function ($row) use ($tenant) {
            $snapshot = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR);
            unset($snapshot['work_ids']);
            foreach (['contributors', 'members', 'tracks'] as $field) {
                if (isset($snapshot[$field])) {
                    $snapshot[$field] = array_map(function ($entry) {
                        unset($entry['tenant_party_id'],$entry['artist_profile_id'],$entry['recording_id'],$entry['id']);

                        return $entry;
                    }, $snapshot[$field]);
                }
            }

            return ['version' => $row->version, 'snapshot' => $snapshot, 'recorded_at' => CarbonImmutable::parse($row->recorded_at)->setTimezone($tenant->timezone)->format('Y-m-d H:i')];
        });
    }

    public function sharing(User $actor, Tenant $tenant, CatalogKind $kind, Model $record): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('share', [$record, $tenant]);

        return ResourceInvitation::query()->where('tenant_id', $tenant->id)->where($kind->target(), $record->id)->orderByDesc('created_at')->paginate(10)->through(fn ($i) => [
            'id' => $i->id, 'recipient_email' => $i->recipient_email, 'projection' => $i->projection, 'status' => $i->status, 'delivery_status' => $i->delivery_status,
            'expires_at' => $i->expires_at->setTimezone($tenant->timezone)->format('Y-m-d H:i'), 'can_resend' => $i->inviter_id === $actor->id && $i->isAvailable()]);
    }
}
