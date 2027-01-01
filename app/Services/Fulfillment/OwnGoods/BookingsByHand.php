<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\MoneyBeforeBooking;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\ReconciliationService;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\ShipmentTracker;
use Illuminate\Support\Facades\DB;

/**
 * A parcel a person books at the company, outside of the one dispatcher: asked for by the same questions and claimed the same way. From the moment it is given to
 * that person it may be there, so it waits for its number and is given to nobody else, until the number comes or a person says that it was not booked.
 */
class BookingsByHand
{
    public function __construct(
        private readonly ShipmentAccounts $accounts,
        private readonly OrderEligibility $eligibility,
        private readonly WhoShipsAnOrder $whoShips,
        private readonly WhatHoldsAParcel $ownGoods,
        private readonly MoneyBeforeBooking $money,
        private readonly ShipmentTracker $tracker,
    ) {
    }

    /** @return ProviderFulfillment|null the parcel with its money of now, or null where it waits; why is written with it */
    public function give(int $shipmentId): ?ProviderFulfillment
    {
        return DB::transaction(function () use ($shipmentId): ?ProviderFulfillment {
            $shipment = ProviderFulfillment::whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            $provider = $shipment->providerIdentity();
            if ($provider === null || !$shipment->status->isCancellableLocally() || $shipment->provider_reference !== null) {
                return null;
            }
            $order = Order::find($shipment->order_id);
            if ($this->eligibility->isClosed($order)) {
                $this->tracker->cancelLocally($shipment->id, 'parent_order_closed');

                return null;
            }
            try {
                $account = $this->accounts->toSend(shipment: $shipment, provider: $provider);
            } catch (ProviderUnavailableException $refusal) {
                $this->tracker->hold($shipment->id, HoldReason::PROVIDER_NOT_READY, $refusal->getMessage());

                return null;
            }
            if (!$this->eligibility->isEligible($order, $account)) {
                return null;
            }

            $leave = $this->whoShips->beforeBooking(shipment: $shipment, order: $order, provider: $provider, config: $account, isByAPerson: true);
            $hold = $this->ownGoods->before($shipment, $order, $account) ?? $this->money->reassess($shipment, $order, $provider, $account) ?? $leave?->hold;
            if ($hold !== null) {
                $this->tracker->hold($shipment->id, $hold[0], $hold[1]);

                return null;
            }
            $shipment->forceFill(ShipmentAccounts::stamp($account) + ['hold_reason' => null])->save();
            $this->tracker->awaitReconciliation($shipment->id, ReconciliationService::NEEDS_A_PERSON, translate('a_person_books_this_parcel_and_brings_its_number'), null);
            $leave === null || $this->whoShips->noteBooked($leave);

            return $shipment->refresh();
        });
    }

    /** A number came for a parcel nobody was given here. It is booked there all the same, so the rules keep what stands and choose nobody else. */
    public function noteTheNumberOf(ProviderFulfillment $shipment): void
    {
        $order = Order::find($shipment->order_id);
        $provider = $shipment->providerIdentity();
        if ($order === null || $provider === null || $shipment->status === FulfillmentStatus::ReconcilePending) {
            return;
        }
        $leave = $this->whoShips->beforeBooking(shipment: $shipment, order: $order, provider: $provider, config: $this->accounts->toSend(shipment: $shipment, provider: $provider), isByAPerson: true);
        $leave === null || $this->whoShips->noteBooked($leave);
    }
}
