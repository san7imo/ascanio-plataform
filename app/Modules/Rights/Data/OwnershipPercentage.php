<?php

namespace App\Modules\Rights\Data;

use InvalidArgumentException;

final readonly class OwnershipPercentage
{
    private function __construct(public int $units) {}

    public static function from(mixed $value): self
    {
        if (! is_string($value) || ! preg_match('/\A(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,6})?\z/D', $value)) {
            throw new InvalidArgumentException('Escribe un decimal entre 0 y 100 con hasta seis decimales, usando punto.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');
        $units = ((int) $whole * 1000000) + (int) str_pad($fraction, 6, '0');
        if ($units > 100000000) {
            throw new InvalidArgumentException('El porcentaje debe estar entre 0 y 100.');
        }

        return new self($units);
    }

    public static function format(int $units): string
    {
        return intdiv($units, 1000000).'.'.str_pad((string) ($units % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function decimal(): string
    {
        return self::format($this->units);
    }
}
