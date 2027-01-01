<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Enums\LineKind;

/** What a merchant account comes to in one currency over some days, every part of it by itself and signed as the shop sees it. */
final readonly class AccountFigures
{
    /** @param array<string, Money> $byKind */
    public function __construct(
        public string $currency,
        public Money $opening,
        public array $byKind,
        public Money $announced,
        public Money $received,
        public Money $heldBefore,
    ) {
    }

    public function kind(LineKind ...$kinds): Money
    {
        return Money::sum(array_map(fn (LineKind $kind): Money => $this->byKind[$kind->value] ?? Money::zero(), $kinds));
    }

    /** What the provider owes and may be asked for: held money is not in it. */
    public function payable(): Money
    {
        return $this->opening->plus(Money::sum(array_filter($this->byKind, static fn (string $kind): bool => LineKind::from($kind)->isOwed(), ARRAY_FILTER_USE_KEY)));
    }

    /** What stays with the provider after the transfers that were announced. */
    public function closing(): Money
    {
        return $this->payable()->minus($this->announced);
    }

    /** Owed and not in the bank. */
    public function open(): Money
    {
        return $this->payable()->minus($this->received);
    }

    /** Kept back and not released yet. It is still the shop's. */
    public function held(): Money
    {
        return $this->heldBefore->minus($this->kind(LineKind::Held, LineKind::Released));
    }
}
