<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Models\DirectParcel;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Goods that come back from the customer. The contract has no operation for it: it is a shipment from the customer to the shop, under the type of service
 * the agreement names for it (`return_product_type`). It is planned like a parcel, booked like one and looked for like one, and it says nothing of money.
 */
class AramexReturns
{
    public function __construct(private readonly AramexBooking $booking, private readonly AramexTracking $tracking, private readonly ProviderConnectionManager $connections)
    {
    }

    public function book(DirectParcel $return): SubmissionResult
    {
        return $this->booking->send($return, $this->accountOf($return, AramexSwitch::Returning));
    }

    public function lookForIt(DirectParcel $return): SubmissionResult
    {
        return $this->booking->lookForIt($return, $this->accountOf($return, AramexSwitch::Returning));
    }

    /** Keeps the newest word of Aramex beside the return. Goods are in the shop again when somebody there counted them, not when a word says so. */
    public function refresh(DirectParcel $return): void
    {
        $this->tracking->read($return, $this->accountOf($return, AramexSwitch::Tracking));
    }

    private function accountOf(DirectParcel $return, AramexSwitch $switch): AramexAccount
    {
        $country = collect($this->connections->accounts(AramexAccount::identity()))
            ->first(static fn (ProviderConfig $config): bool => $config->accountId === $return->account_id)?->country;
        $account = $country === null ? null : AramexAccount::ofCountry($country);

        return $return->isReturn() && $account?->isOpen($switch) === true ? $account : throw DirectRefusal::because('direct_this_ability_is_closed');
    }
}
