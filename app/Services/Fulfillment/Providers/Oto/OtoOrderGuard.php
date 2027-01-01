<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedUnits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One sender for each unit: an order that somebody else brings to the customer is not sent through OTO. */
class OtoOrderGuard
{
    /** @return string|null the key of the reason, null where OTO may take it */
    public function refusal(Order $order): ?string
    {
        return match (true) {
            $order->order_type === 'POS' => 'oto_refuses_a_sale_at_the_till',
            in_array($order->order_status, OrderEligibility::FINISHED_STATUSES, true) => 'oto_refuses_a_finished_order',
            $this->cameFromASalesChannel($order) => 'oto_refuses_an_order_of_a_sales_channel',
            $this->isWithTheCourierOfSyria($order) => 'oto_refuses_an_order_another_courier_holds',
            $this->isWithAnotherConnector($order) => 'oto_refuses_an_order_another_courier_holds',
            !empty($order->delivery_man_id), !empty($order->third_party_delivery_tracking_id) => 'oto_refuses_an_order_another_courier_holds',
            default => null,
        };
    }

    /** A parcel of this order, not cancelled, lies with a company the shop speaks to directly. */
    protected function isWithAnotherConnector(Order $order): bool
    {
        return EntrustedCompanies::wereEverOpened() && EntrustedSchema::ready() && app(EntrustedUnits::class)->inParcels((int) $order->id)->isNotEmpty();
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
