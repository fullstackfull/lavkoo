<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;

/**
 * Goods that come back from the customer. The contract has no operation for it: it is a shipment from the customer to the shop, under the type of service
 * the agreement names for it (`return_product_type`). It is planned like a parcel, booked like one and looked for like one, and it says nothing of money.
 */
class AramexReturns
{
    public function __construct(private readonly AramexBooking $booking, private readonly AramexTracking $tracking)
    {
    }

    /** @param bool $isApproved a person said yes to this very return @throws DirectRefusal */
    public function book(DirectParcel $return, bool $isApproved = false): SubmissionResult
    {
        $account = $this->accountOf($return);
        $account->mustLet(CarrierOperation::BookReturn, $isApproved);
        $account->mustBeInRole(CarrierRole::Returning);
        $account->mustTakeBookings();

        return $this->booking->send($return, $account);
    }

    /** It makes nothing, so it goes on where new returns are closed, as long as steps may be read. */
    public function lookForIt(DirectParcel $return): SubmissionResult
    {
        return $this->booking->lookForIt($return, $this->accountOf($return));
    }

    /** Keeps the newest word of Aramex beside the return. Goods are in the shop again when somebody there counted them, not when a word says so. */
    public function refresh(DirectParcel $return): void
    {
        $this->tracking->read($return, $this->accountOf($return));
    }

    private function accountOf(DirectParcel $return): AramexAccount
    {
        return $return->isReturn() ? AramexAccount::numbered($return->account_id) : throw DirectRefusal::because('direct_this_ability_is_closed');
    }
}
