<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\Order;
use App\Services\Fulfillment\Support\ProviderConfig;

/** One parcel somebody wants to make of an order: under which account, by which decision, with which units. */
final readonly class ParcelPlan
{
    /**
     * @param array<int, int> $units by order line; none named is everything that is left
     * @param int|null $replaces the parcel whose goods go out again; the customer is asked for no money a second time
     */
    public function __construct(
        public Order $order,
        public ProviderConfig $account,
        public FrozenDecision $decision,
        public array $units = [],
        public string $leavesFrom = '',
        public ?int $replaces = null,
        public ?int $madeBy = null,
        public BoxOfAParcel $box = new BoxOfAParcel(),
    ) {
    }

    public function with(FrozenDecision $decision): self
    {
        return new self(...['decision' => $decision] + get_object_vars($this));
    }
}
