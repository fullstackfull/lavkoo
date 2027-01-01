<?php

namespace App\Services\Fulfillment\Decision\Data;

/**
 * A road of one account and one service: two countries, and three facts that are never mixed up.
 *
 * `null` is "nobody said", which is not "no". A road is open only where all three say yes and today is within the days it was agreed for.
 */
final readonly class RoadAnswer
{
    /**
     * @param bool|null $termsSay what the public terms of the branch say
     * @param bool|null $proved what was seen on this very account or in its contract
     * @param bool|null $chosen what the owner chose
     * @param bool $isOpen
     * @param bool $isAsBefore nobody wrote anything down for it, and an account that stood before is read from the configuration as it always was
     * @param list<Reason> $reasons why it is not open
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?bool $termsSay,
        public ?bool $proved,
        public ?bool $chosen,
        public bool $isOpen,
        public bool $takesCash,
        public bool $isAsBefore = false,
        public ?string $mostCash = null,
        public ?string $cashCurrency = null,
        public array $reasons = [],
        public array $cashReasons = [],
    ) {
    }
}
