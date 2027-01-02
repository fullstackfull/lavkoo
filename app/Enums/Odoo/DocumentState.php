<?php

namespace App\Enums\Odoo;

/** Where a document stands between the shop and Odoo. Waiting, differing and unknown are said, and none of them is ever shown as done. */
enum DocumentState: string
{
    /** Nothing was sent, and the reason is written beside it. */
    case Waiting = 'waiting';
    case Draft = 'draft';
    case Posted = 'posted';
    /** It is in Odoo and does not say what the shop says. It is not posted from here. */
    case Differs = 'differs';
    case Cancelled = 'cancelled';
}
