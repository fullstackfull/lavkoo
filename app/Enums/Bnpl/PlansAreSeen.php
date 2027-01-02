<?php

namespace App\Enums\Bnpl;

/** Where a customer learns what a programme would cost them. */
enum PlansAreSeen: string
{
    /** The provider gives figures, or a widget that draws them, for a price nobody has paid yet. */
    case BEFORE_PAYING = 'before_paying';
    /** Only the page a payment opens shows them: before it there is a name and no figure. */
    case WHEN_PAYING = 'when_paying';
    /** No paper says so, and nothing is shown under a price. */
    case NOT_SAID = 'not_said';
}
