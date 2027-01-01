<?php

namespace App\Enums\Expenses;

/** What the people of the shop decided about an expense. It says nothing of sending, posting, paying or matching: each of these has a state of its own. */
enum ExpenseState: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Approved = 'approved';
    case Refused = 'refused';
    case Cancelled = 'cancelled';

    public function isOpenToChange(): bool
    {
        return in_array($this, [self::Draft, self::Submitted, self::Returned, self::Approved], true);
    }

    public function isStanding(): bool
    {
        return $this !== self::Refused && $this !== self::Cancelled;
    }

    public function label(): string
    {
        return translate('expense_status_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Submitted => 'info',
            self::Returned => 'warning',
            self::Approved => 'success',
            self::Refused => 'danger',
            default => 'neutral',
        };
    }
}
