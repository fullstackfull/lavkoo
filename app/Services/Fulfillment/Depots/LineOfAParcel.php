<?php

namespace App\Services\Fulfillment\Depots;

/** How many units of one line of an order are in one parcel. */
final readonly class LineOfAParcel
{
    public function __construct(
        public int $parcelId,
        public int $orderId,
        public int $orderLineId,
        public ?int $productId,
        public string $variantKey,
        public int $units,
        public ?string $sku,
    ) {
    }
}
