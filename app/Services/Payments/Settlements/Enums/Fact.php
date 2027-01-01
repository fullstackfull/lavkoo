<?php

namespace App\Services\Payments\Settlements\Enums;

/** What is known of one of the four facts. Unknown is not no. */
enum Fact: string
{
    case Yes = 'yes';
    case Part = 'part';
    case NotYet = 'not_yet';
    case Unknown = 'unknown';
    case NotUsed = 'not_used';

    public function inWords(): string
    {
        return translate('fact_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Yes => 'success',
            self::Part => 'warning',
            default => 'neutral',
        };
    }
}
