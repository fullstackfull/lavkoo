<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\Order;

/** What somebody of the shop asks to be put in one parcel, or to be fetched back out of one. */
final readonly class DirectParcelRequest
{
    /**
     * @param int $accountId the number of the account it goes on: a country names none
     * @param array<int, int> $units by order line; empty: everything that is free
     * @param int|null $returns the delivered parcel whose goods come back, for a return
     * @param float|null $customsValue what the goods are declared at, in the money of the order, where the parcel crosses a border
     * @param float|null $seenPrice the price the person looked at: a dearer one is not taken without them
     */
    public function __construct(
        public Order $order,
        public int $accountId,
        public string $placeCode,
        public array $units = [],
        public ?float $weightKg = null,
        public ?float $lengthCm = null,
        public ?float $widthCm = null,
        public ?float $heightCm = null,
        public int $boxes = 1,
        public ?int $returns = null,
        public ?float $customsValue = null,
        public ?float $seenPrice = null,
        public ?int $madeBy = null,
    ) {
    }
}
