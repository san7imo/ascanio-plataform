<?php

namespace App\Modules\Catalog\Policies;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;

class ArtistProfilePolicy
{
    public function __construct(private WorkspaceAccess $memberships, private CatalogAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, 'tenant.view') && ($this->memberships->allows($actor, $tenant, CatalogKind::ArtistProfile->capability('view')) || $this->access->listing($actor, $tenant, CatalogKind::ArtistProfile)->exists());
    }

    public function view(User $actor, ArtistProfile $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->access->listing($actor, $tenant, CatalogKind::ArtistProfile)->whereKey($record->id)->exists();
    }

    public function create(User $actor, Tenant $tenant): bool
    {
        return $this->memberships->allows($actor, $tenant, CatalogKind::ArtistProfile->capability('view')) && $this->memberships->allows($actor, $tenant, CatalogKind::ArtistProfile->capability('create'));
    }

    public function update(User $actor, ArtistProfile $record, Tenant $tenant): bool
    {
        return $this->access->canUpdate($actor, $tenant, CatalogKind::ArtistProfile, $record);
    }

    public function share(User $actor, ArtistProfile $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->memberships->allows($actor, $tenant, 'tenant.view') && $this->memberships->allows($actor, $tenant, CatalogKind::ArtistProfile->capability('share')) && $this->memberships->canDelegate($actor, $tenant, CatalogKind::ArtistProfile->capability('view'));
    }
}
