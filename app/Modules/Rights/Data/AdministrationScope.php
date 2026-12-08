<?php

namespace App\Modules\Rights\Data;

use Illuminate\Validation\ValidationException;

final class AdministrationScope
{
    public static function validate(array $data, array $source): void
    {
        if (($data['territory_mode'] === 'worldwide' && $source['territory_mode'] !== 'worldwide')
            || ($data['territory_mode'] === 'countries' && $source['territory_mode'] !== 'worldwide' && array_diff($data['country_codes'], $source['country_codes']))) {
            throw ValidationException::withMessages(['country_codes' => 'El territorio declarado debe quedar dentro del interés fuente.']);
        }
        if (($data['valid_from'] && ($data['valid_from'] < $source['valid_from'] || ($source['valid_until'] && $data['valid_from'] > $source['valid_until'])))
            || ($data['end_mode'] === 'open' && $source['valid_until'])
            || ($data['valid_until'] && ($data['valid_until'] < $source['valid_from'] || ($source['valid_until'] && $data['valid_until'] > $source['valid_until'])))) {
            throw ValidationException::withMessages(['valid_until' => 'La vigencia declarada debe quedar dentro del interés fuente.']);
        }
    }
}
