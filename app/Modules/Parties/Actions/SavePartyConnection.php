<?php

namespace App\Modules\Parties\Actions;

use App\Models\User;
use App\Modules\Catalog\Queries\CatalogReferenceQueries;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Data\ConnectionInput;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SavePartyConnection
{
    public function __construct(private RecordAudit $audit, private CatalogReferenceQueries $references, private EvidenceVersionQueries $documents) {}

    public function execute(User $actor, Tenant $tenant, ConnectionKind $kind, ?string $id, array $values): Model
    {
        return DB::transaction(function () use ($actor, $tenant, $kind, $id, $values) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $model = $kind->model();
            Gate::forUser($actor)->authorize('viewAny', [$model, $tenant, $kind]);
            $record = $id ? $model::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant, $kind] : [$model, $tenant, $kind]);
            $values = ConnectionInput::validate($actor, $tenant, $kind, $record, $values);
            if ($record && $record->version !== (int) $values['version']) {
                throw ValidationException::withMessages(['version' => 'El registro cambió. Recarga y revisa la versión actual antes de guardar.']);
            }
            $attributes = array_intersect_key($values, array_flip($kind->attributes()));
            $endpoints = $kind === ConnectionKind::Relationship ? ['representative_id' => 'representative_name', 'represented_id' => 'represented_name'] : ['tenant_party_id' => 'party_name', 'organization_id' => 'organization_name'];
            $parties = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_map(fn ($fk) => $values[$fk], array_keys($endpoints)))->orderBy('id')->lockForUpdate()->get(['id', 'kind', 'display_name'])->keyBy('id');
            foreach ($endpoints as $fk => $name) {
                $party = $parties->get($values[$fk]);
                abort_unless($party, 422);
                $attributes[$name] = $record && $record->{$fk} === $party->id ? $record->{$name} : $party->display_name;
            }
            if ($kind === ConnectionKind::Affiliation && $parties->get($values['organization_id'])->kind !== 'organization') {
                throw ValidationException::withMessages(['organization_id' => 'Elige una organización local declarada.']);
            }
            if ($kind === ConnectionKind::Relationship && array_key_exists('scope_kind', $values)) {
                $attributes['scope_label'] = null;
                foreach (CatalogReferenceQueries::TARGETS as [$fk]) {
                    $attributes[$fk] = null;
                }
                if ($values['scope_kind'] !== 'party') {
                    [$fk] = CatalogReferenceQueries::TARGETS[$values['scope_kind']];
                    $target = $values[$fk];
                    $label = $this->references->selected($actor, $tenant, $values['scope_kind'], $target);
                    $attributes[$fk] = $target;
                    $attributes['scope_label'] = $record && $record->scope_kind === $values['scope_kind'] && $record->{$fk} === $target ? $record->scope_label : $label;
                }
            }
            $existing = [];
            if ($record) {
                $previous = DB::table($kind->revisions())->where('tenant_id', $tenant->id)->where($kind->foreign(), $record->id)->where('version', $record->version)->value('id');
                abort_unless($previous, 409);
                $existing = DB::table($kind->evidence())->where('tenant_id', $tenant->id)->where('revision_id', $previous)->orderBy('document_version_id')->pluck('document_version_id')->all();
            }
            $evidence = array_key_exists('evidence_version_ids', $values) ? $this->documents->validate($actor, $tenant, $values['evidence_version_ids'], $existing) : $existing;
            if ($record) {
                $record->fill([...$attributes, 'version' => $record->version + 1])->save();
            } else {
                $record = $model::create([...$attributes, 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'version' => 1]);
            }
            $revision = (string) Str::uuid();
            DB::table($kind->revisions())->insert(['id' => $revision, 'tenant_id' => $tenant->id, $kind->foreign() => $record->id, 'version' => $record->version, 'snapshot' => json_encode([...$record->only([...$kind->attributes(), 'status']), 'evidence_version_ids' => $evidence], JSON_THROW_ON_ERROR), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            foreach ($evidence as $version) {
                DB::table($kind->evidence())->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, 'document_version_id' => $version]);
            }
            $this->audit->execute($actor, $tenant, 'party_'.$kind->value.($id ? '.updated' : '.created'), 'party_'.$kind->value, $record->id, ['version' => $record->version, 'revision_id' => $revision]);

            return $record->fresh();
        }, 3);
    }
}
