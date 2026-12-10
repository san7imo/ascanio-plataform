<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Models\TenantParty;
use App\Modules\Rights\Data\AdministrationInput;
use App\Modules\Rights\Data\AdministrationScope;
use App\Modules\Rights\Data\OwnershipConditions;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\AdministrationSourceQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveCompositionAdministration
{
    public function __construct(private RecordAudit $audit, private AdministrationSourceQueries $sources, private EvidenceVersionQueries $documents) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values, ?string $correctionId = null): CompositionAdministration
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values, $correctionId) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            Gate::forUser($actor)->authorize('viewAny', [CompositionAdministration::class, $tenant]);
            $record = $id ? CompositionAdministration::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [CompositionAdministration::class, $tenant]);
            $data = AdministrationInput::validate($actor, $tenant, $record, $values);
            if ($record && $record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'El borrador cambió. Recarga antes de guardar.']);
            }
            $previous = $record ? DB::table('composition_administration_revisions')->where('tenant_id', $tenant->id)->where('administration_id', $record->id)->where('version', $record->version)->sole() : null;
            $correction = $correctionId ? CompositionAdministration::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($correctionId) : null;
            if ($correction) {
                Gate::forUser($actor)->authorize('view', [$correction, $tenant]);
                abort_unless(! $record && $correction->status !== 'draft' && $correction->source_revision_id === ($data['source_revision_id'] ?? null) && $correction->mandant_party_id === ($data['mandant_party_id'] ?? null), 422);
                $previous = DB::table('composition_administration_revisions')->where('tenant_id', $tenant->id)->where('administration_id', $correction->id)->where('version', $correction->version)->sole();
            }
            $old = $previous ? json_decode($previous->snapshot, true, flags: JSON_THROW_ON_ERROR) : [];
            $origin = $this->sources->selected($actor, $tenant, $record?->source_revision_id ?? $data['source_revision_id'], $record?->mandant_party_id ?? $data['mandant_party_id']);
            $source = $origin['source'];
            AdministrationScope::validate($data, $source);
            $administrator = null;
            if ($data['administrator_party_id']) {
                $party = TenantParty::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($data['administrator_party_id']);
                $captured = ($old['administrator']['tenant_party_id'] ?? null) === $party->id ? $old['administrator'] : null;
                $administrator = $captured ?? ['tenant_party_id' => $party->id, 'name' => $party->display_name, 'party_version' => $party->version];
            }
            $existing = $old['evidence_version_ids'] ?? [];
            $evidence = array_key_exists('evidence_version_ids', $data) ? $this->documents->validate($actor, $tenant, $data['evidence_version_ids'], $existing) : $existing;
            $requirements = OwnershipConditions::requirements($data['requirements'] ?? ($old['requirements'] ?? []), $evidence);
            if (! $record) {
                $record = CompositionAdministration::create(['tenant_id' => $tenant->id, 'work_id' => $origin['work_id'], 'work_title' => $origin['work_title'],
                    'source_ownership_id' => $source['ownership_id'], 'source_revision_id' => $source['revision_id'], 'source_activation_id' => $source['activation_id'],
                    'mandant_party_id' => $source['mandant_party_id'], 'mandant_name' => $source['mandant_name'], 'mandant_version' => $source['mandant_version'],
                    'source_percentage' => $source['percentage'], 'source_administration_id' => $correction?->id, 'correction_revision_id' => $correction ? $previous->id : null, 'created_by' => $actor->id, 'version' => 1]);
            } else {
                $record->update(['version' => $record->version + 1]);
            }
            $snapshot = ['profile' => $record->profile, 'base' => 'ownership_interest', 'base_percentage' => $record->source_percentage,
                'work_id' => $record->work_id, 'work_title' => $record->work_title, 'source' => $source, 'administrator' => $administrator, 'percentage' => $data['percentage'],
                ...array_intersect_key($data, array_flip(['territory_mode', 'country_codes', 'valid_from', 'end_mode', 'valid_until', 'source_note'])),
                'evidence_version_ids' => $evidence, 'requirements' => $requirements];
            $json = OwnershipSnapshot::encode($snapshot);
            $revision = (string) Str::uuid();
            DB::table('composition_administration_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'administration_id' => $record->id, 'version' => $record->version,
                'administrator_party_id' => $administrator['tenant_party_id'] ?? null, 'administrator_name' => $administrator['name'] ?? null, 'administrator_version' => $administrator['party_version'] ?? null,
                'percentage' => $data['percentage'], 'snapshot' => $json, 'payload_sha256' => hash('sha256', $json), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            foreach ($data['country_codes'] as $code) {
                DB::table('composition_administration_countries')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, 'country_code' => $code]);
            }
            foreach ($evidence as $version) {
                DB::table('composition_administration_evidence')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, 'document_version_id' => $version]);
            }
            foreach ($requirements as $requirement) {
                DB::table('composition_administration_requirements')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, ...$requirement]);
            }
            $this->audit->execute($actor, $tenant, 'composition_administration.'.($id ? 'updated' : 'created'), 'composition_administration', $record->id, ['version' => $record->version, 'revision_id' => $revision, 'payload_sha256' => hash('sha256', $json)]);

            return $record->fresh();
        }, 3);
    }
}
