<?php

namespace App\Services\Wholesale;

/** The one rule that gave a unit its price, and what everybody else pays for it. The amounts are as prices are stored. */
final readonly class PriceOfAGroup
{
    /** A price of its own for one unit. */
    public const FIXED = 'price';

    /** A price of its own from so many units on. */
    public const BY_QUANTITY = 'quantity';

    /** The general percentage of the group. */
    public const PERCENT = 'percent';

    public function __construct(
        public int $groupId,
        public string $groupName,
        public string $rule,
        public ?int $priceId,
        public int $fromQuantity,
        public ?float $percent,
        public float $listPrice,
        public float $publicPrice,
        public float $price,
        public bool $takesCoupons = false,
    ) {
    }

    /** What comes off the price of one unit. */
    public function discount(): float
    {
        return $this->listPrice - $this->price;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed>|null $kept */
    public static function readBack(?array $kept): ?self
    {
        return $kept === null ? null : new self(
            groupId: (int) $kept['groupId'],
            groupName: (string) $kept['groupName'],
            rule: (string) $kept['rule'],
            priceId: $kept['priceId'] === null ? null : (int) $kept['priceId'],
            fromQuantity: (int) $kept['fromQuantity'],
            percent: $kept['percent'] === null ? null : (float) $kept['percent'],
            listPrice: (float) $kept['listPrice'],
            publicPrice: (float) $kept['publicPrice'],
            price: (float) $kept['price'],
            takesCoupons: (bool) $kept['takesCoupons'],
        );
    }
}
