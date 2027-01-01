<?php

namespace App\Enums\Odoo\Matching;

/** How far one side was read. Only a side read whole, or up to the day in question, can say that something is NOT there. */
enum ReadState: string
{
    case Whole = 'whole';
    case UntilADay = 'until_a_day';
    case NotToTheEnd = 'not_to_the_end';
    case NotRead = 'not_read';
    case NotConnected = 'not_connected';
}
