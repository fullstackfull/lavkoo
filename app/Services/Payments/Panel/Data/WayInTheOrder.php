<?php

namespace App\Services\Payments\Panel\Data;

/** One way or programme as the customers of a market find it, once, whichever accounts carry it. */
final readonly class WayInTheOrder
{
    /**
     * @param int|null $position null where nobody gave it a place and it stands where its gateway does
     * @param bool $isOfEveryMarket its place is the one of every market and not this market's own
     * @param array<string, array<string, mixed>> $carriers the rows of the accounts that carry it, by their keys, the one that takes the money first before
     */
    public function __construct(
        public string $kind,
        public string $programme,
        public ?int $position,
        public bool $isOfEveryMarket,
        public array $carriers,
    ) {
    }

    public function name(): string
    {
        return "$this->kind|$this->programme";
    }
}
