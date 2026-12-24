<?php

namespace App\Services\Marketplace;

use App\Models\LegalEntity;
use App\Models\OrderItemCommissionEdit;
use App\Models\RefundRequest;
use App\Services\DeliveryManBalanceService;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentQuery;
use Illuminate\Contracts\Database\Query\Builder as Query;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which lines of a shop's account a request held to some markets may read (k:206).
 *
 * A line of a sale belongs to the market of its order. Any other -- a payout, a correction, a withdrawal, cash a rider handed over -- belongs to the
 * country of the company it names, or of the currency it names where it names no company. One that names neither, or only the store's own money, is of
 * the default store: that is what every line was before the platform sold anywhere else. A shop that sells in one market reads those of its own.
 *
 * One figure over all of it, such as the shop's one wallet, is for whoever holds every market the shop does. Nothing is asked and nothing narrowed for
 * a request that is not held to some markets, which is every one while the switch is off.
 */
final class AccountInTheGrant
{
    private const LINE_OF_AN_ORDER = 'order_details';

    private const REFUND_OF_A_LINE = 'refund_order_details';

    public function __construct(
        private readonly SellerMarketScope $markets,
        private readonly AccountsPerMarket $accounts,
        private readonly DeliveryManBalanceService $riders,
    ) {
    }

    public function isNarrowed(): bool
    {
        return $this->markets->boundGrant() !== null;
    }

    /** Whether they may be told a figure that is over everything the shop holds. */
    public function showsTheWholeOf(int|string $sellerId): bool
    {
        return !$this->isNarrowed() || $this->markets->holdsTheMarketsOfTheShop(sellerId: $sellerId);
    }

    /**
     * @template TQuery of Query
     *
     * @param TQuery $lines rows of `vendor_ledger_entries`
     * @return TQuery
     */
    public function ofTheLedger(Query $lines, int|string $sellerId): Query
    {
        if (!$this->isNarrowed()) {
            return $lines;
        }

        $sales = $this->referencesToAnOrder();

        return $lines->where(function (Query $line) use ($sales, $sellerId): void {
            foreach ($sales as $reference => $rowsOfTheGrant) {
                $line->orWhere(static fn (Query $sale): Query => $sale->where('reference_type', $reference)->whereIn('reference_id', $rowsOfTheGrant));
            }

            $line->orWhere(fn (Query $other): Query => $this->ofTheCountriesHeld(
                rows: $other->where(static fn (Query $type): Query => $type->whereNull('reference_type')->orWhereNotIn('reference_type', array_keys($sales))),
                sellerId: $sellerId,
                currency: 'currency',
                company: $this->companyColumnOf(table: 'vendor_ledger_entries'),
            ));
        });
    }

    /** @param Builder $payouts rows of `vendor_payout_requests` */
    public function ofThePayouts(Builder $payouts, int|string $sellerId): Builder
    {
        return $this->isNarrowed()
            ? $this->ofTheCountriesHeld(rows: $payouts, sellerId: $sellerId, currency: 'currency', company: $this->companyColumnOf(table: 'vendor_payout_requests'))
            : $payouts;
    }

    /** @param Builder $rows of a table that names its currency in `currency_code` where it names one: withdrawals, and the cash a rider hands over */
    public function namingACurrency(Builder $rows, int|string $sellerId): Builder
    {
        if (!$this->isNarrowed()) {
            return $rows;
        }

        $table = $rows->getModel()->getTable();

        return $this->ofTheCountriesHeld(rows: $rows, sellerId: $sellerId, currency: Schema::hasColumn($table, 'currency_code') ? 'currency_code' : null);
    }

    /**
     * The balances of a list that names a market of each, without those of a market they do not hold.
     *
     * @param array<string, array<string, mixed>> $balances
     * @return array<string, array<string, mixed>>
     */
    public function ofTheBalances(array $balances, int|string $sellerId): array
    {
        return $this->isNarrowed()
            ? array_filter($balances, fn (array $balance): bool => $balance['market'] === null
                ? $this->readsWhatNamesNoMarket(sellerId: $sellerId)
                : $this->accounts->mayChange($balance['market']))
            : $balances;
    }

    /**
     * The currencies whose lines they read, or null for every one.
     *
     * @return list<string>|null
     */
    public function currencies(int|string $sellerId): ?array
    {
        return $this->isNarrowed()
            ? [...$this->otherCurrencies(held: true), ...($this->readsWhatNamesNoMarket(sellerId: $sellerId) ? [$this->storesOwnCurrency()] : [])]
            : null;
    }

