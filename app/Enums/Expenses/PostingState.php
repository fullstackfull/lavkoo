<?php

namespace App\Enums\Expenses;

enum PostingState: string
{
    case NotPosted = 'not_posted';
    case Waiting = 'waiting';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return translate('expense_posting_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting => 'info',
            self::Posted => 'success',
            self::Cancelled => 'danger',
            default => 'neutral',
        };
    }
}
