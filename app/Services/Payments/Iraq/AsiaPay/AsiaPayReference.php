<?php

namespace App\Services\Payments\Iraq\AsiaPay;

/** Our numbers as AsiaPay is told them: letters and figures alone, because which signs it takes is not written down. An attempt and a refund each have one of their own. */
final class AsiaPayReference
{
    public static function of(string $id): string
    {
        return strtolower(str_replace('-', '', $id));
    }

    /** The attempt an order belongs to, or null for one this engine did not write. */
    public static function attemptIn(string $order): ?string
    {
        return preg_match('/^([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$/Di', $order, $part) === 1
            ? strtolower(implode('-', array_slice($part, 1)))
            : null;
    }
}
