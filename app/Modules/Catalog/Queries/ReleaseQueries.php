<?php

namespace App\Modules\Catalog\Queries;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class ReleaseQueries
{
    public function __construct(private WorkspaceAccess $memberships) {}

    public function project(Model $release, string $projection, bool $internal): array
    {
        $result = [...$release->only(['id', 'title', 'release_type', 'upc', 'release_date', 'status', 'version']), 'projection' => $projection];
        if (! in_array($projection, ['tracks', 'editor'], true)) {
            return $result;
        }
        $columns = ['disc_number', 'position', 'recording_title', 'version_name'];
        if ($internal && $projection === 'editor') {
            $columns = [...$columns, 'id', 'recording_id'];
        }
        $result['tracks'] = DB::table('release_recordings')->where('tenant_id', $release->tenant_id)->where('release_id', $release->id)->orderBy('disc_number')->orderBy('position')->get($columns)->map(fn ($t) => (array) $t)->all();

        return $result;
    }

    public function choices(User $actor, Tenant $tenant, ?Model $release): array
    {
        $canLink = $this->memberships->allows($actor, $tenant, 'catalog.recording.view');
        $recordings = collect();
        if ($canLink) {
            $current = $release ? DB::table('release_recordings')->where('tenant_id', $tenant->id)->where('release_id', $release->id)->pluck('recording_id')->all() : [];
            $recordings = DB::table('recordings')->where('tenant_id', $tenant->id)->orderBy('title')->limit(200)->get(['id', 'title', 'version_name'])
                ->concat(DB::table('recordings')->where('tenant_id', $tenant->id)->whereIn('id', $current)->get(['id', 'title', 'version_name']))->unique('id')->values();
        }

        return ['parties' => [], 'can_link_recordings' => $canLink, 'recordings' => $recordings->all()];
    }

    public function detailReferences(User $actor, Tenant $tenant, array $result): array
    {
        $canLink = $this->memberships->allows($actor, $tenant, 'catalog.recording.view');
        $result['can_link_recordings'] = $canLink;
        if (! $canLink && isset($result['tracks'])) {
            foreach ($result['tracks'] as &$track) {
                unset($track['id'],$track['recording_id']);
            }
            unset($track);
        }

        return $result;
    }
}
