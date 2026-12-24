<?php

namespace App\Services\SellerCenter;

use App\Models\OrderDetail;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerRevenueCurrency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One definition of a seller's revenue.
 *
 * Delivered lines only, net of the line's own discount. The rule matters more than the formula:
 * the briefing, the home KPIs, reconciliation, the statement and the payout all have to answer the
 * same question with the same number, and the way that stops being true is each of them writing
 * its own `SUM(...)`. When the definition changes, it changes here.
 *
 * "Delivered" rather than "placed" is the deliberate half: money the customer has not received
 * goods for is not revenue, and counting it makes every comparison with the payout wrong.
 */
class Revenue
{
    /** The canonical expression. Every caller selects this rather than writing its own. */
    public const NET_LINE = 'order_details.price * order_details.qty - order_details.discount';

    /** Lines that count: this seller's, delivered, inside the window. */
    public static function lines(int|string $sellerId, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): ?Builder
    {
        if (!Schema::hasTable('order_details')) {
            return null;
        }

        $query = OrderDetail::ofSeller(sellerId: $sellerId)
            ->toBase()
            ->where('delivery_status', 'delivered');

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        // Held to the markets whoever is asking was granted, and to nothing for everybody else (k:206).
        $granted = app(SellerMarketScope::class)->grantedOrderIds();

        return $granted === null ? $query : $query->whereIn('order_details.order_id', $granted);
    }

    public static function total(int|string $sellerId, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): float
    {
        $lines = self::lines($sellerId, $from, $to);

        return $lines === null ? 0.0 : (float) $lines->sum(DB::raw(self::NET_LINE));
    }

    /**
     * The same revenue, kept apart by the currency of the order each line belongs to (E-18).
     *
     * One query, so the split and the total are counted from the same rows and cannot disagree. The orders arrive as a DERIVED table of two
     * columns rather than as `orders` itself, because {@see lines()} filters `delivery_status`, `seller_id` and `created_at` unqualified and
     * the last two exist on `orders` as well: joining the table would make the predicate ambiguous on a real engine, and qualifying the
     * columns in `lines()` would rewrite the statement every existing caller issues -- the one thing a dormant path may not do.
     *
     * @return array<string, float> currency code => revenue, in a settled order
     */
    public static function totalsByCurrency(int|string $sellerId, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        $lines = self::lines($sellerId, $from, $to);

        if ($lines === null) {
            return [];
        }

        $currency = app(SellerRevenueCurrency::class);

        $rows = $lines
            ->joinSub(
                DB::table('orders')->select(['id AS revenue_order_id', SellerRevenueCurrency::CURRENCY_COLUMN . ' AS revenue_currency']),
                'revenue_orders',
                'revenue_orders.revenue_order_id',
                '=',
                'order_details.order_id',
            )
            ->groupBy('revenue_orders.revenue_currency')
            ->get(['revenue_orders.revenue_currency', DB::raw('COALESCE(SUM(' . self::NET_LINE . '), 0) AS revenue')]);

        $byCurrency = [];

        foreach ($rows as $row) {
            $code = $currency->codeOf($row->revenue_currency);
            $byCurrency[$code] = (float) ($byCurrency[$code] ?? 0) + (float) $row->revenue;
        }

        ksort($byCurrency);

        return $byCurrency;
    }

    public static function units(int|string $sellerId, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): int
    {
        $lines = self::lines($sellerId, $from, $to);

        return $lines === null ? 0 : (int) $lines->sum('order_details.qty');
    }

    /**
     * A percentage change, or null when there is nothing to compare against.
     *
     * Null is a deliberate refusal and renders `—`. Reporting "+∞%" against a period with no sales,
     * or silently substituting 100, are both lies a seller would act on.
     */
    public static function change(float $current, float $previous): ?float
    {
        if ($previous <= 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
