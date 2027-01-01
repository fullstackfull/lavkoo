<?php

namespace App\Services\Odoo\Matching;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Matching\Data\SideRead;

/** The records of one event by side, and what may be concluded from a side that says nothing. */
final readonly class ComparisonContext
{
    /**
     * @param array<string, list<MatchingRow>> $bySide final records only
     * @param list<string> $draftSides sides that hold it, not final yet
     * @param list<string> $needs
     * @param array<string, SideRead> $reads
     * @param array<string, array{id: int, amount: string}> $limits
     */
    public function __construct(
        public array $bySide,
        public array $draftSides,
        public array $needs,
        public array $reads,
        public string $day,
        public ?string $dueOn,
        public string $today,
        public ?string $companyCurrency,
        public array $limits,
    ) {
    }

    public function has(string $side): bool
    {
        return isset($this->bySide[$side]);
    }

    public function isAskedOf(string $side): bool
    {
        return $this->has($side) || in_array($side, $this->needs, true);
    }

    public function wouldShow(string $side): bool
    {
        return ($this->reads[$side] ?? null)?->wouldHaveShown($this->day) === true;
    }

    /** The first of the sides whose read was broken off: what it did give may be half of it. @param array<string> $sides */
    public function cutShort(array $sides): ?string
    {
        foreach ($sides as $side) {
            if (($this->reads[$side] ?? null)?->isCutShort() === true) {
                return $side;
            }
        }

        return null;
    }

    public function isOverdue(): bool
    {
        return $this->dueOn !== null && $this->dueOn < $this->today;
    }

    /** Whose word stands for "here" beside Odoo: the shop's own record, or that of the one who settles where the shop keeps none. */
    public function sideOfTheShop(): string
    {
        foreach ([EventComparison::SHOP, ...EventComparison::PARTNERS] as $side) {
            if ($this->has($side)) {
                return $side;
            }
        }
        foreach ([EventComparison::SHOP, ...EventComparison::PARTNERS, EventComparison::BANK] as $side) {
            if (in_array($side, $this->needs, true) || $this->has($side)) {
                return $side;
            }
        }

        return EventComparison::SHOP;
    }

    public function sideThatExpectsMoney(): ?string
    {
        foreach ([...EventComparison::PARTNERS, EventComparison::SHOP, EventComparison::ODOO] as $side) {
            if ($this->has($side)) {
                return $side;
            }
        }

        return null;
    }

    /** Null where the side is silent or names more than one currency. */
    public function currency(string $side): ?string
    {
        $currencies = array_unique(array_map(static fn (MatchingRow $row): string => $row->currency, $this->bySide[$side] ?? []));

        return count($currencies) === 1 ? reset($currencies) : null;
    }

    public function total(string $side): ?Money
    {
        return $this->currency($side) === null ? null : Money::sum(array_map(static fn (MatchingRow $row): string => $row->amount, $this->bySide[$side]));
    }

    /** In the currency of the company, by the rate each record was booked at. Null where one of them names none: a rate of today is not a rate of that day. */
    public function companyTotal(string $side): ?Money
    {
        $sum = Money::zero();
        foreach ($this->bySide[$side] ?? [] as $row) {
            $amount = $row->figures['company_amount'] ?? ($row->currency === $this->companyCurrency ? $row->amount : null);
            if ($amount === null) {
                return null;
            }
            $sum = $sum->plus((string) $amount);
        }

        return $this->has($side) ? $sum : null;
    }

    /** Null where one record of the side does not name it: a part of a sum is not the sum. */
    public function figure(string $side, string $name): ?Money
    {
        $sum = Money::zero();
        foreach ($this->bySide[$side] ?? [] as $row) {
            if (!isset($row->figures[$name])) {
                return null;
            }
            $sum = $sum->plus((string) $row->figures[$name]);
        }

        return $this->has($side) ? $sum : null;
    }

    /** @return list<string> */
    public function names(string $side, string $name): array
    {
        $names = array_unique(array_filter(array_map(static fn (MatchingRow $row): string => trim((string) ($row->figures[$name] ?? '')), $this->bySide[$side] ?? []), static fn (string $word): bool => $word !== ''));
        sort($names);

        return $names;
    }
}
