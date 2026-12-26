<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Admin\Order\OrderController as PanelOrders;
use App\Models\Order;
use App\Services\DeliveryManWalletService;
use App\Services\OrderStatusHistoryService;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Storefront\OrderMarketReading;
use Illuminate\Http\JsonResponse;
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
        private readonly OrderMarketReading $reading,
        private readonly PlatformMarkets $markets,
        private readonly PanelOrders $panel,
        private readonly DeliveryManWalletService $deliveryManWallet,
        private readonly OrderStatusHistoryService $history,
    ) {
    }

    /** @return array{id: int, market: string, status: string, next: list<string>} */
    public function read(PlatformAdminPrincipal $principal, int $orderId): array
    {
        return $this->described(order: $this->seenBy(principal: $principal, orderId: $orderId));
    }

    /**
     * @return array{id: int, market: string, status: string, next: list<string>, from: string}
     *
     * @throws PlatformAdminApiException when the order is no longer where the operator saw it, the step is not one of these, or the panel refuses it
     */
    public function move(Request $request, PlatformAdminPrincipal $principal, int $orderId, string $from, string $to): array
    {
        $order = $this->seenBy(principal: $principal, orderId: $orderId, forWriting: true);
        $now = $this->described(order: $order);

        if ($now['status'] !== $from) {
            throw PlatformAdminApiException::notPossible(reason: self::STATUS_CHANGED, extra: ['status' => $now['status']]);
        }

        if (!in_array($to, $now['next'], true)) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_A_STEP_FORWARD, extra: ['next' => $now['next']]);
        }

        $asked = new Request(['id' => $orderId, 'order_status' => $to]);
        $asked->setUserResolver($request->getUserResolver());
        $this->refuseWhatThePanelRefuses(answer: $this->panel->updateStatus($asked, $this->deliveryManWallet, $this->history));

        return $this->described(order: $order->refresh()) + ['from' => $from];
    }

    /** The market an order belongs to, for the caller that has to ask about the employee's role in it first. */
    public function marketOf(PlatformAdminPrincipal $principal, int $orderId): string
    {
        return $this->read(principal: $principal, orderId: $orderId)['market'];
    }

    private function refuseWhatThePanelRefuses(JsonResponse $answer): void
    {
        $said = $answer->getData(assoc: true);

        if (($said['status'] ?? 0) !== 1 || !$answer->isSuccessful()) {
            throw PlatformAdminApiException::notPossible(reason: (string) ($said['message'] ?? 'refused_by_the_panel'));
        }
    }

    private function seenBy(PlatformAdminPrincipal $principal, int $orderId, bool $forWriting = false): Order
    {
        $order = Order::query()->when($forWriting, static fn ($query) => $query->lockForUpdate())->find($orderId);

        if ($order === null || !$this->isSeenBy(principal: $principal, order: $order)) {
            throw PlatformAdminApiException::notFound(what: 'order');
        }

        return $order;
    }

    private function isSeenBy(PlatformAdminPrincipal $principal, Order $order): bool
    {
        $market = $this->reading->of(order: $order)[OrderMarketReading::MARKET];

        return in_array($market, $this->markets->codes(), true) && $principal->canSee(market: $market);
    }

    /** @return array{id: int, market: string, status: string, next: list<string>} */
    private function described(Order $order): array
    {
        $status = (string) $order->order_status;
        $at = array_search($status, self::STEPS, true);

        return [
            'id' => (int) $order->id,
            'market' => $this->reading->of(order: $order)[OrderMarketReading::MARKET],
            'status' => $status,
            'next' => $at === false ? [] : array_slice(self::STEPS, $at + 1),
        ];
    }
}
