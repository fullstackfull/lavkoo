<?php

namespace App\Contracts\Repositories;

use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Models\WholesalePrice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the shop reads of its wholesale prices while it sells. The panel's own lists are narrowed to the countries of the employee, and these are not. */
interface WholesaleRepositoryInterface
{
    /** The group a customer buys in, or null: it is off, or they are in none. */
    public function groupOf(int $customerId): ?WholesaleGroup;

    public function memberOf(int $customerId): ?WholesaleMember;

    /**
     * @param list<int> $productIds
     * @return Collection<int, WholesalePrice>
     */
    public function pricesOf(int $groupId, array $productIds): Collection;

    /**
     * What was sold to each group between two days, in the money each order was sold in. An order that was cancelled, failed or came back whole is no sale.
     *
     * @param list<string>|null $countries null for every country
     */
    public function sold(string $from, string $until, ?array $countries, ?int $sellerId = null): Builder;
}
