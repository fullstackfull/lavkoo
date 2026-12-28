<?php

namespace App\Services\OperationalCosts\Reports;

use App\Services\OperationalCosts\Support\Money;

/** One unit laid on one line: what was paid for it, what it cost to bring it in, and what is left of its price. Sold under its cost, the line is as long as the cost and what is lacking is said. */
final readonly class CostBesidePrice
{
    public function __construct(public Money $cost, public Money $landed, public ?Money $price)
    {
    }

    public function whole(): Money
    {
        return $this->cost->plus($this->landed);
    }

    /** What the price leaves above the cost, less than nothing when it does not cover it. Null where no price in the same money is known. */
    public function between(): ?Money
    {
        return $this->price?->minus($this->whole());
    }

    public function isUnderItsCost(): bool
    {
        return $this->between()?->isNegative() ?? false;
    }

    /** @return array{cost: string, landed: string, price: string} each in percent of the line */
    public function shares(): array
    {
        $line = $this->price?->max($this->whole()) ?? $this->whole();

        return [
            'cost' => CostStep::share(part: $this->cost, whole: $line),
            'landed' => CostStep::share(part: $this->landed, whole: $line),
            'price' => CostStep::share(part: $this->price ?? Money::zero(), whole: $line),
        ];
    }
}
