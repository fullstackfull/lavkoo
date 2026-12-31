<?php

namespace App\Services\CustomerMessages;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Review;
use App\Services\Marketing\MarketingConsentGate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Orders that have been with their customer for some days and hold something nobody asked about yet. */
final class OrdersToReview
{
    /** Orders whose day came while nothing ran are still asked about; older ones are not, so that switching this on does not write to everybody who ever bought. */
    private const DAYS_CAUGHT_UP = 3;

    public function __construct(
        private readonly MessageRules $rules,
        private readonly MessageOutbox $outbox,
        private readonly MarketingConsentGate $consent,
    ) {
    }

    /** @return int how many invitations will leave */
    public function gather(): int
    {
        if (!$this->consent->enabled() || !$this->outbox->takes(kind: MessageKind::ReviewInvitation)) {
            return 0;
        }
        $day = now()->subDays($this->rules->reviewAfterDays());
        $invited = 0;

        Order::query()
            ->where(['order_status' => 'delivered', 'is_guest' => 0])
            ->whereNotNull('customer_id')
            ->where('order_type', '!=', Order::COUNTER_SALE)
            ->whereIn('id', DB::table('order_status_histories')->where('status', 'delivered')->whereBetween('created_at', [$day->copy()->subDays(self::DAYS_CAUGHT_UP), $day])->select('order_id'))
            ->with('details')
            ->chunkById(200, function (Collection $orders) use (&$invited): void {
                foreach ($orders as $order) {
                    $invited += (int) ($this->notReviewedYet(order: $order) !== [] && $this->outbox->put(
                        kind: MessageKind::ReviewInvitation,
                        about: "review:{$order->id}",
                        customerId: (int) $order->customer_id,
                        market: MarketOfTheMessage::ofOrder(orderId: (int) $order->id),
                        orderId: (int) $order->id,
                    ));
                }
            });

        return $invited;
    }

    /** @return list<string> the names of what was kept and not said anything about; empty when the order may not be asked about at all */
    public function notReviewedYet(Order $order): array
    {
        if ($order->order_status !== 'delivered' || $order->details->contains(static fn (OrderDetail $line): bool => (int) $line->refund_request !== 0)) {
            return [];
        }
        $reviewed = Review::query()->withoutGlobalScopes()
            ->where('customer_id', $order->customer_id)
            ->whereNull('delivery_man_id')
            ->whereIn('product_id', $order->details->pluck('product_id'))
            ->pluck('product_id')
            ->all();

        return $order->details
            ->reject(static fn (OrderDetail $line): bool => in_array((int) $line->product_id, $reviewed, true))
            ->unique('product_id')
            ->map(static fn (OrderDetail $line): string => (string) (data_get(is_string($line->product_details) ? json_decode($line->product_details, true) : $line->product_details, 'name')))
            ->filter()
            ->values()
            ->all();
    }
}
