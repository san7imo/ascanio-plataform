<?php

namespace App\Modules\Rights\Policies;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Support\Facades\DB;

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

    private function distinct(User $actor, CompositionAdministration $record): bool
    {
        return ! DB::table('composition_administration_revisions')->where('tenant_id', $record->tenant_id)->where('administration_id', $record->id)->where('recorded_by', $actor->id)->exists();
    }

    public function operateReview(User $actor, CompositionAdministration $record, Tenant $tenant): bool
    {
        return $this->view($actor, $record, $tenant) && $this->distinct($actor, $record) && $this->access->allows($actor, $tenant, 'rights.composition_administration.confirm') && $this->access->allows($actor, $tenant, 'documents.view') && $this->access->allows($actor, $tenant, 'documents.download');
    }

    public function operateActivation(User $actor, CompositionAdministration $record, Tenant $tenant): bool
    {
        return $this->view($actor, $record, $tenant) && $this->distinct($actor, $record) && $this->access->allows($actor, $tenant, 'rights.composition_administration.activate') && $this->access->allows($actor, $tenant, 'documents.view') && $this->access->allows($actor, $tenant, 'documents.download');
    }
}
