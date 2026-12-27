<?php

namespace App\Services\SellerIntelligence;

use App\Services\Storefront\StorefrontCurrency;

/**
 * An amount inside the sentence of an insight: with its currency, and with one amount for each currency when the rows come from markets
 * that trade in different ones, because dirhams and dinars have no sum.
 */
final class InsightMoney
{
    public function __construct(private readonly StorefrontCurrency $currency)
    {
    }

    /**
     * @param  iterable<object>  $rows  each says its market in `storefront_country`; none means the platform's own money
     * @param  callable(object): float  $amountOf
     */
    public function sum(iterable $rows, callable $amountOf): string
    {
        $byMarket = [];
        foreach ($rows as $row) {
            $market = (string) ($row->storefront_country ?? '');
            $byMarket[$market] = ($byMarket[$market] ?? 0.0) + $amountOf($row);
        }

        $byCurrency = [];
        foreach (array_filter($byMarket) as $market => $amount) {
            $code = $this->currency->within(country: $market, callback: fn (): string => (string) $this->currency->money()['currency']);
            $byCurrency[$code]['market'] ??= $market;
            $byCurrency[$code]['amount'] = ($byCurrency[$code]['amount'] ?? 0.0) + $amount;
        }

        if ($byCurrency === []) {
            return $this->of(amount: 0, market: null);
        }

        return implode(' + ', array_map(fn (array $one): string => $this->of(amount: $one['amount'], market: $one['market']), $byCurrency));
    }

    /**
     * The currency the figure beside a warning is in, and none where its rows trade in several: their sum is an amount of no money.
     *
     * @param  iterable<object>  $rows  each says its market in `storefront_country`; none means the platform's own money
     */
    public function currencyOf(iterable $rows): ?string
    {
        $codes = collect($rows)
            ->map(fn (object $row): string => (string) ($row->storefront_country ?? ''))
            ->unique()
            ->map(fn (string $market): string => (string) $this->currency->within(country: $market, callback: fn (): string => (string) $this->currency->money()['currency']))
            ->unique();

        return $codes->count() === 1 ? $codes->first() : null;
    }

    public function of(float $amount, ?string $market): string
    {
        return $this->currency->within(country: $market, callback: fn (): string => $this->currency->money(amount: $amount)['formatted']);
    }
}
