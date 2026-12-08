<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CatalogReferenceQueries
{
    public const TARGETS = ['work' => ['work_id', 'works', 'title'], 'recording' => ['recording_id', 'recordings', 'title'], 'artist_profile' => ['artist_profile_id', 'artist_profiles', 'name'], 'release' => ['release_id', 'releases', 'title']];

    public function __construct(private WorkspaceAccess $access) {}

    public function allows(User $actor, Tenant $tenant, string $kind): bool
    {
        return $kind === 'party' || (isset(self::TARGETS[$kind]) && $this->access->allows($actor, $tenant, 'catalog.'.$kind.'.view'));
    }

    public function selected(User $actor, Tenant $tenant, string $kind, string $id): string
    {
        abort_unless(isset(self::TARGETS[$kind]) && $this->allows($actor, $tenant, $kind), 403);
        [,$table,$label] = self::TARGETS[$kind];
        $value = DB::table($table)->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->value($label);
        if ($value === null) {
            throw ValidationException::withMessages([self::TARGETS[$kind][0] => 'El recurso no está disponible en este espacio.']);
        }

        return $value;
    }

    /** Minimal locked provenance for a master-ownership draft; never reads credits or linked works. */
    public function ownershipRecording(User $actor, Tenant $tenant, string $id): array
    {
        abort_unless($this->allows($actor, $tenant, 'recording'), 403);
        $recording = DB::table('recordings')->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->first(['id', 'title', 'version']);
        if (! $recording) {
            throw ValidationException::withMessages(['recording_id' => 'La grabación no está disponible en este espacio.']);
        }

        return ['id' => $recording->id, 'title' => $recording->title, 'version' => $recording->version];
    }

    public function choices(User $actor, Tenant $tenant, ?array $current = null, ?array $kinds = null): array
    {
        $result = [];
        foreach (self::TARGETS as $kind => [$fk,$table,$label]) {
            if (($kinds !== null && ! in_array($kind, $kinds, true)) || ! $this->allows($actor, $tenant, $kind)) {
                continue;
            }
            $items = DB::table($table)->where('tenant_id', $tenant->id)->orderBy($label)->limit(200)->get(['id', $label.' as label']);
            if (! empty($current[$fk])) {
                $items = $items->concat(DB::table($table)->where('tenant_id', $tenant->id)->where('id', $current[$fk])->get(['id', $label.' as label']));
            }
            $result[$kind] = $items->unique('id')->values()->all();
        }

        return $result;
    }
}
