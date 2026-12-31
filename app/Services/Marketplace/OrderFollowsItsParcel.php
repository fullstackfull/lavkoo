<?php

namespace App\Services\Marketplace;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Controllers\Admin\Order\OrderController as PanelOrders;
use App\Models\Order;
use App\Models\OrderFulfillment;
use App\Services\DeliveryManWalletService;
use App\Services\OrderStatusHistoryService;
use App\Services\Platform\Policy;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Http\Request;

/**
 * An order goes out with the last of its parcels, where the shop switched that on: the order learns the company and the number, and it is moved by the panel's own
 * action, so its guards, its stock rules and its notices are those of a move by hand.
 */
final class OrderFollowsItsParcel
{
    public const SWITCH = 'a_parcel_that_left_moves_its_order';

    private const BEFORE_IT_GOES_OUT = ['pending', 'confirmed', 'processing'];

    private const LONGEST_TRACKING = 191;

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly StaffModuleAccess $access,
        private readonly DeliveryManWalletService $deliveryManWallet,
        private readonly OrderStatusHistoryService $history,
    ) {
    }

    public static function isOn(): bool
    {
        return app(Policy::class)->get(self::SWITCH);
    }

    /** Called once the parcel is marked as gone. Answers why the order cannot go with it, or null when it did or has nothing to do. */
    public function goOutWith(OrderFulfillment $parcel): ?string
    {
        $order = Order::find($parcel->order_id);
        if ($order === null) {
            return translate('Order_not_found');
        }
        if (!$this->access->inCountry(admin: auth('admin')->user(), country: $order->storefront_country === null ? null : StorefrontCountry::of($order->storefront_country), permissions: ['orders'])) {
            return translate('your_role_does_not_move_orders');
        }

        $isBefore = in_array($order->order_status, self::BEFORE_IT_GOES_OUT, true);
        if (!$isBefore && $order->order_status !== 'out_for_delivery') {
            return translate('this_order_is_closed_and_nothing_goes_out_for_it');
        }

        $carriedBy = $order->only(['delivery_type', 'delivery_service_name', 'third_party_delivery_tracking_id', 'delivery_man_id', 'deliveryman_charge', 'expected_delivery_date']);
        $this->sayWhoCarriesIt(parcel: $parcel);
        if (!$isBefore || !PartsOfAnOrder::allLeft(orderId: $order->id)) {
            return null;
        }

        $asked = new Request(['id' => $order->id, 'order_status' => 'out_for_delivery']);
        $asked->setUserResolver(request()->getUserResolver());
        $answer = app(PanelOrders::class)->updateStatus($asked, $this->deliveryManWallet, $this->history);
        $said = $answer->getData(assoc: true);
        if ($answer->isSuccessful() && ($said['status'] ?? 0) === 1) {
            return null;
        }

        $this->orders->update(id: (string) $order->id, data: $carriedBy);

        return $said['message'] ?? translate('could_not_be_updated');
    }

    /** A parcel nobody named a company or a number for leaves the order with whoever carries it already. */
    private function sayWhoCarriesIt(OrderFulfillment $parcel): void
    {
        if (blank($parcel->carrier) && blank($parcel->tracking_number)) {
            return;
        }

        $numbers = OrderFulfillment::withoutGlobalScopes()->where(['order_id' => $parcel->order_id, 'status' => OrderFulfillment::STATUS_SHIPPED])
            ->whereNotNull('tracking_number')->orderBy('id')->pluck('tracking_number')->unique()->implode(', ');
        $this->orders->update(id: (string) $parcel->order_id, data: [
            'delivery_type' => 'third_party_delivery',
            'delivery_service_name' => $parcel->carrier,
            'third_party_delivery_tracking_id' => mb_strlen($numbers) > self::LONGEST_TRACKING ? $parcel->tracking_number : ($numbers ?: null),
            'delivery_man_id' => null,
            'deliveryman_charge' => 0,
            'expected_delivery_date' => null,
        ]);
    }
}
