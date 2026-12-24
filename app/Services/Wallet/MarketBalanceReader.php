<?php

namespace App\Services\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\User as GuardUser;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The balance a market answers: its own account's, for a market that has been switched over, and the one `users` column for every other
 * (E-01, E-04; GCC-15 slice 3).
 *
 * The accounts exist and are mirrored (E-07), but nothing read them: every surface still read `users.wallet_balance` and
 * `users.loyalty_point`, so a customer with a hundred dinars in Kuwait and nothing in Riyadh saw one number that was neither. This is the
 * switch that moves one market at a time onto its own account — the reads first, because a read tells a customer what they have and a
 * refusal tells them what they cannot spend, and neither moves money.
 *
 * **It ships answering exactly what the platform answers today.** `gcc.storefronts.market_accounts.answers_for` is empty, so every market
 * reads the `users` column, and the fallback is that column itself rather than a query of its own — the same figure, from the same row the
 * caller already had in hand. A market is only listed after the backfill has been rehearsed and approved: a market switched over before
 * its accounts were filled would read as a customer with nothing.
 *
 * **Every other market answers the column less what the listed markets hold.** The column goes on recording every movement, whichever market it
 * was made in, so with Kuwait listed a customer with 100 riyals who tops up 25 dinars has 125 written there. Riyadh shows 100 and may spend
 * 100: the 25 are Kuwait's, and are taken off for everyone who is not. What is left belongs to the markets that are not listed, and to the
 * movements that name none.
 *
 * **Either user model.** This platform has TWO: `App\Models\User`, which the panels and the services use, and `App\User`, which the
 * `api` and `customer` guards are configured with (`config/auth.php`, provider `users`). So `$request->user()` and
 * `auth('customer')->user()` hand over the SECOND one, and every customer-facing caller here is one of those -- the wallet list, the
 * loyalty list, both web pages and the profile. Typing the parameter on `App\Models\User` alone was a TypeError on each of them for a
 * real request, and the tests did not see it because `actingAs($customer, 'api')` injects the instance the test made, which is the first
 * one. Both classes read the same two columns off the same row, so both are accepted and the type says so.
 *
 * **A market here is a COUNTRY.** A customer has one wallet and one count of points in a country (docs/gcc/DECISIONS.md), whichever of its shops
 * they are in, so a storefront's key is read as the country it stands in ({@see StorefrontCountry}) and a statement holds the movements of every
 * shop there.
 *
 * **A reader that serves no market is answered as one that is not listed.** `StorefrontCatalog::country()` answers null for a panel, a seller
 * API, a queue and a console command. One figure for every market at once would add dinars to riyals, so such a reader names the market it is
 * asking about, or prints what each one holds ({@see ofEachMarket()}).
 */
#[Singleton]
final class MarketBalanceReader
{
    /** Far beyond any currency's places and far short of where a float's own representation shows. */
    private const DECIMALS = 10;

    public function __construct(
        private readonly CustomerMarketBalances $accounts,
        private readonly LedgerAttribution $attribution,
    ) {
    }

    /** Whether the market being served answers from its own account rather than from the one balance the `users` row holds. */
    public function answersFromItsAccount(?string $market = null): bool
    {
        $code = $this->countryOf($market);

        return $code !== '' && $this->accounts->isEnabled() && in_array($code, $this->marketsAnsweringFromTheirAccount(), true);
    }

    /**
     * The markets whose own account is the balance they answer, upper-cased and without the blanks a configuration may carry.
     *
     * @return list<string>
     */
    public function marketsAnsweringFromTheirAccount(): array
    {
        $configured = array_map(
            static fn (mixed $code): string => strtoupper(trim((string) $code)),
            (array) config('gcc.storefronts.market_accounts.answers_for'),
        );

        return array_values(array_unique(array_filter($configured, static fn (string $code): bool => $code !== '')));
    }

    /**
     * What this customer has to spend in the market being served.
     *
     * The customer is passed as the row the caller already read, so a market that is not switched over costs no query **and the value is
     * handed back untouched** -- not cast, not rounded, the same thing the caller would have read itself. That matters more than it looks:
     * the apps read `wallet_balance` as a number with decimals and `loyalty_point` as a whole number, and a cast here would change the
     * shape of an answer that is under contract (E-04). On the account path the points are rounded to a whole number for the same reason,
     * because an account column holds decimals and a point has never had any.
     *
     * Which is also why NULL is answered and not turned into a zero: a customer whose column was never filled has always been shown a
     * null by every one of these surfaces, and inventing a 0 here would change that answer for them. A caller that has to do arithmetic
     * on it casts it at its own door -- the overdraft check does, because "nothing recorded" is nothing to spend.
     */
    public function balance(MarketBalanceKind $kind, User|GuardUser $customer, ?string $market = null): float|int|null
    {
        $code = $this->countryOf($market);

        if (!$this->answersFromItsAccount($code)) {
            return $this->ofTheMarketsThatAreNotListed(kind: $kind, customer: $customer);
        }

        $held = $this->accounts->amount(kind: $kind, customerId: $customer->id, market: $code);

        return $kind === MarketBalanceKind::Loyalty ? (int) round($held) : $held;
    }

