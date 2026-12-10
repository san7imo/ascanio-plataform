<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Documents\Queries\ReviewEvidence;
use App\Modules\IdentityAccess\Actions\ConfirmSensitiveAction;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Data\OwnershipConditions;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\CompositionAdministrationReadiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReviewCompositionAdministration
{
    public function __construct(private CompositionAdministrationReadiness $readiness, private ReviewEvidence $evidence, private ConfirmSensitiveAction $confirm, private RecordAudit $audit) {}

    public function execute(User $actor, Tenant $tenant, string $id, array $values, #[\SensitiveParameter] SensitiveProof $proof, bool $activate = false): CompositionAdministration
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values, $proof, $activate) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            Gate::forUser($actor)->authorize('viewAny', [CompositionAdministration::class, $tenant]);
            $record = CompositionAdministration::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            // Authority and maker/checker are rechecked even for an idempotent retry.
            Gate::forUser($actor)->authorize($activate ? 'operateActivation' : 'operateReview', [$record, $tenant]);
            $allowed = ['version', 'revision_id', 'payload_sha256', 'request_key', ...($activate ? [] : ['decision', 'conditions', 'justification'])];
            foreach (array_diff(array_keys($values), $allowed) as $key) {
                throw ValidationException::withMessages([$key => 'Este campo no se acepta en esta operación.']);
            }
            $data = Validator::make($values, ['version' => ['required', 'integer', 'min:1'], 'revision_id' => ['required', 'uuid'], 'payload_sha256' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'request_key' => ['required', 'uuid'], ...($activate ? [] : ['decision' => ['required', 'in:observed,confirmed'], 'conditions' => ['present', 'array', 'max:30'], 'justification' => ['required', 'string', 'min:10', 'max:4000']])])->validate();
            $revision = $this->readiness->revision($tenant, $record);
            $snapshot = $this->readiness->data($revision);
            if ((int) $data['version'] !== $record->version || strtolower($data['revision_id']) !== $revision->id || ! hash_equals($data['payload_sha256'], $revision->payload_sha256)) {
                throw ValidationException::withMessages(['version' => 'La revisión cambió. Recarga y revisa el contenido exacto.']);
            }
            if (! $activate) {
                $data['conditions'] = OwnershipConditions::decisions($data['conditions'], $snapshot['evidence_version_ids'], $snapshot['requirements'] ?? [], $data['decision'] === 'confirmed');
            }
            $requestHash = hash('sha256', OwnershipSnapshot::encode($data));
            $table = 'composition_administration_'.($activate ? 'activations' : 'reviews');
            $previous = DB::table($table)->where('tenant_id', $tenant->id)->where('actor_id', $actor->id)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                if ($previous->administration_id !== $record->id || ! hash_equals($previous->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['request_key' => 'La solicitud ya se utilizó para otro contenido.']);
                }

                return $record;
            }
            if ($record->status !== ($activate ? 'confirmed' : 'draft')) {
                throw ValidationException::withMessages(['state' => 'El estado actual no admite esta operación.']);
            }
            if ($activate || $data['decision'] === 'confirmed') {
                $this->readiness->assertComplete($actor, $tenant, $snapshot);
            } elseif (collect($data['conditions'])->contains(fn ($c) => $c['decision'] !== 'pending')) {
                $this->evidence->assertAvailable($actor, $tenant, $snapshot['evidence_version_ids']);
            }
            if ($activate) {
                $today = now()->setTimezone($tenant->timezone)->toDateString();
                if ($snapshot['valid_from'] > $today || ($snapshot['valid_until'] && $snapshot['valid_until'] < $today)) {
                    throw ValidationException::withMessages(['interval' => 'La vigencia todavía no comienza o ya terminó. Confirmar una versión futura no la activa.']);
                }
                if ($this->readiness->conflict($tenant, $record, $snapshot)) {
                    throw ValidationException::withMessages(['conflict' => 'Existe otro mandato activado sobre este interés con territorios y fechas solapados. El conflicto requiere resolución expresa.']);
                }
                $review = DB::table('composition_administration_reviews')->where('tenant_id', $tenant->id)->where('administration_id', $record->id)->where('id', $record->confirmed_review_id)->where('revision_id', $revision->id)->where('decision', 'confirmed')->sole();
                OwnershipConditions::decisions(json_decode($review->conditions, true, flags: JSON_THROW_ON_ERROR), $snapshot['evidence_version_ids'], $snapshot['requirements'] ?? [], true);
            }
            $this->confirm->execute($actor, $proof);
            $event = (string) Str::uuid7();
            $attributes = ['id' => $event, 'tenant_id' => $tenant->id, 'administration_id' => $record->id, 'revision_id' => $revision->id, 'payload_sha256' => $revision->payload_sha256, 'actor_id' => $actor->id, 'request_key' => $data['request_key'], 'request_hash' => $requestHash, 'recorded_at' => now()];
            if ($activate) {
                DB::table($table)->insert([...$attributes, 'review_id' => $record->confirmed_review_id, 'valid_from' => $snapshot['valid_from'], 'valid_until' => $snapshot['valid_until']]);
                $record->update(['status' => 'active', 'activation_id' => $event]);
            } else {
                DB::table($table)->insert([...$attributes, 'decision' => $data['decision'], 'conditions' => OwnershipSnapshot::encode($data['conditions']), 'justification' => $data['justification']]);
                if ($data['decision'] === 'confirmed') {
                    $record->update(['status' => 'confirmed', 'confirmed_review_id' => $event]);
                }
            }
            $this->audit->execute($actor, $tenant, 'composition_administration.'.($activate ? 'activated' : $data['decision']), 'composition_administration', $record->id, ['version' => $record->version, 'revision_id' => $revision->id, 'event_id' => $event, 'payload_sha256' => $revision->payload_sha256]);

            return $record->fresh();
        }, 3);
    }
}
