<?php

namespace App\Services\Fulfillment\Decision\Data;

/**
 * One line of a parcel. `null` is always "not known", and an empty list is "known, and there is none": a ban holds what is not known, and a rule that gives
 * a parcel to a company needs to be sure.
 */
final readonly class LineAsked
{
    /**
     * @param list<int>|null $categoryIds every level
     * @param list<string>|null $goodsKinds liquid, perfume, spray and the like
     * @param string|null $suppliedFrom the country a supplier sends this item in from, which is not where it was made
     * @param string|null $value of the whole line, in the currency of the parcel
     * @param list<int>|null $sizeMillimetres length, width and height of one piece
     */
    public function __construct(
        public int $productId,
        public int $quantity,
        public ?string $sku = null,
        public ?int $brandId = null,
        public ?array $categoryIds = null,
        public ?int $weightGrams = null,
        public ?array $sizeMillimetres = null,
        public ?string $value = null,
        public ?string $stockKind = null,
        public ?array $goodsKinds = null,
        public ?string $suppliedFrom = null,
        public ?int $orderLineId = null,
    ) {
    }
}
