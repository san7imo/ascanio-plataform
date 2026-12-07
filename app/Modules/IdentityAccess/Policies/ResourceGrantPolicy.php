<?php

namespace App\Modules\IdentityAccess\Policies;

use App\Models\User;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use App\Modules\IdentityAccess\Queries\DocumentGrantAccess;
use App\Modules\IdentityAccess\Queries\WorkGrantAccess;

class ResourceGrantPolicy
{
    public function __construct(private DocumentGrantAccess $access, private WorkGrantAccess $works) {}

    public function view(User $actor, ResourceGrant $grant): bool
    {
        $query = $grant->work_id ? $this->works->query($actor) : $this->access->query($actor);

        return $query->where('resource_grants.id', $grant->id)->where('resource_grants.tenant_id', $grant->tenant_id)->exists();
    }

    public function download(User $actor, ResourceGrant $grant): bool
    {
        return $this->access->query($actor)->where('resource_grants.id', $grant->id)->where('resource_grants.tenant_id', $grant->tenant_id)
            ->where('resource_grants.capability', 'documents.download')->where('resource_grants.projection', 'file')->exists();
    }
}
