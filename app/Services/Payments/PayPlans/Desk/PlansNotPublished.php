<?php

namespace App\Services\Payments\PayPlans\Desk;

use RuntimeException;

/** Nothing was put in force, and why. */
final class PlansNotPublished extends RuntimeException
{
    public const MOVED_ON = 'somebody_else_published_since_you_began';

    public const NOT_WHAT_WAS_SEEN = 'the_draft_changed_since_you_looked_at_it';

    public const REFUSED = 'some_rows_cannot_be_put_in_force';

    /** @param string $words a translation key */
    public function __construct(public readonly string $words)
    {
        parent::__construct($words);
    }
}
