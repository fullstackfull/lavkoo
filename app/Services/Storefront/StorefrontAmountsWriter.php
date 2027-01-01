<?php

namespace App\Services\Storefront;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\DB;

/** Writes one amount of a storefront that trades in its own currency, beside the currency it is counted in. The console and the panel both write through it. */
final class StorefrontAmountsWriter
{
    /** The amount with exactly the decimals of the currency, or null when it is not a plain non-negative number that fits them. */
    public function normalised(string $amount, int $decimals): ?string
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $amount, $parts) !== 1) {
            return null;
        }

        $fraction = $parts[2] ?? '';

        if (strlen($fraction) > $decimals) {
            return null;
        }

        $whole = ltrim($parts[1], '0');
        $whole = $whole === '' ? '0' : $whole;

        return $decimals > 0 ? $whole . '.' . str_pad($fraction, $decimals, '0') : $whole;
    }

    /**
     * Changes one amount of the storefront's row inside a transaction that locks it, writes the row back tagged with the storefront's currency
     * (or deletes it when nothing is left in it), and drops the settings cache. A row that is tagged with another currency is started over.
     *
     * @return array{0: ?string, 1: ?string} the amount before and after
     */
    public function write(string $storefront, string $setting, string $currencyCode, ?string $amount): array
    {
        $name = StorefrontCurrency::amountRowName($storefront);

        $result = DB::transaction(function () use ($name, $setting, $currencyCode, $amount): array {
            $row = BusinessSetting::query()->where('type', $name)->lockForUpdate()->first();
            $stored = json_decode((string) $row?->value, true);
            $stored = is_array($stored) && strcasecmp((string) ($stored['currency'] ?? ''), $currencyCode) === 0 ? $stored : [];
            $before = isset($stored[$setting]) ? (string) $stored[$setting] : null;

            if ($amount === null) {
                unset($stored[$setting]);
            } else {
                $stored[$setting] = $amount;
            }

            $amounts = array_intersect_key($stored, array_flip([...StorefrontCurrency::STOREFRONT_AMOUNTS, ...StorefrontCurrency::LOYALTY_SETTINGS]));

            if ($amounts === []) {
                BusinessSetting::query()->where('type', $name)->delete();
            } else {
                BusinessSetting::query()->updateOrInsert(['type' => $name], ['value' => json_encode(['currency' => strtoupper($currencyCode)] + $amounts), 'updated_at' => now()]);
            }

            return [$before, $amount];
        });

        clearWebConfigCacheKeys();

        return $result;
    }
}
