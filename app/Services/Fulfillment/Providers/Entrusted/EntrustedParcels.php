<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\BookingsByHand;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\Providers\Flextock\FlextockWarehouse;
use App\Services\Fulfillment\ShipmentTracker;

/** What a person brings here from the company's own panel: a parcel booked there, which is followed and never booked, and the code of an order that no answer names. */
class EntrustedParcels
{
    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly ParcelsOfOwnGoods $parcels,
        private readonly BookingsByHand $byHand,
        private readonly ShipmentTracker $tracker,
    ) {
    }

    /**
     * A parcel somebody booked in the company's own panel. Its number is asked for there first, and a number the company does not know makes nothing here.
     *
     * @param array<int, int> $units
     * @throws NotDone
     */
    public function follow(Order $order, int $accountId, EntrustedService $service, string $number, array $units = [], ?int $madeBy = null): ProviderFulfillment
    {
        $account = $this->companies->opened($accountId, $service, CarrierOperation::Track);
        $number = trim($number);
        $desk = $this->companies->desk($account);
        $isOurs = $desk->knowsOurNumber();
        if ($number === '' || EntrustedParcel::where('carrier_account_id', $accountId)->where($isOurs ? 'our_number' : 'remote_id', $number)->exists()) {
            throw EntrustedRefusal::because('entrusted_number_is_followed_already', $number);
        }
        $plan = new ParcelPlan(
            order: $order, account: $this->companies->whole($accountId), units: $units, madeBy: $madeBy, box: new BoxOfAParcel(wishes: [EntrustedPlanner::FOLLOWED => $number]),
            decision: new FrozenDecision(role: ($service === EntrustedService::Shipping ? CarrierRole::DeliveryInside : CarrierRole::Packing)->value, service: $service->value, ruleReference: 'by_hand'),
        );
        $planned = $this->parcels->look($plan);
        $seen = $desk->look(new EntrustedParcel(['our_number' => $isOurs ? $number : '', 'remote_id' => $isOurs ? null : $number]), $account);
        if (!$seen->isFound()) {
            throw EntrustedRefusal::because('entrusted_company_does_not_know_the_number', $seen->message ?? $number);
        }

        $shipment = $this->parcels->make($plan, $planned);
        $this->byHand->noteTheNumberOf($shipment);
        $this->tracker->recordAcceptance($shipment->id, SubmissionResult::accepted(
            providerReference: EntrustedParcel::ofShipment($shipment->id)->our_number,
            providerInternalId: $seen->facts->remoteId,
            trackingNumber: $seen->facts->trackingNumber,
        ));

        return $shipment->refresh();
    }

    /** The code Flextock gave an order, which its answer does not tell. It is asked for there before it is believed. @throws EntrustedRefusal */
    public function learnCode(int $fulfillmentId, string $code): void
    {
        $parcel = EntrustedParcel::ofShipment($fulfillmentId) ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
        $account = $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
        $desk = $this->companies->desk($account);
        $code = trim($code);
        if (!$desk instanceof FlextockWarehouse || $parcel->state !== EntrustedParcel::MADE) {
            throw EntrustedRefusal::because('entrusted_waits_for_the_company');
        }
        if (EntrustedParcel::where('carrier_account_id', $account->accountId)->where('remote_code', $code)->whereKeyNot($parcel->id)->exists() || !$desk->isTheCodeOf($code, $parcel, $account)) {
            throw EntrustedRefusal::because('entrusted_company_does_not_know_the_number', $code);
        }
        $parcel->update(['remote_code' => $code]);
    }
}
