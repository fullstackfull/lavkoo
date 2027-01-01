<?php

namespace App\Services\DirectSupply\Data;

use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Support\Money;

/** What one line of a sale left over, in the currency of the reports, and how sure that is. */
final readonly class LineMargin
{
    public const FINAL = 'final';
    public const ESTIMATED = 'estimated';
    public const UNKNOWN = 'unknown';

    /** @param array<string, array{amount: ?Money, state: string}> $costs by kind of cost; an amount nobody knows is null and never zero */
    public function __construct(
        public SaleLine $line,
        public string $currency,
        public ?Money $revenue,
        public array $costs,
    ) {
    }

    /** Null as long as something in it is unknown: a margin without one of its costs would be a better one than there is. */
    public function margin(): ?Money
    {
        return $this->state() === self::UNKNOWN ? null : $this->revenue->minus(Money::sum(array_column($this->costs, 'amount')));
    }

    public function state(): string
    {
        $states = array_column($this->costs, 'state');

        return match (true) {
            $this->revenue === null || in_array(self::UNKNOWN, $states, true) => self::UNKNOWN,
            in_array(self::ESTIMATED, $states, true) => self::ESTIMATED,
            default => self::FINAL,
        };
    }

    public function cost(string $kind): ?Money
    {
        return $this->costs[$kind]['amount'] ?? null;
    }
}
