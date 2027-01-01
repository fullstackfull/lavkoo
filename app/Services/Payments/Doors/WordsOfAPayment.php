<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentState;

/** The three things a customer is told of a payment. Whatever is not known for certain is waiting, and never a failure. */
final class WordsOfAPayment
{
    public const WAITING = 'waiting';

    public const PAID = 'paid';

    public const NOT_PAID = 'not_paid';

    public static function forTheCustomer(PaymentState $state): string
    {
        return match ($state) {
            PaymentState::COLLECTED => self::PAID,
            PaymentState::FAILED, PaymentState::CANCELLED, PaymentState::EXPIRED, PaymentState::CREATED => self::NOT_PAID,
            default => self::WAITING,
        };
    }
}
