<?php

namespace Tests\Support\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Support\Facades\Schema;

/**
 * A customer with money in a country that sells in its own currency. The one balance on their row is in the platform's money and buys nothing there, so a
 * sale of dinars paid from a wallet starts from an account of that country, proven and listed. What is put in it is a part of what the row holds.
 */
trait HoldsMoneyInAMarketsWallet
{
    use ProvesMarketAccounts;

    protected function theCustomerHoldsInTheWalletOf(string $country, int $customerId, float $amount): void
    {
        if (!Schema::hasTable(MarketBalanceKind::Wallet->accountsTable())) {
            (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        }

        $accounts = 'gcc.storefronts.market_accounts';
        $listed = array_values(array_unique([...(array) config("{$accounts}.writes_for"), $country]));
        config(["{$accounts}.enabled" => true, "{$accounts}.writes_for" => $listed, "{$accounts}.answers_for" => $listed]);
        $this->theAccountsAreProvenFor($country);

        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: $customerId, market: $country, amount: $amount);
    }
}
