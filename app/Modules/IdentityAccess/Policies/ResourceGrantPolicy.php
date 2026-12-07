<?php

namespace App\Modules\IdentityAccess\Policies;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use App\Modules\IdentityAccess\Queries\CatalogGrantAccess;
use App\Modules\IdentityAccess\Queries\DocumentGrantAccess;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;

class ResourceGrantPolicy
{
    public function __construct(private DocumentGrantAccess $access, private WorkGrantAccess $works, private CatalogGrantAccess $catalog) {}

    public function view(User $actor, ResourceGrant $grant): bool
    {
        foreach (CatalogKind::cases() as $kind) {
            if ($grant->{$kind->target()}) {
                return $this->catalog->query($actor, $kind)->where('resource_grants.id', $grant->id)->where('resource_grants.tenant_id', $grant->tenant_id)->exists();
            }
        }
        $query = $grant->work_id ? $this->works->query($actor) : $this->access->query($actor);

        return $query->where('resource_grants.id', $grant->id)->where('resource_grants.tenant_id', $grant->tenant_id)->exists();
    }

    public function download(User $actor, ResourceGrant $grant): bool
    {
        return $this->access->query($actor)->where('resource_grants.id', $grant->id)->where('resource_grants.tenant_id', $grant->tenant_id)
            ->where('resource_grants.capability', 'documents.download')->where('resource_grants.projection', 'file')->exists();
    }
}
