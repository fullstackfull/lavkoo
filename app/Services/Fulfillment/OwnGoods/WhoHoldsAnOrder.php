<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\Fulfillment\OrderEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One sender for each unit: what somebody else brings to the customer is given to no shipping company beside them. */
class WhoHoldsAnOrder
{
    public const THE_TILL = 'a_sale_at_the_till';

    public const NOBODY_ANY_MORE = 'a_finished_order';

    public const A_SALES_CHANNEL = 'an_order_of_a_sales_channel';

    public const ANOTHER_COURIER = 'an_order_another_courier_holds';

    /** @return string|null why the shop may not send this order itself, null where it may */
    public function insteadOfTheShop(Order $order): ?string
    {
        return match (true) {
            $order->order_type === 'POS' => self::THE_TILL,
            in_array($order->order_status, OrderEligibility::FINISHED_STATUSES, true) => self::NOBODY_ANY_MORE,
            $this->cameFromASalesChannel($order) => self::A_SALES_CHANNEL,
            $this->isWithTheCourierOfSyria($order) => self::ANOTHER_COURIER,
            !empty($order->delivery_man_id), !empty($order->third_party_delivery_tracking_id) => self::ANOTHER_COURIER,
            default => null,
        };
    }

    private function cameFromASalesChannel(Order $order): bool
    {
        return Schema::hasTable('external_order_mappings') && DB::table('external_order_mappings')->where('order_id', $order->id)->exists();
    }

    private function isWithTheCourierOfSyria(Order $order): bool
    {
        return Schema::hasTable('delivery_syria_parcels')
            && DeliverySyriaParcel::where('order_id', $order->id)->get()->contains(static fn (DeliverySyriaParcel $parcel): bool => $parcel->isWithTheCourier()
                || in_array($parcel->getAttribute('dispatch_state'), [DeliverySyriaParcel::QUEUED, DeliverySyriaParcel::SENDING, DeliverySyriaParcel::SENT], true));
    }
}
