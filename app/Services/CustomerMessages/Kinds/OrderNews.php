<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Mail\OrderNewsMail;
use App\Models\CustomerMessage;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\CustomerMessages\MessageDraft;
use App\Services\CustomerMessages\MessageKind;
use App\Services\CustomerMessages\WritesAMessage;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\Mail;

/** The short letters about an order: it is on its way, it has arrived, it was cancelled, the money was given back. */
final class OrderNews implements WritesAMessage
{
    public function __construct(
        private readonly StorefrontCurrency $currency,
        private readonly CustomerFulfillmentPresenter $shipments,
    ) {
    }

    public function draft(CustomerMessage $message): ?MessageDraft
    {
        $order = Order::query()->find($message->order_id);
        if ($order === null || !$this->isStillSo(message: $message, order: $order)) {
            return null;
        }

        return new MessageDraft(
            title: self::titleOf(kind: $message->kind),
            text: self::textOf(
                kind: $message->kind,
                order: (string) $order->id,
                amount: $message->kind === MessageKind::OrderRefunded ? $this->givenBack(message: $message, order: $order) : '',
            ),
            link: (string) $this->page(message: $message),
            words: ['order.id' => (string) $order->id],
            letter: [
                'kind' => $message->kind,
                'order' => (string) $order->id,
                'courier' => $order->delivery_type === 'third_party_delivery' ? (string) $order->delivery_service_name : '',
                'parcels' => $this->parcelsOf(order: $order),
            ],
        );
    }

    public static function titleOf(MessageKind $kind): string
    {
        return match ($kind) {
            MessageKind::OrderShipped => translate('your_order_is_on_its_way_to_you'),
            MessageKind::OrderDelivered => translate('your_order_has_arrived'),
            MessageKind::OrderCancelled => translate('your_order_was_cancelled'),
            default => translate('your_money_was_given_back'),
        };
    }

    public static function textOf(MessageKind $kind, string $order, string $amount): string
    {
        return strtr(match ($kind) {
            MessageKind::OrderShipped => translate('order_:order_has_left_us_you_can_follow_it_at_any_time'),
            MessageKind::OrderDelivered => translate('order_:order_was_handed_over_we_hope_you_enjoy_it'),
            MessageKind::OrderCancelled => translate('order_:order_will_not_be_sent_if_you_did_not_expect_this_write_to_us'),
            default => translate('for_order_:order_we_gave_back_:amount'),
        }, [':order' => $order, ':amount' => $amount]);
    }

    /** The order of an account opens in it; a guest follows theirs with its number and their phone. */
    public function page(CustomerMessage $message): ?string
    {
        return $message->customer_id ? route('account-order-details', ['id' => $message->order_id]) : route('track-order.index');
    }

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void
    {
        Mail::to($email)->send(new OrderNewsMail(draft: $draft));
    }

    /** An order that moved on in the meantime is told about by the letter of where it is now. */
    private function isStillSo(CustomerMessage $message, Order $order): bool
    {
        return match ($message->kind) {
            MessageKind::OrderShipped => $order->order_status === 'out_for_delivery',
            MessageKind::OrderDelivered => $order->order_status === 'delivered',
            MessageKind::OrderCancelled => $order->order_status === 'canceled',
            default => $this->refundOf(message: $message)?->status === 'refunded',
        };
    }

    /** @return list<array{number: string, link: string|null}> the parcels that can be asked for, by the number of whoever carries them */
    private function parcelsOf(Order $order): array
    {
        $typed = trim((string) $order->third_party_delivery_tracking_id);
        $parcels = $typed === '' ? [] : [['number' => $typed, 'link' => null]];
        foreach ($this->shipments->forOrder(orderId: (int) $order->id)['shipments'] ?? [] as $shipment) {
            if ($shipment['tracking_number'] && $shipment['tracking_number'] !== $typed) {
                $parcels[] = ['number' => (string) $shipment['tracking_number'], 'link' => $shipment['tracking_url'] ?: null];
            }
        }

        return $parcels;
    }

    private function givenBack(CustomerMessage $message, Order $order): string
    {
        return (string) $this->currency->withinOrderCurrency(
            order: $order,
            callback: fn (): string => webCurrencyConverter(amount: (float) $this->refundOf(message: $message)?->amount),
        );
    }

    private function refundOf(CustomerMessage $message): ?RefundRequest
    {
        return RefundRequest::query()->find($message->subject_id);
    }
}
