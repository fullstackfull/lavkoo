<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedParcel;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/** A company that tells the state of many parcels in one answer, and limits how often it is asked. */
interface ReadsManyAtOnce
{
    public function mostAtOnce(): int;

    /** @param Collection<int, EntrustedParcel> $parcels @return array<int, ParcelFacts> by shipment; one it did not name is left out */
    public function lookAtMany(Collection $parcels, ProviderConfig $account): array;
}
