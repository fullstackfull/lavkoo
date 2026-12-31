<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Order;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use Illuminate\Http\Request;

/**
 * Moves an order one step forward in its daily handling, from the phone (F-036).
 *
 * The steps are the ones that settle nothing: an order is confirmed, prepared and sent out. **Delivered, cancelled, returned and failed are not here**
 * -- each of them pays, gives back or takes stock and money with it -- and neither is a step backwards. The move itself is the panel's own action,
 * called as its bulk switch calls it, so every guard of the panel holds and there is no second list of them: what it refuses, this refuses with its
 * sentence.
 */
final class PlatformOrderSteps
{
    public const STEPS = ['pending', 'confirmed', 'processing', 'out_for_delivery'];

    public const STATUS_CHANGED = 'order_status_changed_meanwhile';

    public const NOT_A_STEP_FORWARD = 'not_a_step_forward';

    public function __construct(
        private readonly PlatformOrdersOfThePanel $orders,
    ) {
    }

    /** @return array{id: int, market: string, status: string, next: list<string>} */
    public function read(PlatformAdminPrincipal $principal, int $orderId): array
    {
        return $this->described(order: $this->orders->seenBy(principal: $principal, orderId: $orderId));
    }

    /**
     * @return array{id: int, market: string, status: string, next: list<string>, from: string}
     *
     * @throws PlatformAdminApiException when the order is no longer where the operator saw it, the step is not one of these, or the panel refuses it
     */
    public function move(Request $request, PlatformAdminPrincipal $principal, int $orderId, string $from, string $to): array
    {
        $order = $this->orders->seenBy(principal: $principal, orderId: $orderId, forWriting: true);
        $now = $this->described(order: $order);

        if ($now['status'] !== $from) {
            throw PlatformAdminApiException::notPossible(reason: self::STATUS_CHANGED, extra: ['status' => $now['status']]);
        }

        if (!in_array($to, $now['next'], true)) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_A_STEP_FORWARD, extra: ['next' => $now['next']]);
        }

        $this->orders->put(request: $request, orderId: $orderId, status: $to);

        return $this->described(order: $order->refresh()) + ['from' => $from];
    }

    /** @return array{id: int, market: string, status: string, next: list<string>} */
    private function described(Order $order): array
    {
        $status = (string) $order->order_status;
        $at = array_search($status, self::STEPS, true);

        return [
            'id' => (int) $order->id,
            'market' => $this->orders->marketOf(order: $order),
            'status' => $status,
            'next' => $at === false ? [] : array_slice(self::STEPS, $at + 1),
        ];
    }
}
