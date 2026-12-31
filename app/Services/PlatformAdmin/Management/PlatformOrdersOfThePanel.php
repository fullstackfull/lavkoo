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

/** An order as an operator of the phone sees it, and the panel's own actions on it: every guard of the panel holds, and what it refuses is refused with its sentence. */
final class PlatformOrdersOfThePanel
{
    public function __construct(
        private readonly OrderMarketReading $reading,
        private readonly PlatformMarkets $markets,
        private readonly PanelOrders $panel,
        private readonly DeliveryManWalletService $deliveryManWallet,
        private readonly OrderStatusHistoryService $history,
    ) {
    }

    /** @throws PlatformAdminApiException when there is no such order, or it is of a market this operator does not see: the two read the same */
    public function seenBy(PlatformAdminPrincipal $principal, int $orderId, bool $forWriting = false): Order
    {
        $order = Order::query()->when($forWriting, static fn ($query) => $query->lockForUpdate())->find($orderId);

        if ($order === null || !in_array($this->marketOf(order: $order), $this->markets->codes(), true) || !$principal->canSee(market: $this->marketOf(order: $order))) {
            throw PlatformAdminApiException::notFound(what: 'order');
        }

        return $order;
    }

    public function marketOf(Order $order): ?string
    {
        return $this->reading->of(order: $order)[OrderMarketReading::MARKET];
    }

    /** @throws PlatformAdminApiException when the panel refuses the status */
    public function put(Request $request, int $orderId, string $status): void
    {
        $asked = new Request(['id' => $orderId, 'order_status' => $status]);
        $asked->setUserResolver($request->getUserResolver());
        $this->refuseWhatThePanelRefuses(answer: $this->panel->updateStatus($asked, $this->deliveryManWallet, $this->history));
    }

    public function appoint(int $orderId, int $riderId): void
    {
        $this->panel->addDeliveryMan($orderId, $riderId);
    }

    private function refuseWhatThePanelRefuses(JsonResponse $answer): void
    {
        $said = $answer->getData(assoc: true);

        if (($said['status'] ?? 0) !== 1 || !$answer->isSuccessful()) {
            throw PlatformAdminApiException::notPossible(reason: (string) ($said['message'] ?? 'refused_by_the_panel'));
        }
    }
}
