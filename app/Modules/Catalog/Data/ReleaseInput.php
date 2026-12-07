<?php

namespace App\Modules\Catalog\Data;

use App\Models\User;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ReleaseInput
{
    public static function fields(): array
    {
        return ['title', 'release_type', 'upc', 'release_date', 'version', 'tracks'];
    }

    public static function rules(User $actor, Tenant $tenant, ?Model $record): array
    {
        $canLink = app(WorkspaceAccess::class)->allows($actor, $tenant, 'catalog.recording.view');
        $ids = $record && $canLink ? DB::table('release_recordings')->where('tenant_id', $tenant->id)->where('release_id', $record->id)->pluck('id')->all() : [];

        return [
            'title' => ['required', 'string', 'max:255'], 'release_type' => ['nullable', 'in:single,ep,album,compilation,other'],
            'upc' => ['nullable', 'string', 'max:32'], 'release_date' => ['nullable', 'date_format:Y-m-d'],
            'version' => $record ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'tenant_id' => ['prohibited'], 'created_by' => ['prohibited'], 'owner_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'catalog_kind' => ['prohibited'], 'status' => ['prohibited'], 'shares' => ['prohibited'],
            'tracks' => $canLink ? ['sometimes', 'array', 'max:500'] : ['prohibited'],
            'tracks.*' => ['array:id,recording_id,disc_number,position'],
            'tracks.*.id' => $canLink ? ['sometimes', 'uuid', 'distinct:strict', Rule::in($ids)] : ['prohibited'],
            'tracks.*.recording_id' => $canLink ? ['required', 'uuid', Rule::exists('recordings', 'id')->where('tenant_id', $tenant->id)] : ['prohibited'],
            'tracks.*.disc_number' => ['required', 'integer', 'between:1,999'],
            'tracks.*.position' => ['required', 'integer', 'between:1,9999'],
        ];
    }

    public static function validate(User $actor, Tenant $tenant, ?Model $record, array $values): array
    {
        foreach (['title', 'upc'] as $field) {
            if (is_string($values[$field] ?? null)) {
                $values[$field] = trim($values[$field]);
            }
        }
        $validator = Validator::make($values, self::rules($actor, $tenant, $record));
        $validator->after(function ($v) use ($values) {
            $seen = [];
            foreach (is_array($values['tracks'] ?? null) ? $values['tracks'] : [] as $i => $track) {
                if (! is_array($track)) {
                    continue;
                }
                $key = (int) ($track['disc_number'] ?? 0).':'.(int) ($track['position'] ?? 0);
                if (isset($seen[$key])) {
                    $v->errors()->add('tracks.'.$i.'.position', 'Cada posición debe ser única dentro de su disco.');
                }
                $seen[$key] = true;
            }
        });
        $result = $validator->validate();
        if (! app(WorkspaceAccess::class)->allows($actor, $tenant, 'catalog.recording.view')) {
            unset($result['tracks']);
        }

        return $result;
    }
}
