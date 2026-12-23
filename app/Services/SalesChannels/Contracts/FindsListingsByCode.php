<?php

namespace App\Services\SalesChannels\Contracts;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Data\ListingLookup;

/**
 * A channel that answers about the item codes it is GIVEN and has no operation that lists an account's items.
 *
 * Kept apart from {@see ReadsListings}, which promises the whole list: after a complete list, a row that was not seen is flagged as gone from the
 * channel. An answer about some codes says nothing about the others, so nothing may be concluded about a listing nobody asked about.
 */
interface FindsListingsByCode
{
    /** @param list<string> $codes our own codes for the items, in the spelling the channel was given */
    public function findListings(SalesChannelAccount $account, array $codes): ListingLookup;
}
