<?php

namespace App\Services\Fulfillment\Depots;

use Carbon\CarbonInterface;

/**
 * How one thing stands in one place, each figure for itself. Null is "not known", and never zero.
 *
 * `free` is worked out once, from what stands there: what was promised to an order and has not left is taken off, and so is what came back and nobody has
 * looked at, and what was found unfit. What is expected or forecast is shown beside it and never counted in.
 */
final readonly class StandingOfAThing
{
    public ?int $free;

    public function __construct(
        public ?int $onHand,
        public ?int $forecasted,
        public int $comingIn,
        public int $reserved,
        public int $waitingForALook,
        public int $unfit,
        public ?CarbonInterface $readAt,
        public bool $isOld,
    ) {
        $this->free = $onHand === null ? null : max(0, $onHand - $reserved - $waitingForALook - $unfit);
    }
}
