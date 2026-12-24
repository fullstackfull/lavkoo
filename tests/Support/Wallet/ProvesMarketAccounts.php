<?php

namespace Tests\Support\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\ProvenMarketAccounts;
use Illuminate\Support\Facades\DB;

/**
 * Countries whose customer accounts were filled and compared with their ledgers, as `wallet:prove-market-accounts --write` leaves them. A country
 * listed for writes without it still writes to the one balance, and that is pinned by its own test; every other one starts from here.
 */
trait ProvesMarketAccounts
{
    protected function theAccountsAreProvenFor(string ...$countries): void
    {
        foreach ($countries as $country) {
            app(ProvenMarketAccounts::class)->record($country);
        }
    }

    /**
     * The customer's account in this country is kept in another money than the country sells in now, so it takes no movement: the one way an
     * account a credit needs can still refuse it, now that a missing one is opened.
     */
    protected function anAccountThatRefusesEveryMovement(MarketBalanceKind $kind, int $customerId, string $country): void
    {
        DB::table($kind->accountsTable())->insert([
            'customer_id' => $customerId, 'market' => $country, 'currency_code' => 'XXX', $kind->amountColumn() => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
