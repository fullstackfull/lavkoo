<?php

namespace App\Services\Marketplace;

use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\SellerVerificationDocument;
use App\Services\Platform\Policy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seller performance scorecard (Phase 3, Stage A).
 *
 * The platform reports on seller *earnings* and *tax*, but nowhere on seller *quality*: fulfilment,
 * cancellations, returns, refunds, rating, moderation strikes. This computes those from the data the
 * rest of the phase already produces — orders, refund requests, reviews, the product-moderation
 * trail, the vendor ledger, and the KYC standing — and derives a health tier from them.
 *
 * Every number here maps to a real column (measured, not invented): order_status is the platform's
 * own vocabulary (delivered / canceled / returned / failed / …); a product's seller is
 * products.user_id; a review is active at status 1; a refunded line is order_details.refund_request.
 * Missing tables degrade to zero rather than fataling, so this is safe on a partial install.
 *
 * Connected, not a vanity page: the tier is a value other stages (SLA, disputes, featured placement)
 * can consume, and `deriveTier()` is a pure function so those callers get the same answer this screen
 * shows.
 */
class SellerScorecardService
{
    public const TIER_NEW = 'new';        // not enough activity to judge — never labelled good or bad
    public const TIER_GOOD = 'good';
    public const TIER_WATCH = 'watch';
    public const TIER_AT_RISK = 'at_risk';

    /** Order statuses that count as fulfilled / cancelled / returned — the platform's real vocabulary. */
    private const STATUS_DELIVERED = 'delivered';
    private const STATUS_CANCELED = 'canceled';
    private const STATUS_RETURNED = 'returned';
    private const STATUS_FAILED = 'failed';

    public function __construct(private readonly ?SellerVerificationService $verification = null)
    {
    }

    /**
     * The orders, or the products, of the markets whoever is asking was granted; null for a job, the panels and everybody nothing limits (k:206).
     */
    private function grantedOrders(): ?Builder
    {
        return app(SellerMarketScope::class)->grantedOrderIds();
    }

    private function grantedProducts(int|string $sellerId): ?Builder
    {
        $markets = app(SellerMarketScope::class);

        return $markets->boundGrant() === null
            ? null
            : $markets->narrowQuery(Product::ofSeller(sellerId: $sellerId))->select('products.id');
    }

    /**
     * The full scorecard for one seller.
     *
     * @return array<string, mixed>
     */
    public function scorecard(int|string $sellerId): array
    {
        $orders = $this->orderCounts($sellerId);
        $reviews = $this->reviewStats($sellerId);
        $refunds = $this->refundStats($sellerId);
        $strikes = $this->moderationStrikes($sellerId);

        $total = (int) $orders['total'];
        $rate = fn (int $n) => $total > 0 ? round($n / $total, 4) : 0.0;

        $metrics = [
            'seller_id' => (int) $sellerId,
            'orders_total' => $total,
            'delivered' => (int) $orders['delivered'],
            'canceled' => (int) $orders['canceled'],
            'returned' => (int) $orders['returned'],
            'failed' => (int) $orders['failed'],
            'fulfillment_rate' => $rate((int) $orders['delivered']),
            'cancellation_rate' => $rate((int) $orders['canceled']),
            'return_rate' => $rate((int) $orders['returned']),
            'items_total' => (int) $refunds['items_total'],
            'items_refunded' => (int) $refunds['items_refunded'],
            'refund_rate' => $refunds['items_total'] > 0 ? round($refunds['items_refunded'] / $refunds['items_total'], 4) : 0.0,
            'avg_rating' => $reviews['avg'],
            'review_count' => (int) $reviews['count'],
            'moderation_strikes' => (int) $strikes,
            'kyc_status' => $this->kycStatus($sellerId),
        ];

        $metrics['tier'] = $this->deriveTier($metrics);

        return $metrics;
    }

    /**
     * Derive the health tier from a metrics array — a pure function so every consumer agrees.
     *
     * A seller with no orders and no reviews is 'new' (insufficient data), never 'good' or 'at_risk':
     * judging a seller who has not traded yet would be noise, not signal.
     */
    public function deriveTier(array $m): string
    {
        $orders = (int) ($m['orders_total'] ?? 0);
        $reviewCount = (int) ($m['review_count'] ?? 0);

        if ($orders === 0 && $reviewCount === 0 && (int) ($m['moderation_strikes'] ?? 0) === 0) {
            return self::TIER_NEW;
        }

        $crossed = array_values($this->crossed(m: $m));

        return match (true) {
            in_array(self::TIER_AT_RISK, $crossed, true) => self::TIER_AT_RISK,
            in_array(self::TIER_WATCH, $crossed, true) => self::TIER_WATCH,
            default => self::TIER_GOOD,
        };
    }

    /**
     * Which of the marks lie over a line, and over which one: the reason of the tier.
     *
     * @return array<string, string> self::TIER_WATCH or self::TIER_AT_RISK by the name of the mark
     */
    public function crossed(array $m): array
    {
        $rating = ($m['avg_rating'] ?? null) !== null ? (float) $m['avg_rating'] : null;
        $isRatedEnough = (int) ($m['review_count'] ?? 0) >= 5; // one bad review should not sink a seller
        $crossed = [];

        foreach ($this->lines() as $tier => $line) {
            $crossed += array_fill_keys(array_keys(array_filter([
                'cancellation' => (float) ($m['cancellation_rate'] ?? 0) > $line['cancellation'],
                'return' => (float) ($m['return_rate'] ?? 0) > $line['return'],
                'refund' => (float) ($m['refund_rate'] ?? 0) > $line['refund'],
                'strikes' => (int) ($m['moderation_strikes'] ?? 0) >= $line['strikes'],
                'rating' => $isRatedEnough && $rating !== null && $rating < $line['rating'],
            ])), $tier);
        }

        return $crossed;
    }