    /**
     * What this customer has where an order's money and points move: in the country the order was sold in, whoever is asking and from wherever.
     * An order that names no country moves the one balance. Nothing is read about the order while no country is listed.
     */
    public function forTheOrder(MarketBalanceKind $kind, User|GuardUser|null $customer, int|string $orderId): float|int|null
    {
        if ($customer === null) {
            return null;
        }

        $market = $this->listedMarkets() === [] ? '' : (string) $this->attribution->storefrontOfTheOrder(orderId: $orderId);

        return $this->balance(kind: $kind, customer: $customer, market: $market);
    }

    /** @return list<string> the countries that answer from their own account, and none while the accounts are off */
    public function listedMarkets(): array
    {
        return $this->accounts->isEnabled() ? $this->marketsAnsweringFromTheirAccount() : [];
    }

    /**
     * What the listed markets hold together, which is what the one column has in it that is not the others' (zero while none is listed, and
     * then nothing is read). A writer that holds the customer's lock says so, and is answered what is committed now.
     */
    public function heldByTheListedMarkets(MarketBalanceKind $kind, int|string $customerId, bool $underTheCustomersLock = false): float
    {
        $listed = $this->listedMarkets();

        return $listed === [] ? 0.0 : $this->accounts->heldIn(kind: $kind, customerId: $customerId, markets: $listed, underTheCustomersLock: $underTheCustomersLock);
    }

    /**
     * What the customer holds in each country, for a screen that serves none of them: one figure for every listed country they hold something
     * in, and one, under an empty key, for the countries that still share the one balance. Only that last one while no country is listed.
     *
     * @return array<string, float|int|null>
     */
    public function ofEachMarket(MarketBalanceKind $kind, User|GuardUser $customer): array
    {
        $figures = ['' => $this->ofTheMarketsThatAreNotListed(kind: $kind, customer: $customer)];

        foreach ($this->listedMarkets() as $market) {
            if ($this->accounts->hasAccount(kind: $kind, customerId: $customer->id, market: $market)) {
                $figures[$market] = $this->balance(kind: $kind, customer: $customer, market: $market);
            }
        }

        return $figures;
    }

    /** The one column as it stands, or less what the listed markets hold where a customer holds anything there. */
    private function ofTheMarketsThatAreNotListed(MarketBalanceKind $kind, User|GuardUser $customer): float|int|null
    {
        $column = $customer->{$kind->legacyColumn()};
        $held = $customer->id === null ? 0.0 : $this->heldByTheListedMarkets(kind: $kind, customerId: $customer->id);

        if ($held === 0.0) {
            return $column;
        }

        $own = round((float) $column - $held, self::DECIMALS);

        return $kind === MarketBalanceKind::Loyalty && $own === floor($own) ? (int) $own : $own;
    }

    /**
     * The rows of a statement, narrowed to the market being served for a market that answers from its own account (E-04).
     *
     * A statement is the trail behind a balance, so it follows the same switch: a market reading its own account is shown the movements
     * that market records, and a market reading the one column is shown every movement but those of the listed markets, whose money is not in
     * its figure. While no market is listed that is every movement, as every statement shows today. A ledger whose attribution migration has
     * not run records no market, so nothing is narrowed there either.
     *
     * The rows written before any market existed carry no market at all. They are not shown to a switched-over market, which is right --
     * they are the default market's history -- and they are still rows of the statement the default market shows.
     *
     * @param Builder<covariant Model> $rows
     * @return Builder<covariant Model>
     */
    public function onlyTheMarketsRows(Builder $rows, MarketBalanceKind $kind, ?string $market = null): Builder
    {
        $code = $this->countryOf($market);
        $listed = $this->listedMarkets();

        if ($listed === [] || !$this->attribution->marketIsRecordedIn($kind->ledgerTable())) {
            return $rows;
        }

        if (!in_array($code, $listed, true)) {
            $shops = array_merge(...array_map(StorefrontCountry::storefrontsIn(...), $listed));

            return $rows->where(static fn (Builder $others) => $others
                ->whereNull(MarketBalanceKind::MARKET_COLUMN)
                ->orWhereNotIn(MarketBalanceKind::MARKET_COLUMN, $shops));
        }

        return StorefrontCountry::onlyRowsOf(country: $code, rows: $rows, column: MarketBalanceKind::MARKET_COLUMN);
    }

    /** The wallet money of the market being served. */
    public function wallet(User|GuardUser $customer, ?string $market = null): float|int|null
    {
        return $this->balance(kind: MarketBalanceKind::Wallet, customer: $customer, market: $market);
    }

    /**
     * The loyalty points of the market being served.
     *
     * Not cast: a market that is not switched over answers the attribute exactly as it stands, which is what every reader of it had before
     * this switch existed -- casting it would quietly floor a fractional balance that the column can hold. The account path rounds to a
     * whole point, because an account column holds decimals and a point has never had any.
     */
    public function points(User|GuardUser $customer, ?string $market = null): float|int|null
    {
        return $this->balance(kind: MarketBalanceKind::Loyalty, customer: $customer, market: $market);
    }

    /** The country of the market a caller names, or of the storefront being served when it names none; empty when neither says. */
    private function countryOf(?string $market): string
    {
        return StorefrontCountry::of((string) ($market ?? StorefrontCatalog::country()));
    }
}
