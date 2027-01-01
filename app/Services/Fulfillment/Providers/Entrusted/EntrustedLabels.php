<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\EntrustedParcel;

/** The label of a parcel that is booked. However often it is printed, it is the label of that one booking; none is kept here, since it names the receiver. */
class EntrustedLabels
{
    public function __construct(private readonly EntrustedCompanies $companies)
    {
    }

    /** @return string a PDF @throws EntrustedRefusal */
    public function of(int $fulfillmentId): string
    {
        $parcel = EntrustedParcel::ofShipment($fulfillmentId) ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
        $account = $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
        $desk = $this->companies->desk($account);
        if (!$desk instanceof PrintsLabels) {
            throw EntrustedRefusal::because('entrusted_company_prints_it_itself');
        }
        $refusal = $parcel->state === EntrustedParcel::MADE ? $desk->cannotPrint($parcel) : 'entrusted_waits_for_the_company';
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
        $this->companies->mustBeOpen($account, CarrierOperation::ReadLabel);
        $document = $desk->label($parcel, $account) ?? throw EntrustedRefusal::because('entrusted_company_gave_no_label');
        $parcel->update(['label_read_at' => now()]);

        return $document;
    }
}
