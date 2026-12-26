<?php

namespace App\Services\SellerIntelligence;

use App\Models\SellerInsight;
use App\Services\Marketplace\AccountInTheGrant;
use App\Services\Marketplace\InsightsInTheGrant;
use App\Services\Marketplace\OperationsPolicy;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerMoney;
use App\Services\Marketplace\SellerRevenueCurrency;
use App\Services\Marketplace\SlaService;
use App\Services\Marketplace\VendorLedger;
use App\Services\SellerCenter\Revenue;
use App\Services\SellerIntelligence\Producers\InventoryRiskProducer;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller's day, in numbers that were counted rather than estimated.
 *
 * Every figure here comes from a query over real rows. There is no forecasting, no smoothing and no
 * projection — a briefing that guessed would be read as fact the next morning and acted on.
 *
 * The comparison is the part that carries the meaning. "124 orders" says nothing without yesterday's
 * number beside it, and a percentage against a day that had no orders is arithmetic that produces
 * infinity, so it is reported as null and the client says "no comparison" rather than "+∞%".
 *
 * The same reasoning about the CURRENCY (E-18): while `gcc.seller.revenue_by_currency` is on the day's revenue names the currency it is in,
 * a day whose orders were taken in more than one has no single figure, and no percentage is taken between two days in different currencies.
 * Off, which is the default, the figures, the answer keys and the statements are what they have always been.
 */
