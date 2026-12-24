<?php

namespace App\Services\SalesChannels\Data;

/** What a channel answered about some item codes: three different answers, which are never added together. */
final readonly class ListingLookup
{
    /**
     * @param list<RemoteListing> $found the items the channel holds something about
     * @param list<string> $holdsNothing the codes it holds no price and no stock for, which is not the same as "not listed"
     * @param array<string, string> $notAnswered why, by code, for the codes it could not be asked about or did not answer
     */
    public function __construct(
        public array $found,
        public array $holdsNothing,
        public array $notAnswered,
    ) {
    }
}
