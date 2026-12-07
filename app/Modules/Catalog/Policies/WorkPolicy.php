<?php

namespace App\Modules\Catalog\Policies;

use App\Models\User;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Queries\WorkAccess;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;

class WorkPolicy
{
    public function __construct(private WorkspaceAccess $memberships, private WorkAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, 'tenant.view') && ($this->memberships->allows($actor, $tenant, 'catalog.work.view') || $this->access->listing($actor, $tenant)->exists());
    }

    public function view(User $actor, Work $work, Tenant $tenant): bool
    {
        return $work->tenant_id === $tenant->id && $this->access->listing($actor, $tenant)->whereKey($work->id)->exists();
    }

    public function create(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, 'catalog.work.view') && $this->memberships->allows($actor, $tenant, 'catalog.work.create');
    }

    public function update(User $actor, Work $work, Tenant $tenant): bool
    {
        return $this->access->canUpdate($actor, $tenant, $work);
    }

    public function share(User $actor, Work $work, Tenant $tenant): bool
    {
        return $work->tenant_id === $tenant->id && $this->memberships->allows($actor, $tenant, 'tenant.view')
            && $this->memberships->allows($actor, $tenant, 'catalog.work.share') && $this->memberships->canDelegate($actor, $tenant, 'catalog.work.view');
    }
}
