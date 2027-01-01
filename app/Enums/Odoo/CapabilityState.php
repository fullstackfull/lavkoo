<?php

namespace App\Enums\Odoo;

/** How far it is proved that one domain can be read or written over a connection. A thing nobody looked at is not a thing that works. */
enum CapabilityState: string
{
    case NotLookedAt = 'not_looked_at';
    case SignedIn = 'signed_in';
    case ReadingProved = 'reading_proved';
    case WritingTried = 'writing_tried';
    case NotAvailable = 'not_available';
    case WaitingForApproval = 'waiting_for_approval';
}
