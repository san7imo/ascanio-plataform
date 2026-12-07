<?php

namespace App\Modules\IdentityAccess\Queries;

use App\Models\User;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use Illuminate\Database\Eloquent\Builder;

final class WorkGrantAccess
{
    public function __construct(private WorkSharingAuthority $authority) {}

    public function query(User $actor): Builder
    {
        // Deliberate recipient-bounded bootstrap, independent of workspace membership.
        return $this->authority->constrain(ResourceGrant::query(), 'resource_grants')
            ->join('users as recipient', 'recipient.id', '=', 'resource_grants.user_id')
            ->where('recipient.id', $actor->id)->where('recipient.status', 'active')->whereNotNull('recipient.email_verified_at')
            ->whereNull('resource_grants.revoked_at')->where('resource_grants.expires_at', '>', now())
            ->where(fn ($q) => $q->where('resource_grants.projection', '<>', 'editor')->orWhereExists(function ($member) {
                $member->selectRaw('1')->from('tenant_memberships as recipient_member')->whereColumn('recipient_member.tenant_id', 'resource_grants.tenant_id')
                    ->whereColumn('recipient_member.user_id', 'resource_grants.user_id')->where('recipient_member.status', 'active');
            }));
    }

    public function find(User $actor, string $id): ResourceGrant
    {
        return $this->query($actor)->where('resource_grants.id', $id)->firstOrFail();
    }
}
