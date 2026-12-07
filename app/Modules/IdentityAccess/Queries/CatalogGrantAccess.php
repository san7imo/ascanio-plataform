<?php

namespace App\Modules\IdentityAccess\Queries;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use Illuminate\Database\Eloquent\Builder;

final class CatalogGrantAccess
{
    public function __construct(private CatalogSharingAuthority $authority) {}

    public function query(User $actor, CatalogKind $kind): Builder
    {
        // Recipient-bounded typed collaboration bootstrap; no client tenant input.
        return $this->authority->constrain(ResourceGrant::query(), 'resource_grants', $kind)
            ->join('users as recipient', 'recipient.id', '=', 'resource_grants.user_id')->where('recipient.id', $actor->id)
            ->where('recipient.status', 'active')->whereNotNull('recipient.email_verified_at')
            ->whereNull('resource_grants.revoked_at')->where('resource_grants.expires_at', '>', now())
            ->where(fn ($q) => $q->where('resource_grants.projection', '<>', 'editor')->orWhereExists(function ($m) {
                $m->selectRaw('1')->from('tenant_memberships as recipient_member')->whereColumn('recipient_member.tenant_id', 'resource_grants.tenant_id')
                    ->whereColumn('recipient_member.user_id', 'resource_grants.user_id')->where('recipient_member.status', 'active');
            }));
    }

    public function find(User $actor, CatalogKind $kind, string $id): ResourceGrant
    {
        return $this->query($actor, $kind)->where('resource_grants.id', $id)->firstOrFail();
    }
}
