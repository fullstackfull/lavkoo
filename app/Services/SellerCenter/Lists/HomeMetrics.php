<?php

namespace App\Services\SellerCenter\Lists;

use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerRevenueCurrency;
use App\Services\SellerCenter\Revenue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The period figures on Seller Home (handoff 07.1).
 *
 * Six KPIs, a trend line with its comparison, and the top products for the period. Every figure is
 * counted from real rows through `Revenue`, so the number here and the number on the statement are
 * the same number.
 *
 * The comparison is the part that carries the meaning — "218 orders" says nothing without last
 * week's figure beside it — which is also why a comparison against a period with no data renders
 * `—` rather than an invented percentage.
 *
 * The same reasoning about the CURRENCY a figure is in (E-18): while `gcc.seller.revenue_by_currency` is on, the two money KPIs and the
 * trend say which currency they are in, and a period whose orders were taken in more than one has no single figure, no percentage and no
 * one line — each currency keeps its own real figures and the reason travels with them. Off, which is the default, every figure, every
 * answer key and every statement here is what it has always been.
 */
class HomeMetrics
{
    private const DAYS = ['today' => 1, '7d' => 7, '30d' => 30, '90d' => 90];

    public function __construct(private readonly SellerRevenueCurrency $currency)
    {
    }

    /** @return array{from: Carbon, to: Carbon, previousFrom: Carbon, previousTo: Carbon, days: int} */
    public function window(string $period): array
    {
        $days = self::DAYS[$period] ?? 7;
        $to = now()->endOfDay();
        $from = now()->subDays($days - 1)->startOfDay();

        return [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'previousFrom' => (clone $from)->subDays($days),
            'previousTo' => (clone $from)->subSecond(),
        ];
    }

    /**
     * The six KPIs, each with its comparison and whether the move is an improvement.
     *
     * Delta colour is by meaning, not by sign: a cancellation rate going up is worsening even
     * though the arrow points up (handoff 04 §28).
     *
     * @return array<int, array<string, mixed>>
     */
    public function kpis(int $sellerId, string $period): array
    {
        $window = $this->window($period);

        $sales = $this->sales($sellerId, $window);
        $units = Revenue::units($sellerId, $window['from'], $window['to']);
        $previousUnits = Revenue::units($sellerId, $window['previousFrom'], $window['previousTo']);

        $orders = $this->orderCount($sellerId, $window['from'], $window['to']);
        $previousOrders = $this->orderCount($sellerId, $window['previousFrom'], $window['previousTo']);

        $cancelled = $this->orderCount($sellerId, $window['from'], $window['to'], ['canceled', 'failed']);
        $returned = $this->orderCount($sellerId, $window['from'], $window['to'], ['returned']);
        $previousCancelled = $this->orderCount($sellerId, $window['previousFrom'], $window['previousTo'], ['canceled', 'failed']);
        $previousReturned = $this->orderCount($sellerId, $window['previousFrom'], $window['previousTo'], ['returned']);

        $averageOrder = $sales['current'] === null ? null : ($orders > 0 ? $sales['current'] / $orders : 0.0);
        $previousAverage = $sales['previous'] === null ? null : ($previousOrders > 0 ? $sales['previous'] / $previousOrders : 0.0);

        $cancellationRate = $orders > 0 ? ($cancelled / $orders) * 100 : null;
        $previousCancellationRate = $previousOrders > 0 ? ($previousCancelled / $previousOrders) * 100 : null;
        $returnRate = $orders > 0 ? ($returned / $orders) * 100 : null;
        $previousReturnRate = $previousOrders > 0 ? ($previousReturned / $previousOrders) * 100 : null;

        return [
            $this->moneyKpi('sales', $sales['current'], $sales['previous'], $sales, $sales['by_currency']),
            $this->kpi('orders', $orders, $previousOrders, moreIsBetter: true),
            $this->kpi('units', $units, $previousUnits, moreIsBetter: true),
            // No per-currency average: the divisor is the window's order COUNT, which is not kept by currency, so a window of two
            // currencies has no average to publish for either of them. The figure is withheld with its reason rather than guessed.
            $this->moneyKpi('avg_order_value', $averageOrder, $previousAverage, $sales, []),
            $this->rateKpi('cancellation', $cancellationRate, $previousCancellationRate, moreIsBetter: false),
            $this->rateKpi('return_rate', $returnRate, $previousReturnRate, moreIsBetter: false),
        ];
    }

