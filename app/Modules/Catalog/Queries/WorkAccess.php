<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\Catalog\Models\Work;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\IdentityAccess\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class WorkAccess
{
    public function __construct(private TenantContext $context, private WorkspaceAccess $memberships, private WorkGrantAccess $grants) {}

    public function listing(User $actor, Tenant $tenant): Builder
    {
        $query = Work::query()->where('works.tenant_id', $tenant->id);
        if (! $this->memberships->allows($actor, $tenant, 'tenant.view')) {
            return $query->whereRaw('false');
        }
        if ($this->memberships->allows($actor, $tenant, 'catalog.work.view')) {
            return $query;
        }

        return $query->whereIn('works.id', $this->grants->query($actor)->where('resource_grants.tenant_id', $tenant->id)->select('resource_grants.work_id'));
    }

    public function canUpdate(User $actor, Tenant $tenant, Work $work): bool
    {
        if ($work->tenant_id !== $tenant->id || ! $this->listing($actor, $tenant)->whereKey($work->id)->exists()) {
            return false;
        }
        if ($this->projection($actor, $tenant, $work) !== 'editor') {
            return false;
        }
        if ($this->memberships->allows($actor, $tenant, 'catalog.work.update')) {
            return true;
        }
        $assigned = DB::table('tenant_memberships as m')->join('membership_roles as mr', function (JoinClause $join) {
            $join->on('mr.tenant_id', '=', 'm.tenant_id')->on('mr.membership_id', '=', 'm.id');
        })->join('role_permissions as rp', function (JoinClause $join) {
            $join->on('rp.tenant_id', '=', 'mr.tenant_id')->on('rp.role_id', '=', 'mr.role_id');
        })->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('m.tenant_id', $tenant->id)->where('m.user_id', $actor->id)->where('m.status', 'active')
            ->where('mr.access_scope', 'assigned_resources')->where('p.code', 'catalog.work.update')->exists();

        return $this->context->matches($actor, $tenant) && $assigned && $this->grants->query($actor)
            ->where('resource_grants.tenant_id', $tenant->id)->where('resource_grants.work_id', $work->id)->where('resource_grants.capability', 'catalog.work.update')->exists();
    }

    public function projection(User $actor, Tenant $tenant, Work $work): string
    {
        if ($this->memberships->allows($actor, $tenant, 'catalog.work.view')) {
            return 'editor';
        }
        $projections = $this->grants->query($actor)->where('resource_grants.tenant_id', $tenant->id)->where('resource_grants.work_id', $work->id)->pluck('resource_grants.projection');

        return $projections->contains('editor') ? 'editor' : ($projections->contains('credits') ? 'credits' : 'summary');
    }
}
