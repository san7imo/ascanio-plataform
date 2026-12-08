<?php

namespace App\Modules\Rights\Policies;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Rights\Models\CompositionAdministration;

final class CompositionAdministrationPolicy
{
    public function __construct(private WorkspaceAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor, $tenant, 'tenant.view')
            && $this->access->allows($actor, $tenant, 'catalog.work.view')
            && $this->access->allows($actor, $tenant, 'rights.composition.view')
            && $this->access->allows($actor, $tenant, 'rights.composition_administration.view');
    }

    public function view(User $actor, CompositionAdministration $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->viewAny($actor, $tenant);
    }

    public function create(User $actor, Tenant $tenant): bool
    {
        return $this->viewAny($actor, $tenant) && $this->access->allows($actor, $tenant, 'parties.view') && $this->access->allows($actor, $tenant, 'rights.composition_administration.create');
    }

    public function update(User $actor, CompositionAdministration $record, Tenant $tenant): bool
    {
        return $record->status === 'draft' && $this->view($actor, $record, $tenant) && $this->access->allows($actor, $tenant, 'parties.view') && $this->access->allows($actor, $tenant, 'rights.composition_administration.update');
    }
}
