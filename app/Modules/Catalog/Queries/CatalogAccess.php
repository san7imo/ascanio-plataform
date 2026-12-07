<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\CatalogGrantAccess;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class CatalogAccess
{
    public function __construct(private WorkspaceAccess $memberships, private CatalogGrantAccess $grants) {}

    public function listing(User $actor, Tenant $tenant, CatalogKind $kind): Builder
    {
        $model = $kind->model();
        $query = $model::query()->where($kind->table().'.tenant_id', $tenant->id);
        if (! $this->memberships->allows($actor, $tenant, 'tenant.view')) {
            return $query->whereRaw('false');
        }
        if ($this->memberships->allows($actor, $tenant, $kind->capability('view'))) {
            return $query;
        }

        return $query->whereIn($kind->table().'.id', $this->grants->query($actor, $kind)->where('resource_grants.tenant_id', $tenant->id)->select('resource_grants.'.$kind->target()));
    }

    public function projection(User $actor, Tenant $tenant, CatalogKind $kind, Model $record): string
    {
        if ($this->memberships->allows($actor, $tenant, $kind->capability('view'))) {
            return 'editor';
        }
        $values = $this->grants->query($actor, $kind)->where('resource_grants.tenant_id', $tenant->id)->where('resource_grants.'.$kind->target(), $record->id)->pluck('resource_grants.projection');

        return $values->contains('editor') ? 'editor' : ($values->contains($kind->disclosure()) ? $kind->disclosure() : 'summary');
    }

    public function canUpdate(User $actor, Tenant $tenant, CatalogKind $kind, Model $record): bool
    {
        if ($record->tenant_id !== $tenant->id || ! $this->listing($actor, $tenant, $kind)->whereKey($record->id)->exists() || $this->projection($actor, $tenant, $kind, $record) !== 'editor') {
            return false;
        }
        if ($this->memberships->allows($actor, $tenant, $kind->capability('update'))) {
            return true;
        }
        $assigned = DB::table('tenant_memberships as m')->join('membership_roles as mr', function (JoinClause $j) {
            $j->on('mr.tenant_id', '=', 'm.tenant_id')->on('mr.membership_id', '=', 'm.id');
        })->join('role_permissions as rp', function (JoinClause $j) {
            $j->on('rp.tenant_id', '=', 'mr.tenant_id')->on('rp.role_id', '=', 'mr.role_id');
        })->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('m.tenant_id', $tenant->id)->where('m.user_id', $actor->id)
            ->where('m.status', 'active')->where('mr.access_scope', 'assigned_resources')->where('p.code', $kind->capability('update'))->exists();

        return $assigned && $this->grants->query($actor, $kind)->where('resource_grants.tenant_id', $tenant->id)->where('resource_grants.'.$kind->target(), $record->id)->where('resource_grants.capability', $kind->capability('update'))->exists();
    }
}
