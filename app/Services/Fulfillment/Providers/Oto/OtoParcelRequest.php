<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\Order;

/** What a person, or the shop's own rule, wants to send: which units, from where, in what box. */
final readonly class OtoParcelRequest
{
    /** @param array<int, int> $units quantity by order line; empty for everything that is left */
    public function __construct(
        public Order $order,
        public int $accountId,
        public string $pickupCode,
        public array $units = [],
        public ?float $weightKg = null,
        public ?float $lengthCm = null,
        public ?float $widthCm = null,
        public ?float $heightCm = null,
        public int $boxes = 1,
        public ?string $placeIdentity = null,
        public ?int $optionId = null,
        public ?string $customsDescription = null,
        public ?float $customsValue = null,
        public ?string $customsCurrency = null,
        public ?int $replaces = null,
        public ?int $madeBy = null,
        /** What the person saw for the chosen offer. A dearer one is shown again and not taken. */
        public ?float $seenPrice = null,
    ) {
    }
}
