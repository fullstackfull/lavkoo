<?php

namespace App\Services\Fulfillment\Contracts;

use App\Services\Fulfillment\Support\ProviderConfig;

/** A supplier whose goods do not all travel by one service. Goods of two services never lie in one parcel, and a road or its cash may be open for one alone. */
interface NamesTheServiceOfItsGoods
{
    /**
     * @param list<string> $externalIds items of the supplier's own list
     * @return array<string, string|null> the service by the item, null where it is not known; every item that was asked about is in it
     */
    public function servicesOf(array $externalIds, ProviderConfig $account): array;

    /** Whether goods of this service may be paid for at the door at all, whatever its road allows. */
    public function mayBePaidAtTheDoor(?string $service): bool;
}
