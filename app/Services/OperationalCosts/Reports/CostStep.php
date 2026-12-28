<?php

namespace App\Services\OperationalCosts\Reports;

use App\Services\OperationalCosts\Support\Money;

/** One kind of cost between what was sold and what stays: what is reckoned with (estimates included), what of it is settled, and the gaps in it. */
final class CostStep
{
    public Money $estimated;

    public Money $actual;

    public int $missing = 0;

    public int $pendingActual = 0;

    public int $disputed = 0;

    /** @var array<string, CostStep> what the kind is made of, by cost component; empty for a component itself */
    public array $components = [];

    public function __construct(public readonly string $key)
    {
        $this->estimated = Money::zero();
        $this->actual = Money::zero();
    }

    /** What of the cost still waits for the real charge: never less than nothing, whatever was credited since. */
    public function awaited(): Money
    {
        return $this->estimated->minus($this->actual)->max(Money::zero());
    }

    /** The settled part of the cost in percent, as a drawing needs it: between 0 and 100. */
    public function settledShare(): string
    {
        return $this->estimated->isNegative() ? self::share(part: $this->actual->negated(), whole: $this->estimated->negated()) : self::share(part: $this->actual, whole: $this->estimated);
    }

    public static function share(Money $part, Money $whole): string
    {
        return $whole->isPositive() ? $part->times(100)->dividedBy(divisor: $whole, scale: 2)->max(Money::zero())->min(Money::of(100))->toScale(2) : '0.00';
    }

    public function add(Money $estimated, Money $actual, int $missing, int $pendingActual, int $disputed): void
    {
        $this->estimated = $this->estimated->plus($estimated);
        $this->actual = $this->actual->plus($actual);
        $this->missing += $missing;
        $this->pendingActual += $pendingActual;
        $this->disputed += $disputed;
    }
}
