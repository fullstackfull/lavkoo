<?php

namespace App\Services\Marketplace\Buying;

/** The shelf of each kind of a product, as the product keeps them. */
final class KindsOfAProduct
{
    /** @return array<string, array{units: int, sku: string}> by kind, nothing for a product that comes in one */
    public static function of(object $shelf): array
    {
        $kinds = [];
        foreach ((array) json_decode((string) $shelf->variation, true) as $kind) {
            if (is_array($kind) && ($kind['type'] ?? '') !== '') {
                $kinds[(string) $kind['type']] = ['units' => (int) ($kind['qty'] ?? 0), 'sku' => (string) ($kind['sku'] ?? '')];
            }
        }

        return $kinds;
    }
}
