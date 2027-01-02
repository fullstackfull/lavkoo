<?php

namespace App\Enums\Expenses;

enum MatchingState: string
{
    case NotMatched = 'not_matched';
    case Matched = 'matched';
    case Differs = 'differs';

    public function label(): string
    {
        return translate('expense_matching_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Matched => 'success',
            self::Differs => 'danger',
            default => 'neutral',
        };
    }
}
