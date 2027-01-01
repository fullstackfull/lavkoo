<?php

namespace App\Enums\Expenses;

enum SendingState: string
{
    case NotSent = 'not_sent';
    case Waiting = 'waiting';
    case Sent = 'sent';
    /** The answer was lost. Nobody sends it again before a person has looked in Odoo. */
    case Unknown = 'unknown';
    case Held = 'held';
    /** It began in Odoo, so there is nothing to send. */
    case FromOdoo = 'from_odoo';

    /** Whether Odoo holds, or may hold, a document made from this expense: from then on it is corrected by another paper and not changed. */
    public function mayStandInOdoo(): bool
    {
        return $this !== self::NotSent && $this !== self::Held;
    }

    public function label(): string
    {
        return translate('expense_sending_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting => 'info',
            self::Sent, self::FromOdoo => 'success',
            self::Unknown => 'danger',
            self::Held => 'warning',
            default => 'neutral',
        };
    }
}
