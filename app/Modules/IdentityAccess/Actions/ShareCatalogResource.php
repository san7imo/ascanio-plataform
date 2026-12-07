<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\ResourceGrant;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\CatalogSharingAuthority;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ShareCatalogResource
{
    public function __construct(private CatalogAccess $catalog, private WorkspaceAccess $access, private ConfirmSensitiveAction $confirm, private QueueResourceInvitation $queue, private RecordAudit $audit, private CatalogSharingAuthority $authority) {}

    public function invite(User $actor, Tenant $tenant, CatalogKind $kind, string $resourceId, string $email, string $projection, int $days, #[\SensitiveParameter] SensitiveProof $proof): ResourceInvitation
    {
        return DB::transaction(function () use ($actor, $tenant, $kind, $resourceId, $email, $projection, $days, $proof) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $record = $this->catalog->listing($actor, $tenant, $kind)->findOrFail($resourceId);
            Gate::forUser($actor)->authorize('share', [$record, $tenant]);
            $email = Str::lower(trim($email));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || ! in_array($projection, ['summary', $kind->disclosure(), 'editor'], true) || $days < 1 || $days > 14) {
                throw ValidationException::withMessages(['invitation' => 'Revisa el correo, la proyección y la vigencia de uno a catorce días.']);
            }
            if ($projection === 'editor') {
                abort_unless($this->access->canDelegate($actor, $tenant, $kind->capability('update')), 403);
                $eligible = $tenant->memberships()->where('status', 'active')->whereHas('user', fn ($q) => $q->where('email', $email)->where('status', 'active')->whereNotNull('email_verified_at'))->exists();
                if (! $eligible) {
                    throw ValidationException::withMessages(['email' => 'La edición requiere un miembro activo y verificado de este espacio.']);
                }
            }
            $this->confirm->execute($actor, $proof);
            $source = $tenant->memberships()->where('user_id', $actor->id)->sole();
            $token = bin2hex(random_bytes(32));
            $invitation = ResourceInvitation::create(['tenant_id' => $tenant->id, $kind->target() => $record->id, 'purpose' => $kind->purpose(), 'recipient_email' => $email,
                'inviter_id' => $actor->id, 'source_membership_id' => $source->id, 'source_access_version' => $source->access_version,
                'capability' => $projection === 'editor' ? $kind->capability('update') : $kind->capability('view'), 'projection' => $projection,
                'expires_at' => now()->addDays($days), 'token_hash' => hash('sha256', $token)]);
            $this->audit->execute($actor, $tenant, 'resource_invitation.created', 'resource_invitation', $invitation->id, [$kind->target() => $record->id, 'projection' => $projection, 'expires_at' => $invitation->expires_at->toIso8601String()]);
            $this->queue->execute($invitation, $token);

            return $invitation;
        }, 3);
    }

    public function manage(User $actor, Tenant $tenant, CatalogKind $kind, string $resourceId, string $invitationId, bool $resend): void
    {
        DB::transaction(function () use ($actor, $tenant, $kind, $resourceId, $invitationId, $resend) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $record = $this->catalog->listing($actor, $tenant, $kind)->findOrFail($resourceId);
            Gate::forUser($actor)->authorize('share', [$record, $tenant]);
            $invitation = ResourceInvitation::query()->where('tenant_id', $tenant->id)->where($kind->target(), $record->id)->lockForUpdate()->findOrFail($invitationId);
            if ($resend) {
                abort_unless($invitation->inviter_id === $actor->id && $invitation->isAvailable(), 409);
                abort_unless($this->authority->constrain(ResourceInvitation::query(), 'resource_invitations', $kind)->where('resource_invitations.id', $invitation->id)->exists(), 403);
                $token = bin2hex(random_bytes(32));
                $invitation->update(['token_hash' => hash('sha256', $token), 'delivery_version' => $invitation->delivery_version + 1, 'delivery_status' => 'pending', 'delivery_attempts' => 0, 'last_attempt_at' => null, 'delivered_at' => null, 'failure_code' => null]);
                $this->queue->execute($invitation, $token);
                $action = 'resource_invitation.resent';
            } else {
                if ($invitation->status === 'accepted') {
                    $grant = ResourceGrant::query()->where('tenant_id', $tenant->id)->where('invitation_id', $invitation->id)->lockForUpdate()->sole();
                    if ($grant->revoked_at) {
                        return;
                    }
                    $grant->update(['revoked_at' => now()]);
                } elseif ($invitation->status === 'pending') {
                    $invitation->update(['status' => 'revoked']);
                } else {
                    return;
                }
                $action = 'resource_invitation.revoked';
            }
            $this->audit->execute($actor, $tenant, $action, 'resource_invitation', $invitation->id, [$kind->target() => $record->id]);
        }, 3);
    }
}
