<?php

namespace App\Services\Wallet;

use App\Models\BusinessSetting;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Container\Attributes\Singleton;

/**
 * The countries whose customer accounts were filled and then found to hold what their ledgers moved, with nothing unexplained.
 *
 * A country keeps its own balances only while its proof stands ({@see MarketBalanceAuthority}). `wallet:prove-market-accounts` writes one after
 * it has compared the two, and the first movement of that country that reaches the one column and not the account takes it away: from then on
 * the account is behind, and a country listed on it would show its customers too little ({@see MarketShadowWrite}).
 */
#[Singleton]
final class ProvenMarketAccounts
{
    private const SETTING_OF = 'market_accounts_proven_';

    public function holds(string $country): bool
    {
        return $this->rowOf($country) !== null;
    }

    /** When the accounts of this country were last proven, or null. */
    public function provenAt(string $country): ?string
    {
        return $this->rowOf($country)?->value;
    }

    public function record(string $country): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => $this->settingOf($country)], ['value' => now()->toIso8601String()]);
    }

    /** By its key, because the settings have no index by type and a delete by type would lock them all. */
    public function forget(string $country): bool
    {
        $row = $this->rowOf($country);

        return $row !== null && BusinessSetting::query()->whereKey($row->getKey())->delete() > 0;
    }

    private function rowOf(string $country): ?BusinessSetting
    {
        return BusinessSetting::query()->where('type', $this->settingOf($country))->first();
    }

    private function settingOf(string $country): string
    {
        return self::SETTING_OF . StorefrontCountry::of($country);
    }
}
