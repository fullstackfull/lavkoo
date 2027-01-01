<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\DirectParcel;

/** The label of a parcel that is booked. However often it is printed, it is the label of that one booking; none is kept here, since it names the receiver. */
class DirectLabels
{
    public function __construct(private readonly DirectCompanies $companies)
    {
    }

    /** @return string a PDF @throws DirectRefusal */
    public function of(int $fulfillmentId): string
    {
        $parcel = DirectParcel::ofShipment($fulfillmentId) ?? throw DirectRefusal::because('direct_parcel_was_not_planned');
        $account = $this->companies->opened($parcel->direct_account_id, DirectSwitch::Printing);
        $desk = $this->companies->desk($account);
        if (!$desk instanceof PrintsLabels) {
            throw DirectRefusal::because('direct_company_prints_it_itself');
        }
        $refusal = $parcel->state === DirectParcel::MADE ? $desk->cannotPrint($parcel) : 'direct_waits_for_the_company';
        if ($refusal !== null) {
            throw DirectRefusal::because($refusal);
        }
        $document = $desk->label($parcel, $account) ?? throw DirectRefusal::because('direct_company_gave_no_label');
        $parcel->update(['label_read_at' => now()]);

        return $document;
    }
}
