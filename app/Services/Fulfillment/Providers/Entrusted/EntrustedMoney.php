<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedErrand;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\CashInSeveralParcels;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\Support\ProviderConfig;

/** What the order owes is divided among its parcels by the one rule there is for goods of the shop's own, counted over the parcels of these companies. */
class EntrustedMoney extends MoneyOfOwnGoods
{
    public function __construct(private readonly EntrustedUnits $ownUnits, CashInSeveralParcels $several)
    {
        parent::__construct($ownUnits, $several);
    }

    /** An exchange is an errand here and never a parcel of its own. */
    protected function isSentAgain(ProviderFulfillment $shipment): bool
    {
        return false;
    }

    /** What the customer owes and no parcel or errand was told to collect. */
    public function notAskedForYet(Order $order, ProviderConfig $account): float
    {
        $lines = $this->ownUnits->linesOf($order);
        $left = $this->ofPlan($order, $lines, $lines->pluck('left', 'id')->all(), $account);
        $asked = (float) EntrustedErrand::where('order_id', $order->id)->where('kind', EntrustedErrand::COLLECT_CASH)->where('state', '!=', EntrustedErrand::REFUSED)->sum('cash');

        return max(0.0, round($left->codAmount - $asked, $left->decimals));
    }
}
