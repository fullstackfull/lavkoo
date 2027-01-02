<?php

namespace App\Enums\Odoo;

enum InboundResult: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    /** Our own change coming back. */
    case Echo = 'echo';
    case Conflict = 'conflict';
    /** Nothing here answers to it beyond doubt, so a person ties it. */
    case NeedsTying = 'needs_tying';
    case OutOfScope = 'out_of_scope';
    case Refused = 'refused';
}