    /**
     * The lines the marketplace set, the graver first. They were fixed here while the SLA thresholds beside them were editable, so an operator could raise the
     * return ceiling to 10% and still watch every seller who passed 5% — two policies about the same number, one of them invisible.
     *
     * @return array<string, array{cancellation: float, return: float, refund: float, rating: float, strikes: int}>
     */
    public function lines(): array
    {
        $policy = app(Policy::class);

        // Written out rather than built by concatenation: a settings key assembled from pieces is
        // one nothing can find, and the whole point of the registry is that every rule is locatable.
        return [
            self::TIER_AT_RISK => [
                'cancellation' => $policy->float('health_at_risk_cancellation_rate'),
                'return' => $policy->float('health_at_risk_return_rate'),
                'refund' => $policy->float('health_at_risk_refund_rate'),
                'rating' => $policy->float('health_at_risk_rating'),
                'strikes' => $policy->int('health_at_risk_strikes'),
            ],
            self::TIER_WATCH => [
                'cancellation' => $policy->float('health_watch_cancellation_rate'),
                'return' => $policy->float('health_watch_return_rate'),
                'refund' => $policy->float('health_watch_refund_rate'),
                'rating' => $policy->float('health_watch_rating'),
                'strikes' => $policy->int('health_watch_strikes'),
            ],
        ];
    }

    // ---- the individual metrics, each from a measured column ----

    private function orderCounts(int|string $sellerId): array
    {
        $empty = ['total' => 0, 'delivered' => 0, 'canceled' => 0, 'returned' => 0, 'failed' => 0];
        if (!Schema::hasTable('orders')) {
            return $empty;
        }

        // Marketplace orders for this seller. seller_is='seller' excludes in-house/admin orders, which
        // are not a seller's performance.
        $base = DB::table('orders')->where('seller_id', $sellerId)->where('seller_is', 'seller')
            ->when($this->grantedOrders(), static fn (QueryBuilder $orders, Builder $granted): QueryBuilder => $orders->whereIn('id', $granted));

        return [
            'total' => (clone $base)->count(),
            'delivered' => (clone $base)->where('order_status', self::STATUS_DELIVERED)->count(),
            'canceled' => (clone $base)->where('order_status', self::STATUS_CANCELED)->count(),
            'returned' => (clone $base)->where('order_status', self::STATUS_RETURNED)->count(),
            'failed' => (clone $base)->where('order_status', self::STATUS_FAILED)->count(),
        ];
    }

    private function refundStats(int|string $sellerId): array
    {
        if (!Schema::hasTable('order_details')) {
            return ['items_total' => 0, 'items_refunded' => 0];
        }

        $base = OrderDetail::ofSeller(sellerId: $sellerId)
            ->when($this->grantedOrders(), static fn (Builder $lines, Builder $granted): Builder => $lines->whereIn('order_details.order_id', $granted));

        return [
            'items_total' => (clone $base)->count(),
            // refund_request is 0 when none; any non-zero means a refund was requested on that line.
            'items_refunded' => (clone $base)->where('refund_request', '!=', 0)->count(),
        ];
    }

    private function reviewStats(int|string $sellerId): array
    {
        if (!Schema::hasTable('reviews') || !Schema::hasTable('products')) {
            return ['avg' => null, 'count' => 0];
        }

        // A review belongs to a seller through its product (products.user_id). Active reviews only.
        $q = DB::table('reviews')
            ->join('products', 'products.id', '=', 'reviews.product_id')
            ->where('products.user_id', $sellerId)
            ->where('products.added_by', 'seller')
            ->where('reviews.status', 1)
            ->when($this->grantedProducts($sellerId), static fn (QueryBuilder $reviews, Builder $granted): QueryBuilder => $reviews->whereIn('products.id', $granted));

        $count = (clone $q)->count();
        $avg = $count > 0 ? (clone $q)->avg('reviews.rating') : null;

        return ['avg' => $avg !== null ? round((float) $avg, 2) : null, 'count' => $count];
    }

    private function moderationStrikes(int|string $sellerId): int
    {
        if (!Schema::hasTable('product_moderation_events') || !Schema::hasTable('products')) {
            return 0;
        }

        // Rejections and suspensions on this seller's products — the negative moderation outcomes.
        return DB::table('product_moderation_events')
            ->join('products', 'products.id', '=', 'product_moderation_events.product_id')
            ->where('products.user_id', $sellerId)
            ->where('products.added_by', 'seller')
            ->whereIn('product_moderation_events.action', ['rejected', 'suspended'])
            ->when($this->grantedProducts($sellerId), static fn (QueryBuilder $events, Builder $granted): QueryBuilder => $events->whereIn('products.id', $granted))
            ->count();
    }

    private function kycStatus(int|string $sellerId): string
    {
        $service = $this->verification ?? app(SellerVerificationService::class);

        return $service->overallStatus($sellerId);
    }
}
