<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * The weight a company charges for, where the contract of the account says how it is reckoned: `volume_divisor` in cubic centimetres for a kilogram and
 * `weight_step_kg` to round up to. Neither company states either in its documentation, so without them nothing is reckoned and nothing is shown.
 */
final class EntrustedWeight
{
    private const SCALE = 1000;

    public static function chargeable(ProviderConfig $account, ?float $weightKg, ?float $length, ?float $width, ?float $height): ?float
    {
        $divisor = (float) $account->get('volume_divisor', 0);
        if ($divisor <= 0 || $weightKg === null || $length === null || $width === null || $height === null) {
            return null;
        }
        $grams = (int) round(max($weightKg, $length * $width * $height / $divisor) * self::SCALE);
        $step = (int) round((float) $account->get('weight_step_kg', 0) * self::SCALE);

        return ($step > 0 ? intdiv($grams + $step - 1, $step) * $step : $grams) / self::SCALE;
    }
}
