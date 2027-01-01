<?php

namespace App\Services\Payments\Settlements\Enums;

/** Where a difference stands. It is closed by evidence or by two people, and never by itself. */
enum DifferenceState: string
{
    case Waiting = 'waiting_for_evidence';
    case Open = 'open';
    case WithinRounding = 'within_rounding';
    case Explained = 'explained';
    case Agreed = 'agreed';
    case EndedByEvidence = 'ended_by_evidence';

    public function inWords(): string
    {
        return translate('settlement_difference_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting, self::Explained => 'warning',
            self::Open => 'danger',
            self::WithinRounding => 'neutral',
            self::Agreed, self::EndedByEvidence => 'success',
        };
    }

    public function needsAPerson(): bool
    {
        return in_array($this, [self::Waiting, self::Open, self::Explained], true);
    }
}
