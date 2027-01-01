<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\Order;
use App\Services\Fulfillment\OwnGoods\WhoHoldsAnOrder;

/** One sender for each unit: an order that somebody else brings to the customer is not sent through OTO. */
class OtoOrderGuard
{
    public function __construct(private readonly WhoHoldsAnOrder $holders)
    {
    }

    /** @return string|null the key of the reason, null where OTO may take it */
    public function refusal(Order $order): ?string
    {
        return match ($this->holders->insteadOfTheShop($order)) {
            WhoHoldsAnOrder::THE_TILL => 'oto_refuses_a_sale_at_the_till',
            WhoHoldsAnOrder::NOBODY_ANY_MORE => 'oto_refuses_a_finished_order',
            WhoHoldsAnOrder::A_SALES_CHANNEL => 'oto_refuses_an_order_of_a_sales_channel',
            WhoHoldsAnOrder::ANOTHER_COURIER => 'oto_refuses_an_order_another_courier_holds',
            default => null,
        };
    }
}
