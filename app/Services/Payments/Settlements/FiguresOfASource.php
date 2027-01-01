<?php

namespace App\Services\Payments\Settlements;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\AccountFigures;

/** Adds up the lines of a source over some days: the opening balance, every kind of movement apart, the transfers and the closing balance. */
final class FiguresOfASource
{
    public function __construct(private readonly ProviderStatements $statements)
    {
    }

    /** @return array<string, AccountFigures> by currency; a line without a day counts in the days asked for */
    public function between(int $source, ?string $from, ?string $until): array
    {
        $byKind = $opening = $announced = $received = $held = [];
        $add = static function (array &$sums, string $key, Money|string $amount): void {
            $sums[$key] = ($sums[$key] ?? Money::zero())->plus($amount);
        };
        foreach ($this->statements->of($source) as $statement) {
            foreach ($this->statements->lines($statement) as $line) {
                if ($until !== null && ($line->happenedOn ?? '') > $until) {
                    continue;
                }
                $isBefore = $from !== null && $line->happenedOn !== null && $line->happenedOn < $from;
                $byKind[$line->currency] ??= [];
                if (!$isBefore) {
                    $add($byKind[$line->currency], $line->kind->value, $line->amount);
                } elseif ($line->kind->isOwed()) {
                    $add($opening, $line->currency, $line->amount);
                }
                if ($isBefore && $line->kind->isHeldMoney()) {
                    $add($held, $line->currency, Money::of($line->amount)->negated());
                }
            }
            foreach ($this->statements->transfers($statement) as $transfer) {
                $byKind[$transfer->currency] ??= [];
                $arrived = Money::of($transfer->arrived)->compareTo($transfer->amount) >= 0 ? Money::of($transfer->part) : Money::of($transfer->arrived)->times($transfer->part)->dividedBy($transfer->amount);
                if ($transfer->announcedOn !== null && $from !== null && $transfer->announcedOn < $from) {
                    $add($opening, $transfer->currency, Money::of($transfer->part)->negated());
                } elseif ($until === null || ($transfer->announcedOn ?? '') <= $until) {
                    $add($announced, $transfer->currency, $transfer->part);
                    $add($received, $transfer->currency, $arrived);
                }
            }
        }

        return collect($byKind)->map(static fn (array $kinds, string $currency): AccountFigures => new AccountFigures(
            currency: $currency, opening: $opening[$currency] ?? Money::zero(), byKind: $kinds, announced: $announced[$currency] ?? Money::zero(),
            received: $received[$currency] ?? Money::zero(), heldBefore: $held[$currency] ?? Money::zero(),
        ))->all();
    }
}
