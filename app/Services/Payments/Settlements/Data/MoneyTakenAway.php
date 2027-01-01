<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Carbon\CarbonInterface;

/** A refund the provider confirmed, or a dispute it opened. `amount` is above nought, in the currency the customer paid; `key` names it for good. */
final readonly class MoneyTakenAway
{
    public function __construct(
        public Attempt $attempt,
        public ItemKind $kind,
        public string $key,
        public string $amount,
        public CarbonInterface $at,
        public ?string $reference = null,
        public ?string $settledAmount = null,
    ) {
    }
}
