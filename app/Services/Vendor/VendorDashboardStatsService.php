<?php

namespace App\Services\Vendor;

use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerRevenueCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real vendor dashboard KPIs (Phase 1.4).
 *
 * The brief is explicit: never display a fake percentage change when no comparison period exists.
 * `compare()` therefore returns null for the change whenever the baseline is absent, and callers
 * render "no comparison data" instead of a fabricated arrow. Growth from a zero baseline is
 * reported as "new" rather than an infinite/100% jump, which is the honest description.
 *
 * The comparison maths is pure and unit-testable; the queries are thin and defensive (missing
 * tables degrade to zeroes rather than fatals, since this runs on a dashboard).
 *
 * The same rule applied to the currency a figure is in (E-18): while `gcc.seller.revenue_by_currency` is on, "revenue this month" names the
 * currency it is in, and a month whose orders were taken in more than one has no single figure and no percentage at all -- a change between
 * a riyal figure and a dirham figure is as invented as a change against a period with no data. Off, which is the default, every figure and
 * every statement here is what it has always been.
 */
class VendorDashboardStatsService
{
    public const DIR_UP   = 'up';
    public const DIR_DOWN = 'down';
    public const DIR_FLAT = 'flat';

    /** No one figure and no comparison, because the window's orders were not all taken in the same currency. */
    public const STATE_CURRENCIES_DIFFER = 'currencies_differ';

    /**
     * An order belongs to a seller only when BOTH columns say so.
     *
     * `orders.seller_id` is not a seller id on its own: the cart and the order writer both store an in-house order as
     * `seller_id = 1` (`CartManager.php:593`, `OrderManager.php:3049`, `($product->added_by == 'admin') ? 1 : ...`),
     * and seller 1 is an ordinary registered vendor. `seller_is` is what separates the two, which is why the schema
     * carries `idx_orders_seller_is_seller_id` and why `OrderDetail::ofSeller` pairs them.
     */
    private const A_SELLERS_OWN_ORDER = 'seller';

    public function __construct(private readonly SellerRevenueCurrency $currency)
    {
    }

    /**
     * Honest period-over-period comparison.
     *
     * @return array{current:float, previous:?float, change:?float, direction:?string, state:string}
     *         state: comparable | no_baseline | new
     */
    public function compare(float $current, ?float $previous): array
    {
        // No prior period at all -> we must not invent a trend.
        if ($previous === null) {
            return ['current' => $current, 'previous' => null, 'change' => null, 'direction' => null, 'state' => 'no_baseline'];
        }

        // Baseline of zero: any positive value is "new", not an infinite percentage.
        if ($previous == 0.0) {
            return [
                'current'   => $current,
                'previous'  => 0.0,
                'change'    => null,
                'direction' => $current > 0 ? self::DIR_UP : self::DIR_FLAT,
                'state'     => $current > 0 ? 'new' : 'comparable',
            ];
        }

        $change = (($current - $previous) / abs($previous)) * 100;

        return [
            'current'   => $current,
            'previous'  => $previous,
            'change'    => round($change, 1),
            'direction' => $this->direction($change),
            'state'     => 'comparable',
        ];
    }

    private function direction(float $change): string
    {
        if (abs($change) < 0.05) {
            return self::DIR_FLAT;
        }
        return $change > 0 ? self::DIR_UP : self::DIR_DOWN;
    }

