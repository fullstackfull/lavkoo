<?php

namespace App\Services\SalesChannels\Contracts;

use App\Models\SalesChannelAccount;
use RuntimeException;

/**
 * A channel that says which product types it has: Trendyol's and noon's categories, Amazon's product types. A person chooses one of these instead of typing it.
 */
interface ListsProductTypes
{
    /**
     * Every type a product may be sent under on this account's marketplace, by the value a listing carries, with the channel's own name for it.
     *
     * A channel that could not be asked THROWS, so that "we do not know" is never read as "it has none".
     *
     * @return array<int|string, string>
     * @throws RuntimeException
     */
    public function productTypes(SalesChannelAccount $account): array;
}
