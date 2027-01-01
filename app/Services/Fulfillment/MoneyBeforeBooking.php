<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\EventOutcome;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * The order may have been paid, part-paid, or had its cash-collection rules changed since the shipment was routed.
 * What is sent must be what is true now: a provider told to collect cash the customer has already paid collects it twice.
 */
class MoneyBeforeBooking
{
    public function __construct(private readonly FulfillmentMoney $money, private readonly ShipmentTracker $tracker)
    {
    }

    /** @return array{0:string,1:?string}|null [reason, detail] when the money can no longer be assigned safely */
    public function reassess(ProviderFulfillment $fulfillment, Order $order, ProviderIdentity $provider, ProviderConfig $account): ?array
    {
        $money = $this->money->ofShipment($order, $provider, $fulfillment, $account);
        if ($money->blockedReason !== null) {
            return [$money->blockedReason, null];
        }

        if ($money->differsFrom($fulfillment)) {
            $changes = $money->changesTo($fulfillment);
            $fulfillment->forceFill($money->columns())->save();
            $this->tracker->record($fulfillment->provider, 'system', 'money', $fulfillment->id, null, null, null, null, EventOutcome::APPLIED, 'money_reassessed_before_send', $changes);
        }

        return null;
    }
}
