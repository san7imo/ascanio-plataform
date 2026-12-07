<?php

namespace App\Modules\Catalog\Data;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class CatalogInput
{
    public static function fields(CatalogKind $kind): array
    {
        if ($kind === CatalogKind::Release) {
            return ReleaseInput::fields();
        }

        return $kind === CatalogKind::Recording ? ['title', 'version_name', 'duration_ms', 'isrc', 'explicit', 'version', 'contributors', 'work_ids'] : ['name', 'kind', 'aliases', 'bio', 'version', 'members'];
    }

    public static function rules(User $actor, Tenant $tenant, CatalogKind $kind, ?Model $record): array
    {
        if ($kind === CatalogKind::Release) {
            return ReleaseInput::rules($actor, $tenant, $record);
        }
        $memberships = app(WorkspaceAccess::class);
        $items = $kind === CatalogKind::Recording ? 'contributors' : 'members';
        $table = $kind === CatalogKind::Recording ? 'recording_contributors' : 'artist_profile_parties';
        $partyRule = Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenant->id);
        if (! $memberships->allows($actor, $tenant, 'parties.view')) {
            $ids = $record ? DB::table($table)->where('tenant_id', $tenant->id)->where($kind->target(), $record->id)->pluck('tenant_party_id')->all() : [];
            $partyRule = Rule::in($ids);
        }
        $rules = ['version' => $record ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'catalog_kind' => ['prohibited'], 'tenant_id' => ['prohibited'], 'created_by' => ['prohibited'], 'owner_id' => ['prohibited'], 'user_id' => ['prohibited'], 'status' => ['prohibited'], 'shares' => ['prohibited'],
            $items => ['present', 'array', 'max:100'], $items.'.*' => ['array:tenant_party_id,credited_name'.($kind === CatalogKind::Recording ? ',role_code,artist_profile_id' : '')],
            $items.'.*.tenant_party_id' => ['required', 'uuid', $partyRule], $items.'.*.credited_name' => ['nullable', 'string', 'max:255']];
        if ($kind === CatalogKind::ArtistProfile) {
            return [...$rules, 'name' => ['required', 'string', 'max:255'], 'kind' => ['required', 'in:solo,group,project'],
                'aliases' => ['present', 'array', 'max:20'], 'aliases.*' => ['required', 'string', 'max:255', 'distinct:strict'], 'bio' => ['nullable', 'string', 'max:10000'],
                'members.*.tenant_party_id' => ['required', 'uuid', 'distinct:strict', $partyRule]];
        }

        return [...$rules, 'title' => ['required', 'string', 'max:255'], 'version_name' => ['nullable', 'string', 'max:120'],
            'duration_ms' => ['nullable', 'integer', 'between:0,2147483647'], 'isrc' => ['nullable', 'string', 'max:32'], 'explicit' => ['nullable', 'boolean'],
            'contributors.*.role_code' => ['required', 'in:performer,producer,remixer,engineer'],
            'contributors.*.artist_profile_id' => $memberships->allows($actor, $tenant, 'catalog.artist_profile.view') ? ['nullable', 'uuid', Rule::exists('artist_profiles', 'id')->where('tenant_id', $tenant->id)] : ['prohibited'],
            'work_ids' => $memberships->allows($actor, $tenant, 'catalog.work.view') ? ['sometimes', 'array', 'max:100'] : ['prohibited'],
            'work_ids.*' => $memberships->allows($actor, $tenant, 'catalog.work.view') ? ['required', 'uuid', 'distinct:strict', Rule::exists('works', 'id')->where('tenant_id', $tenant->id)] : ['prohibited']];
    }

    public static function validate(User $actor, Tenant $tenant, CatalogKind $kind, ?Model $record, array $values): array
    {
        if ($kind === CatalogKind::Release) {
            return ReleaseInput::validate($actor, $tenant, $record, $values);
        }
        foreach (['title', 'name', 'version_name', 'isrc'] as $field) {
            if (is_string($values[$field] ?? null)) {
                $values[$field] = trim($values[$field]);
            }
        }
        if (is_array($values['aliases'] ?? null)) {
            $values['aliases'] = array_map(fn ($s) => is_string($s) ? trim($s) : $s, $values['aliases']);
        }
        $validator = Validator::make($values, self::rules($actor, $tenant, $kind, $record));
        if ($kind === CatalogKind::Recording) {
            $validator->after(function ($v) use ($values) {
                $seen = [];
                foreach (is_array($values['contributors'] ?? null) ? $values['contributors'] : [] as $i => $credit) {
                    if (! is_array($credit)) {
                        continue;
                    }
                    $key = ($credit['tenant_party_id'] ?? '').':'.($credit['role_code'] ?? '');
                    if (isset($seen[$key])) {
                        $v->errors()->add('contributors.'.$i.'.role_code', 'Esta contraparte ya tiene ese crédito en la grabación.');
                    }
                    $seen[$key] = true;
                }
            });
        }
        $values = $validator->validate();
        if (! app(WorkspaceAccess::class)->allows($actor, $tenant, 'catalog.work.view')) {
            unset($values['work_ids']);
        }
        if ($kind === CatalogKind::Recording && ! app(WorkspaceAccess::class)->allows($actor, $tenant, 'catalog.artist_profile.view')) {
            foreach ($values['contributors'] as &$credit) {
                unset($credit['artist_profile_id']);
            }
            unset($credit);
        }

        return $values;
    }
}
