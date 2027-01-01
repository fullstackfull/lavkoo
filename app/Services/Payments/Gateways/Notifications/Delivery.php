<?php

namespace App\Services\Payments\Gateways\Notifications;

/** What the door did with one delivery. The provider is told no more than taken or refused. */
enum Delivery: string
{
    case REFUSED = 'refused';
    case TOO_LARGE = 'too_large';
    case ABOUT_NO_PAYMENT = 'about_no_payment';
    case HEARD = 'heard';
    case KEPT = 'kept';

    public function httpStatus(): int
    {
        return match ($this) {
            self::REFUSED => 401,
            self::TOO_LARGE => 413,
            default => 200,
        };
    }
}
