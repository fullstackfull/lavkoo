<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Events\OrderChangedStatus;
use App\Models\Order;
use App\Models\PaymentAttempt;

/** Whoever cancels an order does not wait for a provider: its open payments are ended once the answer has gone out. */
final class HearsThatAnOrderWasCancelled
{
    public function __construct(private readonly EndsWhatACancelledOrderLeft $cancelled)
    {
    }

    public function orderChangedStatus(OrderChangedStatus $moved): void
    {
        $this->heard(orderId: $moved->orderId, status: $moved->status);
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('order_status')) {
            $this->heard(orderId: (int) $order->id, status: (string) $order->order_status);
        }
    }

    private function heard(int $orderId, string $status): void
    {
        $open = CollectedMoney::isCancelled(status: $status) ? $this->cancelled->openOf(orderId: $orderId) : [];
        if ($open !== []) {
            // Only the numbers travel: what waits for the answer to go out is written down, and a service is not.
            dispatch(static function () use ($open): void {
                $cancelled = app(EndsWhatACancelledOrderLeft::class);
                PaymentAttempt::query()->findMany($open)->each(static fn (PaymentAttempt $attempt): bool => $cancelled->end(attempt: $attempt));
            })->afterResponse();
        }
    }
}
