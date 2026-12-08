<?php

namespace App\Modules\Rights\Data;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class OwnershipConditions
{
    public const CODES = ['signature', 'representation', 'other'];

    public static function requirements(array $values, array $evidence): array
    {
        $data = Validator::make(['requirements' => $values], ['requirements' => ['array', 'max:30'], 'requirements.*' => ['array:document_version_id,code,description'], 'requirements.*.document_version_id' => ['required', 'uuid'], 'requirements.*.code' => ['required', 'in:signature,representation,other'], 'requirements.*.description' => ['required', 'string', 'min:5', 'max:1000']])->validate()['requirements'];
        $seen = [];
        foreach ($data as &$r) {
            $r['document_version_id'] = strtolower($r['document_version_id']);
            $key = $r['document_version_id'].':'.$r['code'];
            if (! in_array($r['document_version_id'], $evidence, true) || isset($seen[$key])) {
                throw ValidationException::withMessages(['requirements' => 'Cada condición debe referenciar una fuente exacta seleccionada, sin duplicados.']);
            }
            $seen[$key] = true;
        }
        unset($r);
        usort($data, fn ($a, $b) => strcmp($a['document_version_id'].':'.$a['code'], $b['document_version_id'].':'.$b['code']));

        return $data;
    }

    public static function decisions(array $data, array $evidence, array $requirements, bool $confirm): array
    {
        $rows = Validator::make(['conditions' => $data], ['conditions' => ['array', 'max:30'], 'conditions.*' => ['array:document_version_id,code,decision,justification'], 'conditions.*.document_version_id' => ['required', 'uuid'], 'conditions.*.code' => ['required', 'in:signature,representation,other'], 'conditions.*.decision' => ['required', 'in:pending,satisfied,not_applicable'], 'conditions.*.justification' => ['required', 'string', 'min:5', 'max:2000']])->validate()['conditions'];
        $expected = [];
        foreach ($evidence as $id) {
            foreach (self::CODES as $code) {
                $expected[] = $id.':'.$code;
            }
        }
        $required = array_map(fn ($r) => $r['document_version_id'].':'.$r['code'], $requirements);
        $actual = [];
        foreach ($rows as &$row) {
            $row['document_version_id'] = strtolower($row['document_version_id']);
            $key = $row['document_version_id'].':'.$row['code'];
            $actual[] = $key;
            if (($confirm && $row['decision'] === 'pending') || (in_array($key, $required, true) && $row['decision'] === 'not_applicable')) {
                throw ValidationException::withMessages(['conditions' => 'Las condiciones pendientes bloquean la confirmación y una condición obligatoria no puede descartarse como no aplicable.']);
            }
        }
        unset($row);
        sort($expected);
        sort($actual);
        if ($expected !== $actual) {
            throw ValidationException::withMessages(['conditions' => 'Registra una decisión expresa sobre firma, representación y otras condiciones para cada fuente exacta.']);
        }
        usort($rows, fn ($a, $b) => strcmp($a['document_version_id'].':'.$a['code'], $b['document_version_id'].':'.$b['code']));

        return $rows;
    }
}
