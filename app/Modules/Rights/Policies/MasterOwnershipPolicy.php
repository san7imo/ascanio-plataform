<?php

namespace App\Modules\Rights\Policies;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Support\Facades\DB;

final class MasterOwnershipPolicy
{
    public function __construct(private WorkspaceAccess $access) {}

    public function viewAny(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor, $tenant, 'tenant.view')
            && $this->access->allows($actor, $tenant, 'catalog.recording.view')
            && $this->access->allows($actor, $tenant, 'rights.master.view');
    }

    public function view(User $actor, MasterOwnership $record, Tenant $tenant): bool
    {
        return $record->tenant_id === $tenant->id && $this->viewAny($actor, $tenant);
    }

    public function create(User $actor, Tenant $tenant): bool
    {
        return $this->viewAny($actor, $tenant) && $this->access->allows($actor, $tenant, 'parties.view') && $this->access->allows($actor, $tenant, 'rights.master.create');
    }

    public function update(User $actor, MasterOwnership $record, Tenant $tenant): bool
    {
        return $record->status === 'draft' && $this->view($actor, $record, $tenant) && $this->access->allows($actor, $tenant, 'parties.view') && $this->access->allows($actor, $tenant, 'rights.master.update');
    }

    private function distinct(User $actor, MasterOwnership $record): bool
    {
        return ! DB::table('master_ownership_revisions')->where('tenant_id', $record->tenant_id)->where('ownership_id', $record->id)->where('recorded_by', $actor->id)->exists();
    }

    public function operateReview(User $actor, MasterOwnership $record, Tenant $tenant): bool
    {
        return $this->view($actor, $record, $tenant) && $this->distinct($actor, $record) && $this->access->allows($actor, $tenant, 'rights.master.confirm') && $this->access->allows($actor, $tenant, 'documents.view') && $this->access->allows($actor, $tenant, 'documents.download');
    }

    public function operateActivation(User $actor, MasterOwnership $record, Tenant $tenant): bool
    {
        return $this->view($actor, $record, $tenant) && $this->distinct($actor, $record) && $this->access->allows($actor, $tenant, 'rights.master.activate') && $this->access->allows($actor, $tenant, 'documents.view') && $this->access->allows($actor, $tenant, 'documents.download');
    }
}
