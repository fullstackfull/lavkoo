<?php

namespace App\Enums\Geography;

/**
 * How the reading of a carrier's list ended. Only `Whole` approves, marks as gone or replaces anything; each of the others is ONE problem of the source, never a
 * question for every place.
 */
enum ListReading: string
{
    case Whole = 'full';
    case Partial = 'partial';
    case Stopped = 'stopped';
    case Failed = 'failed';
    case ListsNothing = 'lists_nothing';
    case Reading = 'reading';

    public function isAProblemOfTheSource(): bool
    {
        return !in_array($this, [self::Whole, self::Reading], true);
    }
}
