<?php

namespace App\Enums\Bnpl;

/**
 * What a shop can ask a buy-now-pay-later provider to do to money it has already been promised (D2-09).
 *
 * These are the three the criterion names, and they are an enum rather than strings because each one is half of a
 * UNIQUE KEY: `(attempt_id, operation, provider_reference)`. A typo in a string would be a second operation at the
 * database level, and a second operation is a second movement of money.
 */
enum Operation: string
{
    /** Take some or all of the authorised amount. May happen more than once; the parts may not exceed the whole. */
    case Capture = 'capture';

    /** Give up the authorisation without taking anything. At most once, and only before any capture. */
    case Cancel = 'cancel';

    /** Send back some or all of what was captured. May happen more than once; the parts may not exceed the captured. */
    case Refund = 'refund';

    /** Does this operation move money towards the shop? Only a capture does. */
    public function increasesWhatTheShopHolds(): bool
    {
        return $this === self::Capture;
    }
}
