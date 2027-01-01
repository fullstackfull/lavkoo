<?php

namespace App\Services\Fulfillment\OwnGoods;

/** What somebody measured of a parcel, and what its goods are declared at where it crosses a border. What nobody said is not filled in. */
final readonly class BoxOfAParcel
{
    /**
     * @param float|null $customsValue in the money of the order
     * @param float|null $seenPrice the price the person looked at: a dearer one is not taken without them
     */
    public function __construct(
        public ?float $weightKg = null,
        public ?float $lengthCm = null,
        public ?float $widthCm = null,
        public ?float $heightCm = null,
        public int $boxes = 1,
        public ?float $customsValue = null,
        public ?float $seenPrice = null,
    ) {
    }
}
