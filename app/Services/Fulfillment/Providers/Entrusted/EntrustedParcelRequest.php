<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\Order;

/** What somebody of the shop wants to send, before it is known whether it can be. */
final readonly class EntrustedParcelRequest
{
    /** @param array<int, int> $units by order line; empty for all that is still to be sent */
    public function __construct(
        public Order $order,
        public int $accountId,
        public EntrustedService $service,
        public array $units = [],
        /** The company's own number of the place the courier comes to. Not used where the goods stand with the company. */
        public ?string $leavesFrom = null,
        public ?string $placeIdentity = null,
        public ?string $sizeWord = null,
        public ?float $weightKg = null,
        public ?float $lengthCm = null,
        public ?float $widthCm = null,
        public ?float $heightCm = null,
        public ?bool $mayBeOpened = null,
        public ?string $note = null,
        /** Only where the contract says that the shop sends its own courier for goods that stand with the company. */
        public ?string $ownCourierCode = null,
        public ?string $ownWaybill = null,
        public ?int $madeBy = null,
    ) {
    }
}
