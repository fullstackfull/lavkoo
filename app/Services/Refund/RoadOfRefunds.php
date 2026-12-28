<?php

namespace App\Services\Refund;

use App\Models\RefundRequest;
use App\Models\RefundStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The way a return goes, from the door of the customer back to the shop: how many stand at each stop, where one of them stands, and how its money is made up. */
final class RoadOfRefunds
{
    /** The stops in their order. A request that was refused leaves the road and stands at none of them. */
    public const WAY = ['pending', 'approved', 'refunded'];

    /** @return Collection<string, int> the requests at every stop and beside the road, as many as the list of whoever is asking holds: all of them, or those of one shop */
    public function counts(int|string|null $ofTheShop = null): Collection
    {
        $found = $this->requests(ofTheShop: $ofTheShop)->groupBy('status')->selectRaw('status, count(*) as requests')->pluck('requests', 'status');

        return collect(RefundRequest::STATUSES)->mapWithKeys(static fn (string $status): array => [$status => (int) ($found[$status] ?? 0)]);
    }

    /** Since when the request of a shop waits that nobody has answered for the longest time. */
    public function longestWaitOf(int|string $shop): ?Carbon
    {
        $since = $this->requests(ofTheShop: $shop)->where('status', 'pending')->min('created_at');

        return $since ? Carbon::parse($since) : null;
    }

    /** @return array{at: int, isRefused: bool, refusedWhen: ?Carbon, stops: list<array{key: string, when: ?Carbon, state: string}>} */
    public function of(RefundRequest $refund): array
    {
        $moments = $this->moments(refund: $refund);
        $isRefused = $refund['status'] === 'rejected';
        $at = $isRefused ? (int) $moments->has('approved') : (int) array_search($refund['status'], self::WAY, true);

        $stops = [];
        foreach (self::WAY as $place => $status) {
            $stops[] = [
                'key' => $status,
                'when' => $place > $at ? null : ($status === 'pending' ? $refund['created_at'] : $moments[$status] ?? null),
                'state' => $place > $at ? 'ahead' : ($place === $at && !$isRefused ? 'here' : 'done'),
            ];
        }

        return ['at' => $at, 'isRefused' => $isRefused, 'refusedWhen' => $isRefused ? $moments['rejected'] ?? null : null, 'stops' => $stops];
    }

    /**
     * What the money that goes back is made up of, each part drawn from where the one before it ended.
     *
     * @param array<string, int|float> $summary what {@see \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails()} answers
     * @return array<string, array{from: float, to: float, isLess: bool}> by the name of the figure, in shares of the highest of them
     */
    public static function falls(array $summary, int|float $quantity): array
    {
        $price = (float) $summary['product_price'] * $quantity;
        $steps = ['total_price' => $price, 'product_discount' => -$summary['product_discount'], 'tax' => $summary['tax']];
        $less = ['coupon_discount' => -$summary['coupon_discount'], 'referral_discount' => -$summary['referral_discount'], 'cashier_discount' => -$summary['cashier_discount']];
        $highest = max($price, (float) $summary['sub_total'], 0.0) ?: 1.0;
        $share = static fn (float $amount): float => round(max(0, min(1, $amount / $highest)), 4);

        $falls = [];
        $stands = 0.0;
        foreach ([...$steps, 'sub_total' => null, ...$less, 'total_refundable_amount' => null] as $name => $step) {
            $before = $step === null ? 0.0 : $stands;
            $stands += (float) $step;
            $falls[$name] = ['from' => $share(min($before, $stands)), 'to' => $share(max($before, $stands)), 'isLess' => $step !== null && $step < 0];
        }

        return $falls;
    }

    private function requests(int|string|null $ofTheShop): Builder
    {
        return RefundRequest::query()->whereHas('order', static fn (Builder $order): Builder => $ofTheShop === null
            ? $order
            : $order->where(['seller_is' => 'seller', 'seller_id' => $ofTheShop]));
    }

    /** @return Collection<string, Carbon> when it last came to each of them */
    private function moments(RefundRequest $refund): Collection
    {
        return collect($refund->refundStatus)->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->mapWithKeys(static fn (RefundStatus $moment): array => [(string) $moment->status => $moment->created_at])
            ->filter();
    }
}