    /** Whether a line that names no market is theirs to read: they hold the default store's country, or all the shop has. */
    public function readsWhatNamesNoMarket(int|string $sellerId): bool
    {
        return $this->showsTheWholeOf(sellerId: $sellerId)
            || $this->accounts->mayChange(StorefrontCountry::of(StorefrontResolver::fromConfig()->defaultCountry()));
    }

    /**
     * Whether the one wallet of a rider is theirs to read.
     *
     * It holds what a rider earned and what cash they carry in every market of the shop, until each currency has a balance of its own. From then on it
     * is the store's own money, and is read by whoever reads that.
     */
    public function readsTheWalletOfARider(int|string $sellerId): bool
    {
        return $this->riders->isKeptPerCurrency() ? $this->readsWhatNamesNoMarket(sellerId: $sellerId) : $this->showsTheWholeOf(sellerId: $sellerId);
    }

    /** Whether money of this currency is theirs to take from a rider, or to pay one: it moves the balance of that currency, or the one wallet. */
    public function mayMoveTheMoneyOfARider(?string $currencyCode, int|string $sellerId): bool
    {
        $other = $this->riders->isKeptPerCurrency() ? $this->riders->otherThanThePlatforms(currencyCode: $currencyCode) : null;

        return $other === null
            ? $this->readsTheWalletOfARider(sellerId: $sellerId)
            : !$this->isNarrowed() || in_array($other, $this->currencies(sellerId: $sellerId), true);
    }

    /** @return array<string, EloquentQuery|Query> what a line of a sale refers to => the ids of such rows of the granted orders */
    private function referencesToAnOrder(): array
    {
        $orders = $this->markets->grantedOrderIds();

        return array_filter([
            self::LINE_OF_AN_ORDER => DB::table('order_details')->whereIn('order_id', clone $orders)->select('id'),
            self::REFUND_OF_A_LINE => Schema::hasTable('refund_requests')
                ? RefundRequest::withoutGlobalScopes()->whereIn('order_id', clone $orders)->select('id')
                : null,
            OrderItemCommissionEdit::LEDGER_REFERENCE => Schema::hasTable('order_item_commission_edits')
                ? OrderItemCommissionEdit::query()->whereIn('order_id', clone $orders)->select('id')
                : null,
        ]);
    }

    private function ofTheCountriesHeld(Query $rows, int|string $sellerId, ?string $currency, ?string $company = null): Query
    {
        $held = $this->accounts->countriesHeld();

        if ($held === null) {
            return $rows;
        }

        $namesNoMarket = $this->readsWhatNamesNoMarket(sellerId: $sellerId);
        $others = $this->otherCurrencies();
        $othersHeld = $this->otherCurrencies(held: true);

        return $rows->where(static function (Query $row) use ($held, $namesNoMarket, $others, $othersHeld, $currency, $company): void {
            if ($company !== null) {
                $row->whereIn($company, LegalEntity::withoutGlobalScopes()->whereIn('country', $held)->select('id'));
            }

            $row->orWhere(static function (Query $unowned) use ($namesNoMarket, $others, $othersHeld, $currency, $company): void {
                if ($company !== null) {
                    $unowned->whereNull($company);
                }

                $unowned->where(static function (Query $money) use ($namesNoMarket, $others, $othersHeld, $currency): void {
                    if ($currency === null) {
                        $money->whereRaw($namesNoMarket ? '1 = 1' : '1 = 0');

                        return;
                    }

                    $money->whereIn($currency, $othersHeld);

                    if ($namesNoMarket) {
                        $money->orWhereNull($currency)->orWhereNotIn($currency, $others);
                    }
                });
            });
        });
    }

    /** @return list<string> the currencies that are not the store's own: of every country, or of those they hold */
    private function otherCurrencies(bool $held = false): array
    {
        $storefronts = StorefrontResolver::fromConfig();
        $keys = array_filter(
            $storefronts->configuredCountries(),
            fn (string $key): bool => !$held || $this->accounts->mayChange(StorefrontCountry::of($key)),
        );

        return array_values(array_unique(array_diff(array_map($storefronts->currencyOf(...), $keys), [$this->storesOwnCurrency()])));
    }

    private function storesOwnCurrency(): string
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->currencyOf($storefronts->defaultCountry());
    }

    private function companyColumnOf(string $table): ?string
    {
        return Schema::hasTable('legal_entities') && Schema::hasColumn($table, LedgerChain::ENTITY_COLUMN) ? LedgerChain::ENTITY_COLUMN : null;
    }
}
