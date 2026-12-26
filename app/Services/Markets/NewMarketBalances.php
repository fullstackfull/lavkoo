<?php

namespace App\Services\Markets;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Wallet\CustomerMarketBalances;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Services\Wallet\ProvenMarketAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Opens the wallets and the points of a market that was added from the panel. Its customers have accounts of their own from the first day, and until those are
 * proven its wallet stays closed: a customer of the new market is never shown, and never spends, what they hold in another.
 *
 * The proof is that the accounts hold what the ledgers moved. In a country where nothing has moved and nobody has an account there is nothing to compare, and
 * that is the one case answered here; once something has, `wallet:prove-market-accounts` makes the comparison customer by customer.
 */
final class NewMarketBalances
{
    private const MARKET_OF_AN_ACCOUNT = 'market';

    public function __construct(
        private readonly CustomerMarketBalances $accounts,
        private readonly MarketBalanceAuthority $authority,
        private readonly ProvenMarketAccounts $proofs,
        private readonly AuditLogger $audit,
    ) {
    }

    public function areOpen(string $storefront): bool
    {
        return $this->proofs->holds(country: $storefront) && $this->authority->appliesTo(market: $storefront);
    }

    public function areSwitchedOn(): bool
    {
        return $this->accounts->isEnabled();
    }

    /** @throws InvalidArgumentException with the reason, when they cannot be opened here */
    public function open(string $storefront, string $by): void
    {
        $country = StorefrontCountry::of($storefront);

        $refusal = match (true) {
            !MarketRegister::added($country) => "{$country} was not added from the panel: its balances are switched over by the steps of the runbook.",
            !$this->accounts->isEnabled() => 'The accounts of the markets are switched off (gcc.storefronts.market_accounts.enabled), so no market but the first has a wallet.',
            !$this->ledgersNameTheirMarket() => 'The ledgers do not name the market of a movement yet: run the migrations first.',
            $this->somethingMovedIn(country: $country) => "Money or points have moved in {$country} already: compare its accounts with its ledgers with wallet:prove-market-accounts {$country} --write.",
            default => null,
        };

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        DB::transaction(function () use ($country, $by): void {
            $this->proofs->record(country: $country);
            $this->audit->recordOrFail(action: 'storefront.balances.opened', subject: ['type' => 'storefront', 'id' => $country], context: ['by' => trim($by), 'because' => 'nothing has moved there'], country: $country);
        });
    }

    private function ledgersNameTheirMarket(): bool
    {
        return collect(MarketBalanceKind::cases())->every(static fn (MarketBalanceKind $kind): bool => Schema::hasTable($kind->accountsTable())
            && Schema::hasColumn($kind->ledgerTable(), MarketBalanceKind::MARKET_COLUMN));
    }

    private function somethingMovedIn(string $country): bool
    {
        $storefronts = StorefrontCountry::storefrontsIn($country);

        return collect(MarketBalanceKind::cases())->contains(static fn (MarketBalanceKind $kind): bool => DB::table($kind->ledgerTable())->whereIn(MarketBalanceKind::MARKET_COLUMN, $storefronts)->exists()
            || DB::table($kind->accountsTable())->whereIn(self::MARKET_OF_AN_ACCOUNT, $storefronts)->exists());
    }
}
