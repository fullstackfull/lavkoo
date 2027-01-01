<?php

namespace App\Enums\Payments;

/** What is known of money given back. ASKED is not GIVEN_BACK. */
enum RefundState: string
{
    case ASKED = 'asked';
    case WAITING = 'waiting';
    case GIVEN_BACK = 'given_back';
    case REFUSED = 'refused';
    case UNKNOWN = 'unknown';
    case BY_HAND = 'by_hand';
    /** It cannot go back through the gateway, so nothing was sent and a person has to see to it. */
    case CLAIMED = 'claimed';
}
