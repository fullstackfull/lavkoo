<?php

namespace App\Services\Payments\Settlements\Data;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Settlements\Enums\Origin;
use Carbon\CarbonInterface;

/**
 * A payment the engine has proof of. What the provider said of the amount it will settle stands here only if it said so.
 *
 * `orderCurrency` and `orderAmount` are given where the customer was charged in another currency than the order is in.
 */
final readonly class MoneyTaken
{
    public function __construct(
        public Attempt $attempt,
        public CarbonInterface $at,
        public ?string $orderCurrency = null,
        public ?string $orderAmount = null,
        public ?string $settledCurrency = null,
        public ?string $settledAmount = null,
        public ?PaymentMethodKind $way = null,
        public ?Origin $origin = null,
        public ?int $orderId = null,
        public ?string $programme = null,
    ) {
    }
}
