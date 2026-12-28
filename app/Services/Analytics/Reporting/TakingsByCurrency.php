<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerMoney;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Query\Builder;

/**
 * What the sales of a period came to, in the currency each was taken in, and never as one sum of several.
 *
 * The rollup keeps it beside its other dimensions (`analytics_daily`, dimension `currency`): the revenue of every other row was added up before anybody could
 * ask which money it was in, so those rows cannot be told apart afterwards. A day rolled up before the dimension existed has none, and is the store's own
 * money, which is all there was.
 */
final class TakingsByCurrency
{
    public const DIMENSION = 'currency';

    public function __construct(
        private readonly SellerMarketTotals $totals,
        private readonly VendorLedger $ledger,
        private readonly SellerMoney $money,
    ) {
    }

    /**
     * The orders among these events, by the currency they were placed in.
     *
     * A value that is not a three-letter code is the store's base currency: a row that recorded none, or that carries the word for the currency MODEL,
     * which `Analytics::currency()` wrote until 2026-12, must not become a currency of its own.
     *
     * @return array<string, float> currency code => what its sales came to
     */
    public function ofOrders(Builder $events): array
    {
        return $this->byCode($events
            ->where('name', AnalyticsEvent::ORDER_PLACED)
            ->selectRaw('currency code, COALESCE(SUM(value), 0) revenue')
            ->groupBy('currency')
            ->get());
    }

    /** @return array<string, float> the same of days that were rolled up */
    public function ofDays(Builder $rollup): array
    {
        return $this->byCode($rollup
            ->where('dimension', self::DIMENSION)
            ->selectRaw('dimension_key code, COALESCE(SUM(revenue), 0) revenue')
            ->groupBy('dimension_key')
            ->get());
    }

    /**
     * One total where there is one currency, and otherwise each currency's own and the reason there is no total.
     *
     * @param array<string, float> $takings
     * @return array{by_currency: list<array<string, mixed>>, combined: array<string, float|int>|null, refused_because: string|null}
     */
    public function shown(array $takings): array
    {
        ksort($takings);

        return $this->totals->money(array_map(static fn (float $revenue): array => ['revenue' => $revenue], $takings));
    }

    /** The currency an event is about: the one it names, and the store's base currency where it names none or carries the word for the currency model. */
    public function codeOf(?string $recorded): string
    {
        $named = strtoupper(trim((string) $recorded));

        return preg_match('/^[A-Z]{3}$/', $named) === 1 ? $named : (string) ($this->ledger->baseCurrency() ?? '');
    }

    /**
     * @param iterable<object{code: string|null, revenue: string|float}> $rows
     * @return array<string, float>
     */
    private function byCode(iterable $rows): array
    {
        $takings = [];

        foreach ($rows as $row) {
            $code = $this->codeOf(recorded: $row->code);
            $takings[$code] = $this->money->shown(amount: ($takings[$code] ?? 0) + (float) $row->revenue, currency: $code);
        }

        return $takings;
    }
}
