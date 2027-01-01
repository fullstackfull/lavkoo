<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedParcel;
use App\Services\Fulfillment\Support\ProviderConfig;

/** A company that answers the label itself and not an address of it. */
interface PrintsLabels
{
    /** The key of the reason why there is none for this parcel; null where it can be asked. */
    public function cannotPrint(EntrustedParcel $parcel): ?string;

    /** @return string|null the document, a PDF */
    public function label(EntrustedParcel $parcel, ProviderConfig $account): ?string;
}
