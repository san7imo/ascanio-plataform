<?php

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogInput;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Models\ArtistProfile;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveArtistProfile
{
    public function __construct(private CatalogAccess $access, private RecordAudit $audit) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values): ArtistProfile
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $record = $id ? $this->access->listing($actor, $tenant, CatalogKind::ArtistProfile)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ? [$record, $tenant] : [ArtistProfile::class, $tenant]);
            $values = CatalogInput::validate($actor, $tenant, CatalogKind::ArtistProfile, $record, $values);
            if ($record && $record->version !== (int) $values['version']) {
                throw ValidationException::withMessages(['version' => 'El perfil cambió. Recarga antes de guardar.']);
            }
            $parties = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($values['members'], 'tenant_party_id'))->orderBy('id')->lockForUpdate()->get(['id', 'display_name'])->keyBy('id');
            $attributes = array_intersect_key($values, array_flip(['name', 'kind', 'aliases', 'bio']));
            if ($record) {
                $record->fill([...$attributes, 'version' => $record->version + 1])->save();
            } else {
                $record = ArtistProfile::create([...$attributes, 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'version' => 1]);
            }
            $oldNames = DB::table('artist_profile_parties')->where('tenant_id', $tenant->id)->where('artist_profile_id', $record->id)->pluck('credited_name', 'tenant_party_id');
            DB::table('artist_profile_parties')->where('tenant_id', $tenant->id)->where('artist_profile_id', $record->id)->delete();
            $members = [];
            foreach ($values['members'] as $i => $member) {
                $party = $parties->get($member['tenant_party_id']);
                abort_unless($party, 422);
                $name = trim($member['credited_name'] ?? '') ?: ($oldNames->get($party->id) ?? $party->display_name);
                DB::table('artist_profile_parties')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'artist_profile_id' => $record->id, 'tenant_party_id' => $party->id, 'credited_name' => $name, 'position' => $i + 1]);
                $members[] = ['tenant_party_id' => $party->id, 'credited_name' => $name];
            }
            $revision = (string) Str::uuid();
            DB::table('artist_profile_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'artist_profile_id' => $record->id, 'version' => $record->version,
                'snapshot' => json_encode([...$record->only(['name', 'kind', 'aliases', 'bio', 'status']), 'members' => $members], JSON_THROW_ON_ERROR), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            $this->audit->execute($actor, $tenant, $id ? 'artist_profile.updated' : 'artist_profile.created', 'artist_profile', $record->id, ['version' => $record->version, 'revision_id' => $revision]);

            return $record->fresh();
        }, 3);
    }
}
