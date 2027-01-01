<?php

namespace App\Enums\Expenses;

enum PaymentState: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';

    public function label(): string
    {
        return translate('expense_payment_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Partial => 'warning',
            self::Paid => 'success',
            default => 'neutral',
        };
    }
}
