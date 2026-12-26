<?php

namespace App\Services\Money;

use App\Models\AdminWallet;
use App\Models\OrderTransaction;
use App\Models\Scopes\StaffCountryOrderScope;
use App\Models\WithdrawRequest;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Storefront\StorefrontCurrency;
use Closure;
use Illuminate\Contracts\Database\Query\Builder as ConditionsOfAQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What a running balance can truthfully be said to be counted in (d:144).
 *
 * `seller_wallets` holds one row per shop, and every sale of the shop adds to it whatever market it was made in. `admin_wallets` holds the
 * platform's in the same way until its chains are kept apart. The currency of such a balance is therefore no fact of its row, and the row is given no
 * column that would have to claim one: it is the currency of the SALES that made it, which each sale's own `order_transactions` row records. One
 * currency among them is the balance's. Two make a number that is in none.
 *
 * What a shop of two countries holds in each of them is the ledger's to say ({@see \App\Services\Marketplace\VendorLedger::balancesByCurrency()}).
 */
final class WhatABalanceIsCountedIn
{
    /** What a sale records of its money, on a row of `order_transactions`. */
    private const WHAT_A_SALE_IS_IN = ['currency_code', 'currency_rate'];

    private const FIGURES_OF_THE_PLATFORM = ['inhouse_earning', 'commission_earned', 'delivery_charge_earned', 'total_tax_collected', 'pending_amount'];

    public function __construct(private readonly StorefrontCurrency $storefrontCurrency)
    {
    }

    public function theWalletOfTheShop(int|string $sellerId): MoneyOfABalance
    {
        return $this->theWalletsOfTheShops(sellerIds: [$sellerId])[$sellerId];
    }

    /**
     * @param iterable<int|string> $sellerIds
     *
     * @return array<int|string, MoneyOfABalance> by the id of the shop's owner
     */
    public function theWalletsOfTheShops(iterable $sellerIds): array
    {
        $sales = $this->salesOfTheShops(sellerIds: $sellerIds);

        return collect($sellerIds)->mapWithKeys(fn (int|string $sellerId): array => [
            $sellerId => $this->moneyOf(sales: $sales->where('seller_id', $sellerId)),
        ])->all();
    }

    /**
     * The condition a sale of `order_transactions` meets when it was made in this one currency. The store's own is every sale that records no other, as
     * {@see currencyOf()} reads them.
     *
     * @return Closure(ConditionsOfAQuery): mixed
     */
    public function salesIn(MoneyOfABalance $money): Closure
    {
        $own = $this->ownCurrency();
        $code = $money->currencyCode() ?? $own;

        return static fn (ConditionsOfAQuery $sale): ConditionsOfAQuery => $code === $own
            ? $sale->whereNull('currency_code')->orWhereIn('currency_code', ['', $own])->orWhereNull('currency_rate')->orWhere('currency_rate', '!=', 1)
            : $sale->where(['currency_code' => $code, 'currency_rate' => 1]);
    }

    /** The wallets of all the shops added together, which is what the vendor earning report shows. */
    public function theWalletsOfEveryShop(): MoneyOfABalance
    {
        return $this->moneyOf(sales: $this->currenciesOf(sales: $this->settledSalesOfShops()));
    }

    /**
     * The row of the platform's own wallet its dashboard shows. An order paid in advance is in it from the day it is placed, so here a sale counts before it
     * is delivered.
     *
     * A currency with a row of its own is not in this one, unless it was sold in before that row was opened: what had been added by then has stayed here.
     */
    public function theWalletOfThePlatform(): MoneyOfABalance
    {
        $openedOn = PlatformWalletChain::areKeptApart() && PlatformWalletChain::columnsAreRecorded()
            ? AdminWallet::query()->whereNotNull(PlatformWalletChain::CURRENCY_COLUMN)->orderByDesc('created_at')
                ->pluck('created_at', PlatformWalletChain::CURRENCY_COLUMN)
            : collect();

        return $this->moneyOf(sales: $this->currenciesOf(sales: $this->sales())->reject(
            fn (object $sale): bool => $this->neverWentIntoTheSharedRow(sale: $sale, ownRowOpenedOn: $openedOn->get($this->currencyOf(sale: $sale) ?? '')),
        ));
    }

    /**
     * The platform's own wallet as its dashboard shows it: one for each currency it is kept in, the store's own first, and the rows of several companies in
     * one currency added together. While it is not kept apart by currency that is the one row it has always been.
     *
     * @return non-empty-list<array{money: MoneyOfABalance, figures: array<string, float>}>
     */
    public function theWalletsOfThePlatform(): array
    {
        $rows = AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID);
        if (!PlatformWalletChain::areKeptApart() || !PlatformWalletChain::columnsAreRecorded()) {
            return [$this->walletOf(rows: $rows->limit(1)->get(), money: $this->theWalletOfThePlatform())];
        }
        $kept = $rows->get()->groupBy(function (AdminWallet $row): string {
            $code = strtoupper(trim((string) $row->{PlatformWalletChain::CURRENCY_COLUMN}));

            return $code === $this->ownCurrency() ? '' : $code;
        })->sortKeys();

