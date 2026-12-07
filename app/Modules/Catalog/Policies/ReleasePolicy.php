<?php

namespace App\Modules\Catalog\Policies;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\Release;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;

class ReleasePolicy
{
    public function __construct(private WorkspaceAccess $memberships, private CatalogAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, 'tenant.view') && ($this->memberships->allows($actor, $tenant, CatalogKind::Release->capability('view')) || $this->access->listing($actor, $tenant, CatalogKind::Release)->exists());
    }

    public function view(User $actor, Release $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->access->listing($actor, $tenant, CatalogKind::Release)->whereKey($record->id)->exists();
    }

    public function create(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, CatalogKind::Release->capability('view')) && $this->memberships->allows($actor, $tenant, CatalogKind::Release->capability('create'));
    }

    public function update(User $actor, Release $record, Tenant $tenant): bool
    {
        return $this->access->canUpdate($actor, $tenant, CatalogKind::Release, $record);
    }

    public function share(User $actor, Release $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->memberships->allows($actor, $tenant, 'tenant.view') && $this->memberships->allows($actor, $tenant, CatalogKind::Release->capability('share')) && $this->memberships->canDelegate($actor, $tenant, CatalogKind::Release->capability('view'));
    }
}
