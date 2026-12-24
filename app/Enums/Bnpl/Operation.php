<?php

namespace App\Enums\Bnpl;

/**
 * What a shop can ask a buy-now-pay-later provider to do to money it has already been promised (D2-09).
 *
 * These are the three the criterion names, and they are an enum rather than strings because each one is half of a
 * UNIQUE KEY: `(attempt_id, operation, idempotency_key)`. A typo in a string would be a second operation at the
 * database level, and a second operation is a second movement of money.
 */
enum Operation: string
{
    /** Take some or all of the authorised amount. May happen more than once; the parts may not exceed the whole. */
    case Capture = 'capture';

    /** Give up whatever has not been captured: all of the authorisation, or the rest of it after a part was taken. At most once. */
    case Cancel = 'cancel';

    /** Send back some or all of what was captured. May happen more than once; the parts may not exceed the captured. */
    case Refund = 'refund';

    /**
     * Does this answer say that the provider DID what was asked?
     *
     * Answered per operation, because one status means different things to different questions: `Cancelled` is a cancel that went
     * through and is no answer at all to a capture. A refund leaves the promise captured, so that is what a provider answers it with.
     */
    public function isDoneWhenTheAnswerIs(AttemptStatus $answer): bool
    {
        return $this === self::Cancel ? $answer === AttemptStatus::Cancelled : $answer->saysMoneyWasTaken();
    }

    /** Does this operation move money towards the shop? Only a capture does. */
    public function increasesWhatTheShopHolds(): bool
    {
        return $this === self::Capture;
    }
}