        return [
            $this->walletOf(rows: $kept->pull('') ?? collect(), money: $this->theWalletOfThePlatform()),
            ...$kept->map(fn (Collection $rows, string $code): array => $this->walletOf(rows: $rows, money: new MoneyOfABalance([$code])))->values(),
        ];
    }

    /**
     * What each of these withdrawal requests of a shop is in, by the id of the request: what it recorded when it was filed, and for one that recorded nothing
     * what its shop had sold in by the day it was asked for, so that a first sale in a second country says nothing about the requests made before it. The
     * day is `created_at`: `updated_at` moves when the platform approves or refuses the request, and a decision does not change what an amount is in.
     *
     * @param iterable<WithdrawRequest> $requests a list of them or one page of it
     *
     * @return array<int, MoneyOfABalance>
     */
    public function theRequests(iterable $requests): array
    {
        [$recorded, $unrecorded] = collect(iterator_to_array($requests, preserve_keys: false))
            ->partition(static fn (WithdrawRequest $request): bool => (string) $request->currency_code !== '');
        $sales = $this->salesOfTheShops(sellerIds: $unrecorded->pluck('seller_id')->filter()->unique());

        return $recorded->mapWithKeys(static fn (WithdrawRequest $request): array => [$request->id => new MoneyOfABalance([$request->currency_code])])
            ->union($unrecorded->mapWithKeys(fn (WithdrawRequest $request): array => [$request->id => $this->moneyOf(
                sales: $sales->where('seller_id', $request->seller_id)->reject(
                    static fn (object $sale): bool => $request->created_at !== null && $request->created_at->toDateTimeString() < $sale->first_sold_at,
                ),
            )]))
            ->all();
    }

    /** @return array{money: MoneyOfABalance, figures: array<string, float>} */
    private function walletOf(Collection $rows, MoneyOfABalance $money): array
    {
        return ['money' => $money, 'figures' => collect(self::FIGURES_OF_THE_PLATFORM)->mapWithKeys(static fn (string $figure): array => [$figure => (float) $rows->sum($figure)])->all()];
    }

    /** @param iterable<int|string> $sellerIds */
    private function salesOfTheShops(iterable $sellerIds): Collection
    {
        $sellerIds = collect($sellerIds)->all();

        return $sellerIds === []
            ? collect()
            : $this->currenciesOf(sales: $this->settledSalesOfShops()->whereIn('seller_id', $sellerIds)->select('seller_id')->groupBy('seller_id'));
    }

    /** A sale of a shop is in its wallet once it is settled, not when it is placed. */
    private function settledSalesOfShops(): Builder
    {
        return $this->sales()->where(['seller_is' => 'seller', 'status' => 'disburse']);
    }

    /** Every sale, whatever countries a request is narrowed to: a balance adds them all, and only which currencies they are in is said of them. */
    private function sales(): Builder
    {
        return OrderTransaction::withoutGlobalScope(StaffCountryOrderScope::class);
    }

    /** One row for each currency these sales were made in, with the day of the first. Nothing before the columns that say so exist. */
    private function currenciesOf(Builder $sales): Collection
    {
        return Schema::hasColumns($sales->getModel()->getTable(), self::WHAT_A_SALE_IS_IN)
            ? $sales->addSelect(self::WHAT_A_SALE_IS_IN)->selectRaw('MIN(created_at) as first_sold_at')->groupBy(self::WHAT_A_SALE_IS_IN)->toBase()->get()
            : collect();
    }

    private function moneyOf(Collection $sales): MoneyOfABalance
    {
        $own = $this->ownCurrency();
        $currencies = $sales->map(fn (object $sale): string => $this->currencyOf(sale: $sale) ?? $own)->unique()->sort()->values()->all();

        return new MoneyOfABalance($currencies ?: [$own]);
    }

    /** The currency a sale records, read as every document reads it: a rate other than one says nothing that is honoured. */
    private function currencyOf(object $sale): ?string
    {
        $code = strtoupper(trim((string) $sale->currency_code));

        return $code !== '' && (float) $sale->currency_rate === 1.0 ? $code : null;
    }

    /** The code of the store's own money, in which a sale that records none is counted. Where the store converts, that is a unit of rates and has none. */
    private function ownCurrency(): string
    {
        return getWebConfig('currency_model') === MULTI_CURRENCY ? '' : strtoupper(trim((string) $this->storefrontCurrency->platformCurrencyCode()));
    }

    /** A sale is written a moment before the row it opens, so a currency kept apart from its first sale has the two within a day of each other. */
    private function neverWentIntoTheSharedRow(object $sale, ?Carbon $ownRowOpenedOn): bool
    {
        return $ownRowOpenedOn !== null && $sale->first_sold_at >= $ownRowOpenedOn->copy()->subDay()->toDateTimeString();
    }
}