class DailyBriefingService
{
    public function __construct(
        private readonly ControlTowerService $tower,
        private readonly SlaService $sla,
        private readonly VendorLedger $ledger,
        private readonly SellerMarketTotals $totals,
        private readonly SellerRevenueCurrency $revenueCurrency,
        private readonly SellerMoney $money,
        private readonly SellerMarketScope $markets,
        private readonly AccountInTheGrant $account,
        private readonly InsightsInTheGrant $insights,
        private readonly OperationsPolicy $policy,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function forSeller(int|string $sellerId, ?Carbon $day = null): array
    {
        $day ??= now();
        $today = $this->dayFigures($sellerId, $day->copy()->startOfDay(), $day->copy()->endOfDay());
        $yesterday = $this->dayFigures(
            $sellerId,
            $day->copy()->subDay()->startOfDay(),
            $day->copy()->subDay()->endOfDay(),
        );

        return [
            'date' => $day->toDateString(),
            'today' => $today,
            'previous_day' => $yesterday,
            'change' => $this->change($today, $yesterday),
            'waiting' => $this->waiting($sellerId),
            'issues' => $this->tower->summary($sellerId),
            'balance' => $this->balance($sellerId),
        ];
    }

    /** How many of the waiting orders have their deadline worked out one by one. */
    private const SLA_SCAN_LIMIT = 500;

    /**
     * What happened in a window.
     *
     * Revenue counts delivered lines only, matching every other revenue figure in the platform. A
     * briefing that counted placed orders as revenue would disagree with the statement, the reports
     * and the payout — four numbers for one question.
     *
     * @return array<string, mixed>
     */
    private function dayFigures(int|string $sellerId, Carbon $from, Carbon $to): array
    {
        if (!Schema::hasTable('orders')) {
            return ['orders' => 0, 'revenue' => 0.0, 'cancelled' => 0, 'returned' => 0];
        }

        $orders = $this->ordersOf($sellerId)
            ->whereBetween('created_at', [$from, $to]);

        // One definition of revenue for the whole platform: delivered lines, net of the line's own
        // discount. The briefing, the home KPIs, reconciliation and the payout all read it here.
        $money = $this->revenueOfDay($sellerId, $from, $to);

        return [
            'orders' => (clone $orders)->count(),
            'revenue' => $money['revenue'],
            'cancelled' => (clone $orders)->where('order_status', 'canceled')->count(),
            'returned' => (clone $orders)->where('order_status', 'returned')->count(),
        ] + $money['named'];
    }

    /**
     * The day's revenue, and the keys that say which currency it is in while the switch is on.
     *
     * Off is the one statement and the one figure the briefing has always carried, rounded exactly as it was. On, the day is counted by
     * currency and the single figure is published only where the day holds one, to that currency's decimals -- the rest of the answer keeps
     * every count it had, because a count has no currency.
     *
     * @return array{revenue: ?float, currency_code: ?string, named: array<string, mixed>}
     */
    private function revenueOfDay(int|string $sellerId, Carbon $from, Carbon $to): array
    {
        if (!$this->revenueCurrency->isEnabled()) {
            return ['revenue' => round(Revenue::total($sellerId, $from, $to), app(StorefrontCurrency::class)->finestDecimals()), 'currency_code' => null, 'named' => []];
        }

        $money = $this->revenueCurrency->revenue(Revenue::totalsByCurrency($sellerId, $from, $to));
        $refused = $money['revenue_refused_because'];

        return [
            'revenue' => $money['revenue'] === null ? null : $this->money->shown(amount: $money['revenue'], currency: $money['currency_code']),
            'currency_code' => $money['currency_code'],
            'named' => [
                'currency_code' => $money['currency_code'],
                'revenue_by_currency' => $money['revenue_by_currency'],
            ] + ($refused === null ? [] : ['revenue_refused_because' => $refused]),
        ];
    }

    /**
     * What is waiting for the seller right now, counted rather than derived from issues.
     *
     * These are the operational queues — orders to ship, returns to answer — and they are counted
     * directly because a seller acts on the queue, not on the issue about the queue. An issue may
     * have been dismissed; the order still needs shipping.
     *
     * @return array<string, mixed>
     */
    private function waiting(int|string $sellerId): array
    {
        $awaiting = 0;
        $atRisk = 0;

        if (Schema::hasTable('orders')) {
            $queue = $this->ordersOf($sellerId)
                ->whereIn('order_status', SlaService::AWAITING_SELLER_STATUSES);

            // Counted in the database rather than from the rows read below: a seller with a
            // thousand orders to ship must not be told they have five hundred.
            $awaiting = (clone $queue)->count();

            // The deadline is worked out per row, so that part is bounded. The oldest first, which
            // is where the ones already past their deadline are.
            $orders = $queue->orderBy('created_at')->limit(self::SLA_SCAN_LIMIT)->get(['id', 'created_at']);
            $hoursAtRisk = $this->policy->slaBands()['soon'] / 60;

            foreach ($orders as $order) {
                $hoursLeft = $this->sla->hoursUntilDeadline(Carbon::parse($order->created_at));

                // Late already, or in the hours in which the countdown of a row is amber or red: what the tab this number leads to shows.
                if ($hoursLeft !== null && $hoursLeft <= $hoursAtRisk) {
                    $atRisk++;
                }
            }
        }

        return [
            'awaiting_shipment' => $awaiting,
            'sla_at_risk' => $atRisk,
            'returns_to_answer' => $this->pendingRefunds($sellerId),
            'low_stock_products' => $this->lowStockCount($sellerId),
        ];
    }

    /** The orders of the shop, in the markets whoever is asking was granted (k:206). */
    private function ordersOf(int|string $sellerId): QueryBuilder
    {
        return DB::table('orders')
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->when($this->markets->grantedOrderIds(), static fn (QueryBuilder $orders, Builder $granted): QueryBuilder => $orders->whereIn('id', $granted));
    }

    private function pendingRefunds(int|string $sellerId): int
    {
        if (!Schema::hasTable('refund_requests') || !Schema::hasTable('orders')) {
            return 0;
        }

        return (int) DB::table('refund_requests')
            ->join('orders', 'orders.id', '=', 'refund_requests.order_id')
            ->where('orders.seller_is', 'seller')
            ->where('orders.seller_id', $sellerId)
            ->where('refund_requests.status', 'pending')
            ->when($this->markets->grantedOrderIds(), static fn (QueryBuilder $refunds, Builder $granted): QueryBuilder => $refunds->whereIn('orders.id', $granted))
            ->count();
    }

    private function lowStockCount(int|string $sellerId): int
    {
        if (!Schema::hasTable('seller_insights')) {
            return 0;
        }

        // From the issue store rather than a second stock query: the threshold that decides "low"
        // lives in the inventory detector, and asking here would mean a second definition of it.
        //
        // The producer, not the category: stale and overstocked lines are inventory issues too, and
        // counting them here told a seller with fifty slow movers that fifty things were running out.
        return (int) $this->insights->narrow(insights: SellerInsight::forSeller($sellerId), sellerId: $sellerId)
            ->open()
            ->where('type', InventoryRiskProducer::TYPE)
            ->sum('affected_count');
    }

    /**
     * What the shop holds, in the money it holds it in (K-04.2).
     *
     * This was the worst of the four: a shop with 100 riyals and 40 dirhams was briefed
     * `{"currency":"SAR","pending":0,"withdrawable":140}` — a riyal-plus-dirham total printed **under the riyal's own code**,
     * which is worse than an unlabelled sum because it reads as a checked figure. Where the account holds more than one currency
     * there is no single figure and no single code: both are withheld with the reason, and each currency's own real figures are
     * given. A shop in one currency is briefed exactly the three keys it was briefed before, under the code of the currency its
     * account is in: a shop that sells only in Kuwait was told how many riyals it holds, and it holds dinars.
     *
     * @return array<string, mixed>
     */
    private function balance(int|string $sellerId): array
    {
        $ledger = $this->ledger->readBy($this->account);
        $account = $ledger->account($sellerId);
        $money = $this->totals->money($account);

        if ($money['refused_because'] !== null) {
            return [
                'currency' => null,
                'pending' => null,
                'withdrawable' => null,
                'balance_by_currency' => $money['by_currency'],
                'totals_refused_because' => $money['refused_because'],
            ];
        }

        $balances = $ledger->balances($sellerId);
        $currency = (string) array_key_first($account) ?: $this->ledger->baseCurrency();

        return [
            'currency' => $currency,
            'pending' => $this->money->shown(amount: $balances['pending'], currency: $currency),
            'withdrawable' => $this->money->shown(amount: $ledger->withdrawable($sellerId), currency: $currency),
        ];
    }

    /**
     * Day over day, as percentages where a percentage means anything.
     *
     * A day that had no orders has no percentage to compare against — dividing by it produces
     * infinity, and reporting "+∞%" or silently substituting 100 would both be lies. Null says there
     * is no comparison, and the client says so.
     *
     * @param  array<string, mixed>  $today
     * @param  array<string, mixed>  $yesterday
     * @return array<string, float|null>
     */
    private function change(array $today, array $yesterday): array
    {
        $change = [];

        foreach (['orders', 'revenue', 'cancelled', 'returned'] as $key) {
            $now = $today[$key] ?? null;
            $before = $yesterday[$key] ?? null;

            $change[$key] = $now === null || $before === null || (float) $before <= 0
                ? null
                : round((((float) $now - (float) $before) / (float) $before) * 100, 1);
        }

        // Two days in different currencies have no percentage between them, and a day that mixes currencies has no figure to take one of.
        // Both keys are absent while the switch is off, so this changes nothing there.
        if (($today['currency_code'] ?? null) !== ($yesterday['currency_code'] ?? null)) {
            $change['revenue'] = null;
        }

        return $change;
    }
}
