<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Order;
use App\Services\Payments\WhoConfirmsAPayment;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use Illuminate\Http\Request;

/**
 * Ends an order from the phone: it reached its customer, or it is called off. The move is the panel's own, with its stock, its points, its courier and its messages.
 *
 * Two things are asked here before the panel is: an order that is not paid in cash is delivered only once the gateway or the administration confirmed its
 * money, whatever the panel lets an employee do; and an order whose money was received is not called off from here, because that decides a refund.
 */
final class PlatformOrderEnding
{
    public const DELIVERED = 'delivered';

    public const CANCELLED = 'canceled';

    public const IS_OVER = 'order_is_over';

    public const MONEY_NOT_CONFIRMED = 'money_is_not_confirmed';

    public const MONEY_WOULD_GO_BACK = 'money_would_go_back';

    private const PAID = 'paid';

    public function __construct(private readonly PlatformOrdersOfThePanel $orders)
    {
    }

    /** @return array{id: int, market: string, status: string, payment_method: string, is_paid: bool, total: string, is_possible: bool, why_not: ?string} */
    public function read(PlatformAdminPrincipal $principal, int $orderId, string $end): array
    {
        return $this->described(order: $this->orders->seenBy(principal: $principal, orderId: $orderId), end: $end);
    }

    /**
     * @return array{id: int, market: string, status: string, payment_method: string, is_paid: bool, total: string, is_possible: bool, why_not: ?string, from: string}
     *
     * @throws PlatformAdminApiException when the order is no longer where the operator saw it, or it cannot end this way
     */
    public function end(Request $request, PlatformAdminPrincipal $principal, int $orderId, string $from, string $end): array
    {
        $order = $this->orders->seenBy(principal: $principal, orderId: $orderId, forWriting: true);

        if ($order->order_status !== $from) {
            throw PlatformAdminApiException::notPossible(reason: PlatformOrderSteps::STATUS_CHANGED, extra: ['status' => $order->order_status]);
        }

        if (($whyNot = $this->whyNot(order: $order, end: $end)) !== null) {
            throw PlatformAdminApiException::notPossible(reason: $whyNot);
        }

        $this->orders->put(request: $request, orderId: $orderId, status: $end);

        return $this->described(order: $order->refresh(), end: $end) + ['from' => $from];
    }

    private function whyNot(Order $order, string $end): ?string
    {
        return match (true) {
            !in_array($order->order_status, PlatformOrderSteps::STEPS, true) => self::IS_OVER,
            $end === self::DELIVERED && WhoConfirmsAPayment::refusal(order: $order) !== null => self::MONEY_NOT_CONFIRMED,
            $end === self::CANCELLED && $order->payment_status === self::PAID => self::MONEY_WOULD_GO_BACK,
            default => null,
        };
    }

    /** @return array{id: int, market: string, status: string, payment_method: string, is_paid: bool, total: string, is_possible: bool, why_not: ?string} */
    private function described(Order $order, string $end): array
    {
        $whyNot = $this->whyNot(order: $order, end: $end);

        return [
            'id' => (int) $order->id,
            'market' => $this->orders->marketOf(order: $order),
            'status' => (string) $order->order_status,
            'payment_method' => (string) $order->payment_method,
            'is_paid' => $order->payment_status === self::PAID,
            'total' => orderMoney(order: $order, amount: $order->order_amount),
            'is_possible' => $whyNot === null,
            'why_not' => $whyNot,
        ];
    }
}
