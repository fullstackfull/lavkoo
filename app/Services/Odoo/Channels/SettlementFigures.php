<?php

namespace App\Services\Odoo\Channels;

use App\Models\ChannelStatement;
use App\Services\OperationalCosts\Support\Money;

/** The figures of one statement. What the paper itself says stands beside them, and a difference stays a difference. */
final readonly class SettlementFigures
{
    /**
     * @param array<string, Money> $byKind signed, as the shop sees them
     * @param Money $aside what no kind was found for; it is in the payable amount and under no heading
     * @param Money|null $arrived null where nothing can say which part of a shared payout was of this statement
     */
    public function __construct(
        public ChannelStatement $statement,
        public array $byKind,
        public Money $opening,
        public Money $aside,
        public int $linesAside,
        public int $linesThatMayRepeat,
        public Money $announced,
        public ?Money $arrived,
    ) {
    }

    public function of(MovementGroup $group): Money
    {
        return Money::sum(array_filter($this->byKind, static fn (string $kind): bool => MovementKind::from($kind)->group() === $group, ARRAY_FILTER_USE_KEY));
    }

    public function kind(MovementKind $kind): Money
    {
        return $this->byKind[$kind->value] ?? Money::zero();
    }

    /** What the lines of this period come to, the transfers left out: they only move what was owed already. */
    public function movements(): Money
    {
        return Money::sum(array_filter($this->byKind, static fn (string $kind): bool => MovementKind::from($kind) !== MovementKind::Transfer, ARRAY_FILTER_USE_KEY))->plus($this->aside);
    }

    /** What the channel owes at the end of the period, with what it kept back taken off. */
    public function payable(): Money
    {
        return $this->opening->plus($this->movements());
    }

    /** Kept back in this period and not given back yet. It is still the shop's: no fee and no loss. */
    public function held(): Money
    {
        return $this->of(MovementGroup::Held)->negated();
    }

    /** What stays with the channel after the payouts that were announced. */
    public function closing(): Money
    {
        return $this->payable()->minus($this->announced);
    }

    /** What is still to come; null where nobody can say what came. */
    public function open(): ?Money
    {
        return $this->arrived === null ? null : $this->payable()->minus($this->arrived);
    }

    public function agreesWithThePaper(): bool
    {
        return ($this->statement->payable_stated === null || $this->payable()->equals($this->statement->payable_stated))
            && ($this->statement->closing_stated === null || $this->closing()->equals($this->statement->closing_stated));
    }

    public function canBeApproved(): bool
    {
        return $this->linesAside === 0 && $this->linesThatMayRepeat === 0 && $this->agreesWithThePaper();
    }
}
