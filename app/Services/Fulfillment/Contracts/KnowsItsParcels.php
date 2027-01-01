<?php

namespace App\Services\Fulfillment\Contracts;

use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\LineOfAParcel;

/**
 * A carrier that keeps the record of its parcels itself ({@see CarriesOwnGoods}): which units are in each, which place it leaves from, and by which other
 * names the carrier speaks of it.
 */
interface KnowsItsParcels
{
    /** @return list<LineOfAParcel> */
    public function linesOf(ProviderFulfillment $parcel): array;

    /** The code of the place this parcel was planned to leave from. */
    public function leavesFrom(ProviderFulfillment $parcel): ?string;

    /**
     * The places the carrier named for this account.
     *
     * @return array<string, string> names by code
     */
    public function placesOf(string $accountKey): array;

    /**
     * The parcels these names were given to on their way back.
     *
     * @param list<string> $names
     * @return list<int>
     */
    public function parcelsComingBackAs(string $accountKey, array $names): array;
}
