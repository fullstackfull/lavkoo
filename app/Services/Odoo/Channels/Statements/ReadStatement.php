<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\OperationalCosts\Support\Money;

/** One statement as a file has it. What the paper does not say is null and never nought. */
final readonly class ReadStatement
{
    /** @param list<ReadMovement> $movements */
    public function __construct(
        public string $number,
        public bool $isNumberedThere,
        public string $currency,
        public array $movements,
        public ?string $from = null,
        public ?string $until = null,
        public ?string $paidOn = null,
        public ?string $payout = null,
        public ?string $payableStated = null,
    ) {
    }

    /** What the lines come to without the transfers, which only move what was owed already. */
    public function payable(): Money
    {
        return Money::sum(array_map(
            static fn (ReadMovement $movement): string => $movement->amount,
            array_filter($this->movements, static fn (ReadMovement $movement): bool => $movement->kind !== MovementKind::Transfer),
        ));
    }

    public function agreesWithThePaper(): bool
    {
        return $this->payableStated === null || $this->payable()->equals($this->payableStated);
    }

    /** @return array<string, Money> by group, and `aside` for what nobody can name yet */
    public function byGroup(): array
    {
        $sums = [];
        foreach ($this->movements as $movement) {
            $group = $movement->kind?->group()->value ?? 'aside';
            $sums[$group] = ($sums[$group] ?? Money::zero())->plus($movement->amount);
        }

        return array_filter(array_combine(
            array_column(MovementGroup::cases(), 'value'),
            array_map(static fn (MovementGroup $group): ?Money => $sums[$group->value] ?? null, MovementGroup::cases()),
        ) + ['aside' => $sums['aside'] ?? null]);
    }
}