    /**
     * The window's sales and the previous window's, and which currency they are in.
     *
     * While the switch is off this is the pair of totals the KPIs have always read, in the same order, and `named` is false so no key is
     * added to any answer. While it is on the two windows are counted by currency, and the figures are published only where the window
     * holds ONE currency and the comparison only where both windows hold the SAME one -- a percentage between a riyal figure and a dirham
     * figure is not a percentage. A previous window with no sales at all is no comparison rather than another currency, which is what it
     * has always been.
     *
     * @param  array{from: Carbon, to: Carbon, previousFrom: Carbon, previousTo: Carbon, days: int}  $window
     * @return array{named: bool, current: ?float, previous: ?float, currency_code: ?string, by_currency: list<array<string, mixed>>, refused_because: ?string}
     */
    private function sales(int $sellerId, array $window): array
    {
        if (!$this->currency->isEnabled()) {
            return [
                'named' => false,
                'current' => Revenue::total($sellerId, $window['from'], $window['to']),
                'previous' => Revenue::total($sellerId, $window['previousFrom'], $window['previousTo']),
                'currency_code' => null,
                'by_currency' => [],
                'refused_because' => null,
            ];
        }

        $currentRows = Revenue::totalsByCurrency($sellerId, $window['from'], $window['to']);
        $previousRows = Revenue::totalsByCurrency($sellerId, $window['previousFrom'], $window['previousTo']);
        $current = $this->currency->revenue($currentRows);
        $previous = $this->currency->revenue($previousRows);

        $comparable = $current['currency_code'] !== null
            && ($previousRows === [] || $previous['currency_code'] === $current['currency_code']);

        return [
            'named' => true,
            'current' => $current['revenue'],
            'previous' => $comparable ? $previous['revenue'] : null,
            'currency_code' => $current['currency_code'],
            'by_currency' => $current['revenue_by_currency'],
            'refused_because' => $current['revenue_refused_because']
                ?? ($comparable ? null : SellerMarketTotals::CURRENCIES_DIFFER),
        ];
    }

    /**
     * A money KPI, which says which currency it is in only while the switch is on.
     *
     * @param  array{named: bool, currency_code: ?string, refused_because: ?string}  $sales
     * @param  list<array<string, mixed>>  $byCurrency
     * @return array<string, mixed>
     */
    private function moneyKpi(string $key, ?float $value, ?float $previous, array $sales, array $byCurrency): array
    {
        $kpi = $this->kpi($key, $value, $previous, moreIsBetter: true, money: true);

        return $sales['named'] === false ? $kpi : $kpi + [
            'currency_code' => $sales['currency_code'],
            'by_currency' => $byCurrency,
            'refused_because' => $sales['refused_because'],
        ];
    }

    /**
     * The trend series: one point per day for the period, plus the same for the period before it.
     *
     * @return array{labels: array<int, string>, current: array<int, float>, previous: array<int, float>}
     */
    public function trend(int $sellerId, string $period): array
    {
        $window = $this->window($period);
        $days = min($window['days'], 90);

        if ($this->currency->isEnabled()) {
            return $this->trendByCurrency($sellerId, $days);
        }

        $current = [];
        $previous = [];
        $labels = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $day = now()->subDays($offset);
            $current[] = Revenue::total($sellerId, $day->copy()->startOfDay(), $day->copy()->endOfDay());

            $comparison = $day->copy()->subDays($days);
            $previous[] = Revenue::total($sellerId, $comparison->copy()->startOfDay(), $comparison->copy()->endOfDay());

            // Only the ends and the middle are labelled; a 90-day axis of dates is unreadable.
            $labels[] = $day->format('j M');
        }

