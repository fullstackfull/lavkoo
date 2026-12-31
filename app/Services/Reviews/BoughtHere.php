<?php

namespace App\Services\Reviews;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Review;
use Illuminate\Support\Collection;

/** Which reviews were written by somebody who really bought the product in this shop. The number of an order on the review is not proof enough: it has to be theirs and hold the product. */
final class BoughtHere
{
    /**
     * @param iterable<Review> $reviews
     * @return array<int|string, true> by the number of the review
     */
    public function among(iterable $reviews): array
    {
        $ofAnOrder = Collection::make([...$reviews])->filter(static fn (Review $review): bool => $review->order_id && $review->customer_id && $review->product_id);
        if ($ofAnOrder->isEmpty()) {
            return [];
        }
        $orders = Order::query()->withoutGlobalScopes()
            ->whereIn('id', $ofAnOrder->pluck('order_id')->unique())
            ->where('is_guest', 0)
            ->pluck('customer_id', 'id');
        $lines = OrderDetail::query()->withoutGlobalScopes()
            ->whereIn('order_id', $orders->keys())
            ->whereIn('product_id', $ofAnOrder->pluck('product_id')->unique())
            ->get(['order_id', 'product_id'])
            ->mapWithKeys(static fn (OrderDetail $line): array => ["{$line->order_id}-{$line->product_id}" => true]);

        return $ofAnOrder
            ->filter(static fn (Review $review): bool => (int) $orders->get($review->order_id) === (int) $review->customer_id && $lines->has("{$review->order_id}-{$review->product_id}"))
            ->mapWithKeys(static fn (Review $review): array => [$review->id => true])
            ->all();
    }
}
