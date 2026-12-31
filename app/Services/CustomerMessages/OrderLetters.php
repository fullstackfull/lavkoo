<?php

namespace App\Services\CustomerMessages;

use App\Events\OrderChangedStatus;
use App\Events\RefundEvent;
use App\Models\Order;

/** Puts down the letter an order deserves when it moves, whoever moved it and through whichever door. */
final class OrderLetters
{
    public function __construct(private readonly MessageOutbox $outbox)
    {
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('order_status')) {
            $this->orderStandsIn(orderId: (int) $order->id, status: (string) $order->order_status);
        }
    }

    public function orderChangedStatus(OrderChangedStatus $event): void
    {
        $this->orderStandsIn(orderId: $event->orderId, status: $event->status);
    }

    public function refundMoved(RefundEvent $event): void
    {
        if ($event->status === 'refunded') {
            $this->put(kind: MessageKind::OrderRefunded, orderId: (int) data_get($event->order, 'id'), about: 'refund:' . data_get($event->refund, 'id'), subjectId: (int) data_get($event->refund, 'id'));
        }
    }

    private function orderStandsIn(int $orderId, string $status): void
    {
        $kind = MessageKind::ofTheOrderIn(status: $status);
        if ($kind !== null) {
            $this->put(kind: $kind, orderId: $orderId, about: "order:{$orderId}");
        }
    }

    private function put(MessageKind $kind, int $orderId, string $about, ?int $subjectId = null): void
    {
        if (!$this->outbox->takes(kind: $kind)) {
            return;
        }
        $order = Order::query()->withoutGlobalScopes()->find($orderId);
        if ($order === null || $order->order_type === Order::COUNTER_SALE) {
            return;
        }

        $this->outbox->put(
            kind: $kind,
            about: $about,
            customerId: $order->is_guest ? null : (int) $order->customer_id,
            email: $order->is_guest ? MessageRecipient::addressOnTheOrder(order: $order) : null,
            market: MarketOfTheMessage::ofOrder(orderId: $orderId),
            orderId: $orderId,
            subjectId: $subjectId,
        );
    }
}
