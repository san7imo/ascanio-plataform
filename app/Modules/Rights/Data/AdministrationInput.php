<?php

namespace App\Modules\Rights\Data;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AdministrationInput
{
    public static function validate(User $actor, Tenant $tenant, ?CompositionAdministration $record, array $values): array
    {
        $allowed = ['source_revision_id', 'mandant_party_id', 'version', 'administrator_party_id', 'percentage', 'territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note', 'evidence_version_ids', 'requirements'];
        // Do not accept authority, fixed profile/base, captured names or lifecycle state from a client.
        foreach (array_diff(array_keys($values), $allowed) as $key) {
            if (! in_array($key, ['_token', '_method'], true)) {
                throw ValidationException::withMessages([$key => 'Este campo no se puede establecer desde el formulario.']);
            }
        }
        foreach (['source_revision_id', 'mandant_party_id', 'administrator_party_id'] as $key) {
            if (is_string($values[$key] ?? null)) {
                $values[$key] = strtolower($values[$key]);
            }
        }
        $canDocuments = app(EvidenceVersionQueries::class)->allows($actor, $tenant);
        $data = Validator::make($values, [
            'source_revision_id' => $record ? ['prohibited'] : ['required', 'uuid', Rule::exists('composition_ownership_revisions', 'id')->where('tenant_id', $tenant->id)],
            'mandant_party_id' => $record ? ['prohibited'] : ['required', 'uuid', Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id)],
            'version' => $record ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'administrator_party_id' => ['present', 'nullable', 'uuid', Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id)],
            'percentage' => ['present', 'nullable', 'string'],
            'territory_mode' => ['required', 'in:unspecified,worldwide,countries'],
            'country_codes' => ['present', 'array', 'max:248'],
            'country_codes.*' => ['required', 'string', 'size:2', 'distinct:strict', Rule::exists('ownership_territory_codes', 'code')],
            'valid_from' => ['present', 'nullable', 'date_format:Y-m-d'],
            'end_mode' => ['required', 'in:unspecified,date,open'],
            'valid_until' => ['present', 'nullable', 'date_format:Y-m-d'],
            'source_note' => ['present', 'nullable', 'string', 'max:4000'],
            'evidence_version_ids' => $canDocuments ? ['sometimes', 'array', 'max:10'] : ['prohibited'],
            'requirements' => $canDocuments ? ['sometimes', 'array', 'max:30'] : ['prohibited'],
            'evidence_version_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ])->validate();
        if (($data['territory_mode'] === 'countries') !== (count($data['country_codes']) > 0)) {
            throw ValidationException::withMessages(['country_codes' => 'Elige al menos un país o área solo cuando el alcance sea por países.']);
        }
        if (($data['end_mode'] === 'date') !== ($data['valid_until'] !== null)) {
            throw ValidationException::withMessages(['valid_until' => 'Indica una fecha de fin solo cuando elijas fin en fecha.']);
        }
        if ($data['valid_from'] && $data['valid_until'] && $data['valid_until'] < $data['valid_from']) {
            throw ValidationException::withMessages(['valid_until' => 'La fecha de fin no puede preceder al inicio.']);
        }
        if ($data['percentage'] !== null) {
            try {
                $data['percentage'] = OwnershipPercentage::from($data['percentage'])->decimal();
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['percentage' => $e->getMessage()]);
            }
        }
        sort($data['country_codes'], SORT_STRING);
        $data['source_note'] = $data['source_note'] !== null ? trim($data['source_note']) : null;
        if (! $canDocuments) {
            unset($data['evidence_version_ids'], $data['requirements']);
        }

        return $data;
    }
}
