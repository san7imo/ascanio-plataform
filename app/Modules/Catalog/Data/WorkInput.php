<?php

namespace App\Modules\Catalog\Data;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class WorkInput
{
    public const FIELDS = ['title', 'alternate_titles', 'language', 'lyrics', 'iswc', 'version', 'contributors'];

    public static function rules(string $tenantId, bool $updating): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'alternate_titles' => ['present', 'array', 'max:20'], 'alternate_titles.*' => ['required', 'string', 'max:255', 'distinct:strict'],
            'language' => ['nullable', 'string', 'max:35'], 'lyrics' => ['nullable', 'string', 'max:100000'], 'iswc' => ['nullable', 'string', 'max:32'],
            'version' => $updating ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'contributors' => ['present', 'array', 'max:100'], 'contributors.*' => ['array:tenant_party_id,role_code,credited_name'],
            'contributors.*.tenant_party_id' => ['required', 'uuid', Rule::exists('tenant_parties', 'id')->where('tenant_id', $tenantId)],
            'contributors.*.role_code' => ['required', 'string', Rule::in(['composer', 'lyricist', 'arranger', 'translator'])],
            'contributors.*.credited_name' => ['nullable', 'string', 'max:255'],
            'tenant_id' => ['prohibited'], 'created_by' => ['prohibited'], 'owner_id' => ['prohibited'], 'status' => ['prohibited'],
            'shares' => ['prohibited'], 'recording_id' => ['prohibited'],
        ];
    }

    public static function validate(array $values, string $tenantId, bool $updating): array
    {
        foreach (['title', 'language', 'iswc'] as $key) {
            if (is_string($values[$key] ?? null)) {
                $values[$key] = trim($values[$key]);
            }
        }
        if (is_array($values['alternate_titles'] ?? null)) {
            $values['alternate_titles'] = array_map(fn ($title) => is_string($title) ? trim($title) : $title, $values['alternate_titles']);
        }
        $validator = Validator::make($values, self::rules($tenantId, $updating));
        $validator->after(function ($validator) use ($values) {
            $seen = [];
            foreach (is_array($values['contributors'] ?? null) ? $values['contributors'] : [] as $index => $credit) {
                if (! is_array($credit)) {
                    continue;
                }
                $key = ($credit['tenant_party_id'] ?? '').':'.($credit['role_code'] ?? '');
                if (isset($seen[$key])) {
                    $validator->errors()->add('contributors.'.$index.'.role_code', 'Esta contraparte ya tiene ese crédito en la obra.');
                }
                $seen[$key] = true;
            }
        });

        return $validator->validate();
    }
}
