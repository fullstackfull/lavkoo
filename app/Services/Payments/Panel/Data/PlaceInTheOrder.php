<?php

namespace App\Services\Payments\Panel\Data;

/** Where one gateway stands for one choice of market, currency and channel, and which row says so. */
final readonly class PlaceInTheOrder
{
    /**
     * @param array<string, mixed> $own what the row of exactly this choice says, empty where there is none
     * @param array{market: string, currency: string, channel: string}|null $positionFrom the wider row its place comes from, null when it is its own or nobody's
     * @param list<array<string, mixed>> $narrower the rows inside this choice that say something else
     */
    public function __construct(
        public string $gateway,
        public ?int $position,
        public bool $isOn,
        public bool $isDefault,
        public array $own,
        public ?array $positionFrom,
        public ?array $hiddenBy,
        public array $narrower,
    ) {
    }
}
