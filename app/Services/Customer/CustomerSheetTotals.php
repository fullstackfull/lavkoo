<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Reports\RowsByCurrency;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Wallet\WalletRowMoney;
use Illuminate\Support\Collection;

/**
 * The two totals above the table of a customer's wallet or loyalty sheet, as the sheet prints them.
 *
 * Neither is one number over two markets. Riyals added to dinars are an amount in no currency, and points are earned, kept and spent in the market they were
 * earned in (E-02, E-04), so points of two markets are not one balance either, although they are never money. {@see HowATotalOverManyCurrenciesIsPrinted} answers
 * for both and ships off: the sheet then prints the one pair of figures it always has. Switched on, it prints the pair once per currency for the wallet and once
 * per market for the points, added up from the rows the sheet lists, so no query is added. Rows that leave nothing to tell apart -- movements that record no
 * currency, points of one market -- print the pair they always have.
 */
final class CustomerSheetTotals
{
    public function __construct(
        private readonly HowATotalOverManyCurrenciesIsPrinted $printing,
        private readonly StorefrontMarketRows $marketRows,
    ) {
    }

    /**
     * @param array{type: string, transactions: iterable<object>, credit: float|int|string|null, debit: float|int|string|null} $sheet
     *
     * @return list<array{caption: ?string, credit: float|int|string|null, debit: float|int|string|null}> the caption is null where there is one pair only
     */
    public function of(array $sheet): array
    {
        $isMoney = $sheet['type'] === MarketBalanceKind::Wallet->value;
        $toldApart = match (true) {
            !$this->printing->aBlockPerCurrency() => [],
            $isMoney => $this->perCurrency(movements: $sheet['transactions']),
            default => $this->perMarket(movements: $sheet['transactions']),
        };

        return $toldApart ?: [[
            'caption' => null,
            'credit' => $isMoney ? usdToDefaultCurrency(amount: $sheet['credit'] ?? 0) : (float) $sheet['credit'],
            'debit' => $isMoney ? usdToDefaultCurrency(amount: $sheet['debit'] ?? 0) : (float) $sheet['debit'],
        ]];
    }

    /**
     * @param iterable<object> $movements
     *
     * @return list<array{caption: ?string, credit: string, debit: string}> nothing where no movement names its currency
     */
    private function perCurrency(iterable $movements): array
    {
        $groups = RowsByCurrency::groupsOf(rows: collect($movements)->map(static fn (object $movement): array => [
            ...WalletRowMoney::of($movement),
            'credit' => $movement->credit,
            'debit' => $movement->debit,
        ]));

        if (count($groups) === 1 && $groups[0]['currency_code'] === null) {
            return [];
        }

        return array_map(static fn (array $group): array => [
            'caption' => count($groups) > 1 ? orderCurrencyCode(order: $group) : null,
            'credit' => orderMoney(order: $group, amount: collect($group['rows'])->sum('credit')),
            'debit' => orderMoney(order: $group, amount: collect($group['rows'])->sum('debit')),
        ], $groups);
    }

    /**
     * @param iterable<object> $movements
     *
     * @return list<array{caption: string, credit: float|int, debit: float|int}> nothing where every movement is of one market
     */
    private function perMarket(iterable $movements): array
    {
        $markets = collect($movements)->groupBy(fn (object $movement): string => $this->marketOf(movement: $movement))->sortKeys();

        return $markets->count() < 2 ? [] : $markets->map(static fn (Collection $ofTheMarket, string $country): array => [
            'caption' => StorefrontChoice::nameOf($country),
            'credit' => $ofTheMarket->sum('credit'),
            'debit' => $ofTheMarket->sum('debit'),
        ])->values()->all();
    }

    /** A movement that names no market is the default storefront's, as every reader of the ledgers takes it ({@see StorefrontMarketRows}). */
    private function marketOf(object $movement): string
    {
        return StorefrontCountry::of((string) data_get($movement, MarketBalanceKind::MARKET_COLUMN)) ?: $this->marketRows->defaultCountry();
    }
}