    /**
     * Inventory alerts a seller actually acts on.
     * @return array{low_stock:int, out_of_stock:int, threshold:int}
     */
    public function inventoryAlerts(int $sellerId, int $lowStockThreshold = 5): array
    {
        $empty = ['low_stock' => 0, 'out_of_stock' => 0, 'threshold' => $lowStockThreshold];

        if (!Schema::hasTable('products')) {
            return $empty;
        }

        try {
            $base = DB::table('products')->where('user_id', $sellerId)->where('added_by', 'seller');

            return [
                'low_stock'    => (clone $base)->where('current_stock', '>', 0)
                                    ->where('current_stock', '<=', $lowStockThreshold)->count(),
                'out_of_stock' => (clone $base)->where('current_stock', '<=', 0)->count(),
                'threshold'    => $lowStockThreshold,
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    /**
     * Revenue and order count for a window.
     *
     * With `gcc.seller.revenue_by_currency` on the figure carries `currency_code`, and a window whose orders were taken in more than one
     * currency carries no figure at all: `revenue` is null, each currency keeps its own real figure under `revenue_by_currency`, and
     * `revenue_refused_because` says why. The count is never withheld -- an order in Riyadh and an order in Dubai are two orders.
     *
     * @return array{revenue:?float, orders:int, currency_code?:?string, revenue_by_currency?:list<array<string, mixed>>, revenue_refused_because?:string}
     */
    public function salesSummary(int $sellerId, string $from, string $to): array
    {
        $empty = ['revenue' => 0.0, 'orders' => 0];

        if (!Schema::hasTable('orders')) {
            return $empty;
        }

        if ($this->currency->isEnabled()) {
            return $this->salesSummaryByCurrency($sellerId, $from, $to) ?? $empty;
        }

        try {
            $rows = DB::table('orders')
                ->where('seller_id', $sellerId)
                ->where('seller_is', self::A_SELLERS_OWN_ORDER)
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(order_amount), 0) as revenue')
                ->first();

            return [
                'revenue' => (float) ($rows->revenue ?? 0),
                'orders'  => (int) ($rows->order_count ?? 0),
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    /**
     * The same window, counted by the currency each order was taken in.
     *
     * One query rather than the combined one plus a split: the sum across currencies is never computed at all, so there is no misleading
     * figure anywhere for a later reader to pick up. Null means the query failed, which the caller renders as it always did.
     *
     * @return array<string, mixed>|null
     */
    private function salesSummaryByCurrency(int $sellerId, string $from, string $to): ?array
    {
        try {
            $rows = DB::table('orders')
                ->where('seller_id', $sellerId)
                ->where('seller_is', self::A_SELLERS_OWN_ORDER)
                ->whereBetween('created_at', [$from, $to])
                ->groupBy(SellerRevenueCurrency::CURRENCY_COLUMN)
                ->selectRaw(
                    SellerRevenueCurrency::CURRENCY_COLUMN . ' as revenue_currency, COUNT(*) as order_count, '
                    . 'COALESCE(SUM(order_amount), 0) as revenue',
                )
                ->get();
        } catch (\Throwable) {
            return null;
        }

        $byCurrency = [];
        $orders = 0;

        foreach ($rows as $row) {
            $code = $this->currency->codeOf($row->revenue_currency);
            $byCurrency[$code] = (float) ($byCurrency[$code] ?? 0) + (float) $row->revenue;
            $orders += (int) $row->order_count;
        }

        ksort($byCurrency);

        return $this->figureOf($byCurrency) + ['orders' => $orders];
    }

    /**
     * One revenue figure named by its currency, or no figure and the reason, in the words every other seller surface of this rule uses.
     *
     * `revenue_by_currency` travels even when there is one currency, because the comparison against the previous window is worked out from
     * it: a window that was refused a figure still has to say what each of its currencies really earned.
     *
     * @param  array<string, float>  $byCurrency
     * @return array<string, mixed>
     */
    private function figureOf(array $byCurrency): array
    {
        $money = $this->currency->revenue($byCurrency);

        return [
            'revenue' => $money['revenue'],
            'currency_code' => $money['currency_code'],
            'revenue_by_currency' => $money['revenue_by_currency'],
        ] + ($money['revenue_refused_because'] === null ? [] : ['revenue_refused_because' => $money['revenue_refused_because']]);
    }

    /**
     * Sales for a window compared against the immediately preceding window of equal length.
     * When the shop has no history before the current window, the comparison is reported as
     * `no_baseline` rather than a fabricated percentage.
     */
    public function salesWithComparison(int $sellerId, string $from, string $to): array
    {
        $current = $this->salesSummary($sellerId, $from, $to);

        $fromTs = strtotime($from);
        $toTs   = strtotime($to);
        $span   = max(1, $toTs - $fromTs);

        $prevFrom = date('Y-m-d H:i:s', $fromTs - $span);
        $prevTo   = date('Y-m-d H:i:s', $fromTs - 1);

        $hasHistory = $this->hasOrdersBefore($sellerId, $from);
        $previous = $hasHistory ? $this->salesSummary($sellerId, $prevFrom, $prevTo) : null;

        return [
            'revenue' => $this->compareRevenue($current, $previous),
            'orders'  => $this->compare((float) $current['orders'], $previous ? (float) $previous['orders'] : null),
            'period'  => ['from' => $from, 'to' => $to],
        ];
    }

    /**
     * Revenue against the previous window, which is a comparison only while both windows hold ONE currency and the SAME one.
     *
     * A percentage between a riyal figure and a dirham figure is not a percentage, and a window that mixes currencies has no figure to take
     * a percentage of. Both cases are the same refusal, and both carry what each currency really earned so the card has something true to
     * print. While the switch is off this is the comparison the dashboard has always made, including the `(float) null` reading of a window
     * the query could not answer.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    private function compareRevenue(array $current, ?array $previous): array
    {
        if (!$this->currency->isEnabled()) {
            return $this->compare((float) $current['revenue'], $previous ? (float) $previous['revenue'] : null);
        }

        $code = $current['currency_code'] ?? null;
        $comparable = $code !== null && ($previous === null || ($previous['currency_code'] ?? null) === $code);

        if (!$comparable) {
            return [
                'current' => null,
                'previous' => null,
                'change' => null,
                'direction' => null,
                'state' => self::STATE_CURRENCIES_DIFFER,
                'currency_code' => null,
                'revenue_by_currency' => $current['revenue_by_currency'] ?? [],
                'revenue_refused_because' => SellerMarketTotals::CURRENCIES_DIFFER,
            ];
        }

        return $this->compare((float) $current['revenue'], $previous === null ? null : (float) $previous['revenue'])
            + ['currency_code' => $code, 'revenue_by_currency' => $current['revenue_by_currency'] ?? []];
    }

    private function hasOrdersBefore(int $sellerId, string $before): bool
    {
        if (!Schema::hasTable('orders')) {
            return false;
        }
        try {
            return DB::table('orders')
                ->where('seller_id', $sellerId)
                ->where('seller_is', self::A_SELLERS_OWN_ORDER)
                ->where('created_at', '<', $before)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
