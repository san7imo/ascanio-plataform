<?php

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Data\ReleaseInput;
use App\Modules\Catalog\Models\Recording;
use App\Modules\Catalog\Models\Release;
use App\Modules\Catalog\Queries\CatalogAccess;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveRelease
{
    public function __construct(private CatalogAccess $access, private RecordAudit $audit) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values): Release
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $release = $id ? $this->access->listing($actor, $tenant, CatalogKind::Release)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($release ? 'update' : 'create', $release ? [$release, $tenant] : [Release::class, $tenant]);
            $values = ReleaseInput::validate($actor, $tenant, $release, $values);
            if ($release && $release->version !== (int) $values['version']) {
                throw ValidationException::withMessages(['version' => 'El lanzamiento cambió. Recarga antes de guardar.']);
            }
            $attributes = array_intersect_key($values, array_flip(['title', 'release_type', 'upc', 'release_date']));
            $old = $release ? DB::table('release_recordings')->where('tenant_id', $tenant->id)->where('release_id', $release->id)->get()->keyBy('id') : collect();
            if ($release) {
                $release->fill([...$attributes, 'version' => $release->version + 1])->save();
            } else {
                $release = Release::create([...$attributes, 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'version' => 1]);
            }
            if (array_key_exists('tracks', $values)) {
                $recordings = Recording::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($values['tracks'], 'recording_id'))->orderBy('id')->lockForUpdate()->get(['id', 'title', 'version_name'])->keyBy('id');
                DB::table('release_recordings')->where('tenant_id', $tenant->id)->where('release_id', $release->id)->delete();
                foreach ($values['tracks'] as $track) {
                    $recording = $recordings->get($track['recording_id']);
                    abort_unless($recording, 422);
                    $previous = $old->get($track['id'] ?? '');
                    $same = $previous && $previous->recording_id === $recording->id;
                    DB::table('release_recordings')->insert([
                        'id' => $previous?->id ?? (string) Str::uuid(), 'tenant_id' => $tenant->id, 'release_id' => $release->id, 'recording_id' => $recording->id,
                        'disc_number' => (int) $track['disc_number'], 'position' => (int) $track['position'],
                        'recording_title' => $same ? $previous->recording_title : $recording->title,
                        'version_name' => $same ? $previous->version_name : $recording->version_name,
                    ]);
                }
            }
            $tracks = DB::table('release_recordings')->where('tenant_id', $tenant->id)->where('release_id', $release->id)->orderBy('disc_number')->orderBy('position')->get(['id', 'recording_id', 'disc_number', 'position', 'recording_title', 'version_name'])->map(fn ($t) => (array) $t)->all();
            $revision = (string) Str::uuid();
            DB::table('release_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'release_id' => $release->id, 'version' => $release->version, 'recorded_by' => $actor->id, 'recorded_at' => now(),
                'snapshot' => json_encode([...$release->only(['title', 'release_type', 'upc', 'release_date', 'status']), 'tracks' => $tracks], JSON_THROW_ON_ERROR)]);
            $this->audit->execute($actor, $tenant, $id ? 'release.updated' : 'release.created', 'release', $release->id, ['version' => $release->version, 'revision_id' => $revision]);

            return $release->fresh();
        }, 3);
    }
}
