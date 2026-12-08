<?php

namespace App\Modules\Rights\Data;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class MasterOwnershipInput
{
    public static function validate(User $actor, Tenant $tenant, ?MasterOwnership $record, array $values): array
    {
        $allowed = ['recording_id', 'version', 'holders', 'territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note', 'evidence_version_ids', 'requirements'];
        // Do not accept authority, fixed profile/base, captured names or lifecycle state from a client.
        foreach (array_diff(array_keys($values), $allowed) as $key) {
            if (! in_array($key, ['_token', '_method'], true)) {
                throw ValidationException::withMessages([$key => 'Este campo no se puede establecer desde el formulario.']);
            }
        }
        if (is_string($values['recording_id'] ?? null)) {
            $values['recording_id'] = strtolower($values['recording_id']);
        }
        foreach ((is_array($values['holders'] ?? null) ? $values['holders'] : []) as $i => $holder) {
            if (is_array($holder) && is_string($holder['tenant_party_id'] ?? null)) {
                $values['holders'][$i]['tenant_party_id'] = strtolower($holder['tenant_party_id']);
            }
        }
        $canDocuments = app(EvidenceVersionQueries::class)->allows($actor, $tenant);
        $data = Validator::make($values, [
            'recording_id' => $record ? ['prohibited'] : ['required', 'uuid', Rule::exists('recordings', 'id')->where('tenant_id', $tenant->id)],
            'version' => $record ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'holders' => ['present', 'array', 'max:100'],
            'holders.*' => ['array:tenant_party_id,percentage'],
            'holders.*.tenant_party_id' => ['required', 'uuid', 'distinct:strict', Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id)],
            'holders.*.percentage' => ['present', 'nullable', 'string'],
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
        foreach ($data['holders'] as $i => &$holder) {
            if ($holder['percentage'] !== null) {
                try {
                    $holder['percentage'] = OwnershipPercentage::from($holder['percentage'])->decimal();
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(["holders.{$i}.percentage" => $e->getMessage()]);
                }
            }
        }
        unset($holder);
        sort($data['country_codes'], SORT_STRING);
        usort($data['holders'], fn ($a, $b) => strcmp($a['tenant_party_id'], $b['tenant_party_id']));
        $data['source_note'] = $data['source_note'] !== null ? trim($data['source_note']) : null;
        if (! $canDocuments) {
            unset($data['evidence_version_ids'], $data['requirements']);
        }

        return $data;
    }
}
