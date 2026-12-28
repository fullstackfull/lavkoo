<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerMoney;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * What the sales of a period came to, in the currency each was taken in, and never as one sum of several.
 *
 * The rollup keeps it beside its other dimensions (`analytics_daily`, dimension `currency`): the revenue of every other row was added up before anybody could
 * ask which money it was in, so those rows cannot be told apart afterwards. A day rolled up before the dimension existed has none, and its total is read as the
 * store's own money, which is all there was.
 */
final class TakingsByCurrency
{
    public const DIMENSION = 'currency';

    private const TOTAL = 'totals';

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
        $takings = [];

        foreach ($this->byDay(rollup: $rollup) as $ofTheDay) {
            foreach ($ofTheDay as $code => $revenue) {
                $takings[$code] = $this->money->shown(amount: ($takings[$code] ?? 0) + $revenue, currency: $code);
            }
        }

        return $takings;
    }

    /** @return array<string, array<string, float>> each rolled up day that sold something => currency code => what its sales came to */
    public function byDay(Builder $rollup): array
    {
        $days = $rollup
            ->whereIn('dimension', [self::DIMENSION, self::TOTAL])
            ->where('revenue', '>', 0)
            ->selectRaw('date, dimension, dimension_key code, SUM(revenue) revenue')
            ->groupBy('date', 'dimension', 'dimension_key')
            ->get()
            ->groupBy(static fn (object $row): string => substr((string) $row->date, 0, 10));

        return $days->map(function (Collection $rows): array {
            $named = $rows->where('dimension', self::DIMENSION);

            return $named->isNotEmpty()
                ? $this->byCode($named)
                : $this->byCode([(object) ['code' => null, 'revenue' => $rows->sum('revenue')]]);
        })->all();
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
