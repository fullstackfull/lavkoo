<?php

namespace App\Services\Geography\Contracts;

/**
 * Whoever keeps a place number says so here, tagged `geography.uses`: saved addresses, orders, links of a carrier. The directory asks before a place is merged,
 * moved or put away, shows what hangs on it, and changes none of it.
 */
interface TellsWhereAPlaceIsUsed
{
    /** One word for what uses it, a key for `translate()`. */
    public function what(): string;

    /**
     * @param list<int> $placeIds
     * @return array<int, int> place number => how many; those that are not used may be left out
     */
    public function count(array $placeIds): array;
}
