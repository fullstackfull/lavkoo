<?php

namespace App\Services\Fulfillment\OwnGoods;

/** What somebody measured of a parcel, and what its goods are declared at where it crosses a border. What nobody said is not filled in. */
final readonly class BoxOfAParcel
{
    /**
     * @param float|null $customsValue in the money of the order
     * @param float|null $seenPrice the price the person looked at: a dearer one is not taken without them
     * @param array<string, mixed> $wishes what only the company of the account asks of a parcel, by the names its planner gives
     */
    public function __construct(
        public ?float $weightKg = null,
        public ?float $lengthCm = null,
        public ?float $widthCm = null,
        public ?float $heightCm = null,
        public int $boxes = 1,
        public ?float $customsValue = null,
        public ?float $seenPrice = null,
        public array $wishes = [],
    ) {
    }

    /** @param array<string, mixed> $wishes in place of what was wished under the same names */
    public function wishing(array $wishes): self
    {
        return new self(...['wishes' => $wishes + $this->wishes] + get_object_vars($this));
    }
}
