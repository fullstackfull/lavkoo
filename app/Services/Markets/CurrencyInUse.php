<?php

namespace App\Services\Markets;

use App\Models\Currency;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether anything is still counted in a currency. A balance and an order name their money by its code, so a currency that is deleted or given another
 * code while they do has its amounts written with the sign of the store's own.
 */
final class CurrencyInUse
{
    private const RECORDS_OF_MONEY = ['orders', 'order_transactions'];

    public function names(Currency $currency): bool
    {
        $code = strtoupper(trim((string) $currency['code']));

        return $code !== '' && ((int) getWebConfig(name: 'system_default_currency') === (int) $currency['id'] || $this->isOfAMarket($code) || $this->isRecorded($code));
    }

    private function isOfAMarket(string $code): bool
    {
        return collect(StorefrontResolver::configuredStorefronts())
            ->contains(static fn (mixed $market): bool => is_array($market) && strtoupper((string) ($market['currency'] ?? '')) === $code);
    }

    private function isRecorded(string $code): bool
    {
        return collect(self::RECORDS_OF_MONEY)
            ->contains(static fn (string $table): bool => Schema::hasColumn($table, 'currency_code') && DB::table($table)->where('currency_code', $code)->exists());
    }
}
