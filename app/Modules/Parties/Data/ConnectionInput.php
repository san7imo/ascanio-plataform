<?php

namespace App\Modules\Parties\Data;

use App\Models\User;
use App\Modules\Catalog\Queries\CatalogReferenceQueries;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ConnectionInput
{
    public static function fields(ConnectionKind $kind): array
    {
        return ['valid_from', 'valid_until', 'territory', 'source_note', 'version', 'evidence_version_ids', ...($kind === ConnectionKind::Relationship
            ? ['representative_id', 'represented_id', 'relationship_type', 'authority', 'scope_kind', 'work_id', 'recording_id', 'artist_profile_id', 'release_id']
            : ['tenant_party_id', 'organization_id', 'affiliation_type', 'membership_reference', 'rights_scope'])];
    }

    public static function validate(User $actor, Tenant $tenant, ConnectionKind $kind, ?Model $record, array $values): array
    {
        foreach (['representative_id', 'represented_id', 'tenant_party_id', 'organization_id', 'work_id', 'recording_id', 'artist_profile_id', 'release_id'] as $key) {
            if (is_string($values[$key] ?? null)) {
                $values[$key] = strtolower(trim($values[$key]));
            }
        }
        $references = app(CatalogReferenceQueries::class);
        $documents = app(EvidenceVersionQueries::class);
        $rules = ['valid_from' => ['nullable', 'date_format:Y-m-d'], 'valid_until' => ['nullable', 'date_format:Y-m-d'], 'territory' => ['nullable', 'string', 'max:500'], 'source_note' => ['nullable', 'string', 'max:2000'],
            'version' => $record ? ['required', 'integer', 'min:1'] : ['prohibited'], 'evidence_version_ids' => $documents->allows($actor, $tenant) ? ['sometimes', 'array', 'max:10'] : ['prohibited'],
            'evidence_version_ids.*' => $documents->allows($actor, $tenant) ? ['required', 'uuid', 'distinct:strict'] : ['prohibited']];
        if (! empty($values['valid_from'])) {
            $rules['valid_until'][] = 'after_or_equal:valid_from';
        }
        foreach (['tenant_id', 'created_by', 'user_id', 'owner_id', 'party_id', 'status', 'verification_status', 'verified_at', 'shares', 'connection_kind', 'scope_label', 'representative_name', 'represented_name', 'party_name', 'organization_name'] as $key) {
            $rules[$key] = ['prohibited'];
        }
        $party = Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id);
        if ($kind === ConnectionKind::Affiliation) {
            $rules += ['tenant_party_id' => ['required', 'uuid', $party], 'organization_id' => ['required', 'uuid', 'different:tenant_party_id', Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id)->where('kind', 'organization')],
                'affiliation_type' => ['required', 'in:collecting_society,publisher,professional_association,other'], 'membership_reference' => ['nullable', 'string', 'max:100'], 'rights_scope' => ['nullable', 'string', 'max:500']];
        } else {
            $rules += ['representative_id' => ['required', 'uuid', $party], 'represented_id' => ['required', 'uuid', 'different:representative_id', $party], 'relationship_type' => ['required', 'in:management,representation,agency,other'], 'authority' => ['nullable', 'string', 'max:2000']];
            $canChange = ! $record || $references->allows($actor, $tenant, $record->scope_kind);
            $changes = array_intersect_key($values, array_flip(['scope_kind', 'work_id', 'recording_id', 'artist_profile_id', 'release_id']));
            $desired = $values['scope_kind'] ?? $record?->scope_kind;
            $rules['scope_kind'] = $canChange ? ($record ? ['sometimes', 'required', 'in:party,work,recording,artist_profile,release'] : ['required', 'in:party,work,recording,artist_profile,release']) : ['prohibited'];
            foreach (CatalogReferenceQueries::TARGETS as $scope => [$fk]) {
                $rules[$fk] = $canChange && (array_key_exists('scope_kind', $values) || ! $record) && $desired === $scope && $references->allows($actor, $tenant, $scope) ? ['required', 'uuid'] : ['prohibited'];
            }
            if ($canChange && $changes && ! array_key_exists('scope_kind', $values)) {
                throw ValidationException::withMessages(['scope_kind' => 'Indica el alcance junto con su referencia.']);
            }
            if ($canChange && is_string($desired) && $desired !== 'party' && isset($values['scope_kind']) && ! $references->allows($actor, $tenant, $desired)) {
                abort(403);
            }
        }
        $result = Validator::make($values, $rules)->validate();
        $result = array_intersect_key($result, array_flip(self::fields($kind)));
        foreach (['territory', 'source_note', 'authority', 'membership_reference', 'rights_scope'] as $field) {
            if (array_key_exists($field, $result)) {
                $result[$field] = isset($result[$field]) ? trim($result[$field]) : null;
            }
        }
        if (! $documents->allows($actor, $tenant)) {
            unset($result['evidence_version_ids']);
        }
        if ($kind === ConnectionKind::Relationship && $record && ! $references->allows($actor, $tenant, $record->scope_kind)) {
            foreach (['scope_kind', 'work_id', 'recording_id', 'artist_profile_id', 'release_id'] as $key) {
                unset($result[$key]);
            }
        }

        return $result;
    }
}
