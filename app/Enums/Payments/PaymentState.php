<?php

namespace App\Enums\Payments;

/** What is known of the money of one attempt, by proof of the provider and never by the way a browser came back. */
enum PaymentState: string
{
    case CREATED = 'created';
    case SENT = 'sent';
    case WAITING = 'waiting';
    case AUTHORISED = 'authorised';
    case COLLECTED = 'collected';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
    case UNKNOWN = 'unknown';
    case IN_REVIEW = 'in_review';

    /** The one state that settles an order. An authorisation is a promise of the bank and not money. */
    public function isMoneyTaken(): bool
    {
        return $this === self::COLLECTED;
    }

    /** While this is true no second attempt is started by itself, and the customer is told to wait and not to pay again. */
    public function isUndecided(): bool
    {
        return in_array($this, [self::SENT, self::WAITING, self::AUTHORISED, self::UNKNOWN, self::IN_REVIEW], true);
    }
}