        return [
            'labels' => $this->thinLabels($labels),
            'current' => $current,
            'previous' => $previous,
        ];
    }

    /**
     * The same trend, kept apart by the currency each day's orders were taken in (E-18).
     *
     * A line whose points are riyals on some days and riyals plus dirhams on others is not a line, so where the period holds more than one
     * currency there is no single series: `current` and `previous` carry nulls, each currency keeps its own real series under
     * `by_currency`, and `refused_because` says why. A period in one currency -- every seller of one market -- gets exactly the series the
     * chart has always drawn, with the currency's code beside it.
     *
     * @return array{labels: list<string>, current: list<?float>, previous: list<?float>, currency_code: ?string, by_currency: list<array<string, mixed>>, refused_because: ?string}
     */
    private function trendByCurrency(int $sellerId, int $days): array
    {
        $labels = [];
        $points = [];
        $codes = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $day = now()->subDays($offset);
            $comparison = $day->copy()->subDays($days);

            $point = [
                'current' => Revenue::totalsByCurrency($sellerId, $day->copy()->startOfDay(), $day->copy()->endOfDay()),
                'previous' => Revenue::totalsByCurrency($sellerId, $comparison->copy()->startOfDay(), $comparison->copy()->endOfDay()),
            ];

            $points[] = $point;
            $codes = array_merge($codes, array_keys($point['current']), array_keys($point['previous']));
            $labels[] = $day->format('j M');
        }

        $codes = array_values(array_unique($codes));
        sort($codes);
        $codes = $codes === [] ? [$this->currency->codeOf(null)] : $codes;

        $series = [];
        foreach ($codes as $code) {
            $series[$code] = [
                'currency_code' => $code,
                'current' => array_map(static fn (array $point): float => (float) ($point['current'][$code] ?? 0), $points),
                'previous' => array_map(static fn (array $point): float => (float) ($point['previous'][$code] ?? 0), $points),
            ];
        }

        $sole = count($codes) === 1 ? reset($series) : null;

        return [
            'labels' => $this->thinLabels($labels),
            'current' => $sole['current'] ?? array_fill(0, count($points), null),
            'previous' => $sole['previous'] ?? array_fill(0, count($points), null),
            'currency_code' => $sole === null ? null : $sole['currency_code'],
            'by_currency' => $sole === null ? array_values($series) : [],
            'refused_because' => $sole === null ? SellerMarketTotals::CURRENCIES_DIFFER : null,
        ];
    }

    /**
     * The period's best-selling products, ranked by revenue, with what the card prints for each.
     *
     * Returns `rows`, the `currency_code` those figures are in while the switch is on, and `refused_because` -- which
     * is set, with no rows, when the window holds more than one currency and a ranking by revenue therefore has no
     * meaning. The caller already renders `null` (the service did not answer) apart from an empty list, so the card
     * now has four states rather than three: not answered, refused, nothing sold, and a list.
     *
     * @return array{rows: list<array<string, mixed>>, currency_code: string|null, refused_because: string|null}
     */
    public function topProducts(int $sellerId, string $period, int $limit = 6): array
    {
        $empty = ['rows' => [], 'currency_code' => null, 'refused_because' => null];
        $window = $this->window($period);
        $lines = Revenue::lines($sellerId, $window['from'], $window['to']);

        if ($lines === null || !Schema::hasTable('products')) {
            return $empty;
        }

        /*
         * "Top products BY REVENUE" needs one currency to be a ranking at all. With the switch on, a window whose
         * orders were taken in more than one has no figure to rank by and no figure to print per row, and there is no
         * rate to turn them into one -- so the card refuses, in the same words as the payout screen, the ledger
         * statement, the stock value, the two seller reports, the reconciliation and the seller analytics summary.
         * It does not rank by some other quantity instead: inventing a second meaning for "top" would be a product
         * decision, and a refusal a seller can read is worth more than a list they cannot trust.
         *
         * Off, which is the default, nothing below runs and the card is the plain sum it has always meant to be.
         */
        if ($this->currency->isEnabled()) {
            $money = $this->currency->revenue(Revenue::totalsByCurrency($sellerId, $window['from'], $window['to']));

            if ($money['revenue_refused_because'] !== null) {
                return ['rows' => [], 'currency_code' => null, 'refused_because' => $money['revenue_refused_because']];
            }

            $empty['currency_code'] = $money['currency_code'];
        }

        /*
         * `products` arrives as a DERIVED table of the four columns this card reads, under aliases, rather than as
         * `products` itself. Joining the table made the query fail on EVERY engine: {@see Revenue::lines()} filters
         * `created_at`, `delivery_status` and `seller_id` unqualified, and `products` carries `created_at` too, so
         * the predicate was ambiguous -- `ambiguous column name: created_at` on SQLite, `1052 Column 'created_at' in
         * WHERE is ambiguous` on MySQL and MariaDB. Qualifying the columns inside `lines()` would rewrite the
         * statement every other caller issues, which the dormancy pin exists to prevent, so the join is what changes.
         * {@see Revenue::totalsByCurrency()} solves the same problem the same way for `orders`.
         */
        $rows = $this->shelf($lines, Revenue::NET_LINE, $limit);

        return ['rows' => $rows, 'currency_code' => $empty['currency_code'], 'refused_because' => null];
    }

    /**
     * The same shelf ranked by the pieces sold, for a period whose money is of more than one currency and can therefore rank nothing.
     *
     * @return array<int, array{id: int, name: string, sku: ?string, units: int, stock: int}>
     */
    public function mostSold(int $sellerId, string $period, int $limit = 6): array
    {
        $window = $this->window($period);
        $lines = Revenue::lines($sellerId, $window['from'], $window['to']);

        if ($lines === null || !Schema::hasTable('products')) {
            return [];
        }

        return array_map(static function (array $row): array {
            unset($row['revenue']);

            return $row;
        }, $this->shelf($lines, 'order_details.qty', $limit));
    }

    /** @return array<int, array<string, mixed>> */
    private function shelf(Builder $lines, string $rankedBy, int $limit): array
    {
        return $lines
            ->joinSub(
                DB::table('products')->select([
                    'id AS top_product_id',
                    'name AS top_product_name',
                    'code AS top_product_code',
                    'current_stock AS top_product_stock',
                ]),
                'top_products',
                'top_products.top_product_id',
                '=',
                'order_details.product_id',
            )
            ->groupBy('order_details.product_id', 'top_products.top_product_name', 'top_products.top_product_code', 'top_products.top_product_stock')
            ->orderByDesc(DB::raw('SUM(' . $rankedBy . ')'))
            ->limit($limit)
            ->get([
                'order_details.product_id',
                'top_products.top_product_name',
                'top_products.top_product_code',
                'top_products.top_product_stock',
                DB::raw('SUM(order_details.qty) as units'),
                DB::raw('SUM(' . Revenue::NET_LINE . ') as revenue'),
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->product_id,
                'name' => $row->top_product_name,
                'sku' => $row->top_product_code,
                'units' => (int) $row->units,
                'revenue' => (float) $row->revenue,
                'stock' => (int) $row->top_product_stock,
            ])
            ->all();
    }

    private function orderCount(int $sellerId, Carbon $from, Carbon $to, ?array $statuses = null): int
    {
        if (!Schema::hasTable('orders')) {
            return 0;
        }

        $query = DB::table('orders')
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->whereBetween('created_at', [$from, $to]);

        if ($statuses !== null) {
            $query->whereIn('order_status', $statuses);
        }

        return (int) $query->count();
    }

    private function kpi(string $key, ?float $value, ?float $previous, bool $moreIsBetter, bool $money = false): array
    {
        $change = $value === null || $previous === null ? null : Revenue::change($value, $previous);

        return [
            'key' => $key,
            'value' => $value,
            'money' => $money,
            'delta' => $change === null ? null : ($change > 0 ? '+' : '') . $change . '%',
            'improving' => $change === null ? null : ($change >= 0) === $moreIsBetter,
        ];
    }

    /**
     * A rate KPI moves in points, not in percent — "1.8% up 12%" is a sentence nobody can act on.
     */
    private function rateKpi(string $key, ?float $value, ?float $previous, bool $moreIsBetter): array
    {
        $change = ($value === null || $previous === null) ? null : round($value - $previous, 1);

        return [
            'key' => $key,
            'value' => $value,
            'rate' => true,
            'delta' => $change === null ? null : ($change > 0 ? '+' : '') . $change . 'pt',
            'improving' => $change === null ? null : ($change >= 0) === $moreIsBetter,
        ];
    }

    /** @param array<int, string> $labels */
    private function thinLabels(array $labels): array
    {
        $count = count($labels);
        if ($count <= 8) {
            return $labels;
        }

        $keep = [0, (int) floor($count / 2), $count - 1];

        return array_values(array_filter(
            $labels,
            static fn ($label, $index) => in_array($index, $keep, true),
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
