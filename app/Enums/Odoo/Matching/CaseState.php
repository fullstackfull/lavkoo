<?php

namespace App\Enums\Odoo\Matching;

enum CaseState: string
{
    /** Somebody has to answer for it. */
    case Open = 'open';
    /** It is only a matter of time so far: the day it is due has not come. */
    case Waiting = 'waiting';
    /** Two people agreed that it may stay as it is, for the figures they saw and no others. */
    case Explained = 'explained';
    /** An approved correction is with the part that owns the document. */
    case HandedOver = 'handed_over';
    /** The records agree now. */
    case Settled = 'settled';

    /** @return list<string> */
    public static function unanswered(): array
    {
        return [self::Open->value, self::Waiting->value, self::HandedOver->value];
    }
}
