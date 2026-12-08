<?php

namespace App\Modules\Parties\Policies;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Parties\Data\ConnectionKind;
use Illuminate\Database\Eloquent\Model;

final class PartyConnectionPolicy
{
    public function __construct(private WorkspaceAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant, ConnectionKind $kind): bool
    {
        return $this->access->allows($actor, $tenant, 'tenant.view') && $this->access->allows($actor, $tenant, 'parties.view') && $this->access->allows($actor, $tenant, 'parties.view_private') && $this->access->allows($actor, $tenant, $kind->capability('view'));
    }

    public function view(User $actor, Model $record, Tenant $tenant, ConnectionKind $kind): bool
    {
        return is_a($record, $kind->model()) && $record->tenant_id === $tenant->id && $this->viewAny($actor, $tenant, $kind);
    }

    public function create(User $actor, Tenant $tenant, ConnectionKind $kind): bool
    {
        return $this->viewAny($actor, $tenant, $kind) && $this->access->allows($actor, $tenant, $kind->capability('create'));
    }

    public function update(User $actor, Model $record, Tenant $tenant, ConnectionKind $kind): bool
    {
        return $this->view($actor, $record, $tenant, $kind) && $this->access->allows($actor, $tenant, $kind->capability('update'));
    }
}
