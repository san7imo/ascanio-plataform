<?php

namespace App\Modules\Rights\Actions;

use App\Models\User;
use App\Modules\Catalog\Queries\CatalogReferenceQueries;
use App\Modules\Documents\Queries\EvidenceVersionQueries;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Models\TenantParty;
use App\Modules\Rights\Data\MasterOwnershipInput;
use App\Modules\Rights\Data\OwnershipConditions;
use App\Modules\Rights\Data\OwnershipSnapshot;
use App\Modules\Rights\Models\MasterOwnership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveMasterOwnership
{
    public function __construct(private RecordAudit $audit, private CatalogReferenceQueries $catalog, private EvidenceVersionQueries $documents) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values, ?string $sourceId = null): MasterOwnership
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values, $sourceId) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            Gate::forUser($actor)->authorize('viewAny', [MasterOwnership::class, $tenant]);
            $record = $id ? MasterOwnership::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [MasterOwnership::class, $tenant]);
            $data = MasterOwnershipInput::validate($actor, $tenant, $record, $values);
            if ($record && $record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'El borrador cambió. Recarga y revisa su contenido antes de guardar.']);
            }
            $previous = $record ? DB::table('master_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $record->id)->where('version', $record->version)->sole() : null;
            $source = $sourceId ? MasterOwnership::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($sourceId) : null;
            if ($source) {
                Gate::forUser($actor)->authorize('view', [$source, $tenant]);
                abort_unless(! $record && $source->status !== 'draft' && $source->recording_id === ($data['recording_id'] ?? null), 422);
                $previous = DB::table('master_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $source->id)->where('version', $source->version)->sole();
            }
            $old = $previous ? json_decode($previous->snapshot, true, flags: JSON_THROW_ON_ERROR) : [];
            $parties = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($data['holders'], 'tenant_party_id'))->orderBy('id')->lockForUpdate()->get(['id', 'display_name', 'version'])->keyBy('id');
            $oldHolders = collect($old['holders'] ?? [])->keyBy('tenant_party_id');
            $holders = [];
            foreach ($data['holders'] as $holder) {
                $party = $parties->get($holder['tenant_party_id']);
                abort_unless($party, 422);
                $captured = $oldHolders->get($party->id);
                $holders[] = [...$holder, 'party_name' => $captured['party_name'] ?? $party->display_name, 'party_version' => $captured['party_version'] ?? $party->version];
            }
            $existing = $old['evidence_version_ids'] ?? [];
            $evidence = array_key_exists('evidence_version_ids', $data) ? $this->documents->validate($actor, $tenant, $data['evidence_version_ids'], $existing) : $existing;
            $requirements = OwnershipConditions::requirements($data['requirements'] ?? ($old['requirements'] ?? []), $evidence);
            if (! $record) {
                $recording = $source ? ['title' => $source->recording_title, 'version' => $source->recording_version] : $this->catalog->ownershipRecording($actor, $tenant, $data['recording_id']);
                $record = MasterOwnership::create(['tenant_id' => $tenant->id, 'recording_id' => $data['recording_id'], 'recording_title' => $recording['title'], 'recording_version' => $recording['version'], 'created_by' => $actor->id, 'version' => 1, 'source_ownership_id' => $source?->id, 'source_revision_id' => $source ? $previous->id : null]);
            } else {
                $record->update(['version' => $record->version + 1]);
            }
            $snapshot = ['profile' => $record->profile, 'base' => 'whole_master', 'base_percentage' => '100.000000', 'recording_id' => $record->recording_id, 'recording_title' => $record->recording_title, 'recording_version' => $record->recording_version, 'territory_mode' => $data['territory_mode'], 'country_codes' => $data['country_codes'], 'valid_from' => $data['valid_from'], 'end_mode' => $data['end_mode'], 'valid_until' => $data['valid_until'], 'source_note' => $data['source_note'], 'holders' => $holders, 'evidence_version_ids' => $evidence, 'requirements' => $requirements];
            $json = OwnershipSnapshot::encode($snapshot);
            $revision = (string) Str::uuid();
            DB::table('master_ownership_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'ownership_id' => $record->id, 'version' => $record->version, 'snapshot' => $json, 'payload_sha256' => hash('sha256', $json), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            foreach ($holders as $holder) {
                DB::table('master_ownership_holders')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, ...$holder]);
            }
            foreach ($data['country_codes'] as $code) {
                DB::table('master_ownership_countries')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, 'country_code' => $code]);
            }
            foreach ($evidence as $version) {
                DB::table('master_ownership_evidence')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, 'document_version_id' => $version]);
            }
            foreach ($requirements as $requirement) {
                DB::table('master_ownership_requirements')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'revision_id' => $revision, ...$requirement]);
            }
            $this->audit->execute($actor, $tenant, 'master_ownership.'.($id ? 'updated' : 'created'), 'master_ownership', $record->id, ['version' => $record->version, 'revision_id' => $revision, 'payload_sha256' => hash('sha256', $json)]);

            return $record->fresh();
        }, 3);
    }
}
