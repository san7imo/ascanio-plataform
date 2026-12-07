<?php

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogInput;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Models\Recording;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveRecording
{
    public function __construct(private CatalogAccess $access, private RecordAudit $audit) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values): Recording
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $record = $id ? $this->access->listing($actor, $tenant, CatalogKind::Recording)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [Recording::class, $tenant]);
            $values = CatalogInput::validate($actor, $tenant, CatalogKind::Recording, $record, $values);
            if ($record && $record->version !== (int) $values['version']) {
                throw ValidationException::withMessages(['version' => 'La grabación cambió. Recarga antes de guardar.']);
            }
            $parties = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($values['contributors'], 'tenant_party_id'))->orderBy('id')->lockForUpdate()->get(['id', 'display_name'])->keyBy('id');
            $profiles = ArtistProfile::query()->where('tenant_id', $tenant->id)->whereIn('id', array_filter(array_column($values['contributors'], 'artist_profile_id')))->orderBy('id')->lockForUpdate()->get(['id', 'name'])->keyBy('id');
            $roles = DB::table('contributor_roles')->where('context', 'recording')->pluck('id', 'code');
            $oldCredits = $record ? DB::table('recording_contributors')->where('tenant_id', $tenant->id)->where('recording_id', $record->id)->get()->keyBy(fn ($c) => $c->tenant_party_id.':'.$c->contributor_role_id) : collect();
            $attributes = array_intersect_key($values, array_flip(['title', 'version_name', 'duration_ms', 'isrc', 'explicit']));
            if ($record) {
                $record->fill([...$attributes, 'version' => $record->version + 1])->save();
            } else {
                $record = Recording::create([...$attributes, 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'version' => 1]);
            }
            if (array_key_exists('work_ids', $values)) {
                DB::table('recording_works')->where('tenant_id', $tenant->id)->where('recording_id', $record->id)->delete();
                foreach ($values['work_ids'] as $workId) {
                    DB::table('recording_works')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'recording_id' => $record->id, 'work_id' => $workId]);
                }
            }
            DB::table('recording_contributors')->where('tenant_id', $tenant->id)->where('recording_id', $record->id)->delete();
            $credits = [];
            foreach ($values['contributors'] as $i => $credit) {
                $party = $parties->get($credit['tenant_party_id']);
                abort_unless($party, 422);
                $role = $roles[$credit['role_code']];
                $old = $oldCredits->get($party->id.':'.$role);
                $profile = isset($credit['artist_profile_id']) ? $profiles->get($credit['artist_profile_id']) : null;
                $profileId = array_key_exists('artist_profile_id', $credit) ? $profile?->id : $old?->artist_profile_id;
                abort_unless(! isset($credit['artist_profile_id']) || $profile, 422);
                $profileName = $profileId && $profileId === $old?->artist_profile_id ? $old->artist_name : $profile?->name;
                $name = trim($credit['credited_name'] ?? '') ?: ($old?->credited_name ?? $party->display_name);
                $row = ['tenant_party_id' => $party->id, 'credited_name' => $name, 'artist_profile_id' => $profileId, 'artist_name' => $profileName];
                DB::table('recording_contributors')->insert([...$row, 'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'recording_id' => $record->id, 'contributor_role_id' => $role, 'position' => $i + 1]);
                $credits[] = [...$row, 'role_code' => $credit['role_code']];
            }
            $revision = (string) Str::uuid();
            $snapshot = [...$record->only(['title', 'version_name', 'duration_ms', 'isrc', 'explicit', 'status']), 'contributors' => $credits,
                'work_ids' => DB::table('recording_works')->where('tenant_id', $tenant->id)->where('recording_id', $record->id)->orderBy('work_id')->pluck('work_id')->all()];
            DB::table('recording_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'recording_id' => $record->id, 'version' => $record->version, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            $this->audit->execute($actor, $tenant, $id ? 'recording.updated' : 'recording.created', 'recording', $record->id, ['version' => $record->version, 'revision_id' => $revision]);

            return $record->fresh();
        }, 3);
    }
}
