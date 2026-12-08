<?php

namespace App\Modules\Rights\Data;

final class AdministeredInterest
{
    // Six-place percentages multiplied and divided by 100 need fourteen places.
    public static function equivalent(OwnershipPercentage $interest, OwnershipPercentage $administered): string
    {
        $product = $interest->units * $administered->units;
        $scale = 100000000000000;

        return intdiv($product, $scale).'.'.str_pad((string) ($product % $scale), 14, '0', STR_PAD_LEFT);
    }
}
