<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\ChosenWay;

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

    /** What the customer pays with by its own name: the company or the network where there is one, and the way otherwise. */
    public static function nameOfTheWay(ChosenWay $way): string
    {
        return $way->programme === null ? translateIfKnown('way_of_paying_' . $way->kind->value) : self::nameOfTheProgramme($way->programme);
    }

    /** One nobody has named yet is read as it is written. */
    public static function nameOfTheProgramme(string $programme): string
    {
        $key = 'programme_' . $programme;
        $named = translateIfKnown($key);

        return $named === $key ? ucwords(str_replace('_', ' ', $programme)) : $named;
    }
}
