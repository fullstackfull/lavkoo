<?php

namespace App\Services\Odoo\Channels;

use App\Services\OperationalCosts\Support\Money;

/** One kind of fee of one statement, as each side tells it. However many sides tell it, it counts once. A cost stands above nought here. */
final readonly class FeeOnce
{
    /** @param array<string, Money> $told by side: statement, interface, invoice, bank; a side that says nothing is not there */
    public function __construct(public MovementKind $kind, public string $currency, public array $told)
    {
    }

    public function counted(): Money
    {
        return array_values($this->told)[0] ?? Money::zero();
    }

    /** Whether every side that speaks says the same. One side alone agrees with nobody. */
    public function sidesAgree(): ?bool
    {
        if (count($this->told) < 2) {
            return null;
        }

        return array_filter($this->told, fn (Money $told): bool => !$told->equals($this->counted())) === [];
    }
}
