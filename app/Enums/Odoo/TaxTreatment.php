<?php

namespace App\Enums\Odoo;

/** How a line stands to one tax. `NotDecided` is none of the others, and above all it is not zero. */
enum TaxTreatment: string
{
    case Ordinary = 'ordinary';
    case ZeroRated = 'zero_rated';
    case Exempt = 'exempt';
    case OutsideScope = 'outside_scope';
    case NotRegistered = 'not_registered';
    case CollectedByPlatform = 'collected_by_platform';
    case OwedBySeller = 'owed_by_seller';
    case ReverseCharge = 'reverse_charge';
    case NotDecided = 'not_decided';

    /** @return list<self> what a rule may say; the rest is worked out from facts */
    public static function ofARule(): array
    {
        return [self::Ordinary, self::ZeroRated, self::Exempt, self::OutsideScope, self::ReverseCharge];
    }

    public function hasARate(): bool
    {
        return $this === self::Ordinary || $this === self::ReverseCharge;
    }

    public function isDecided(): bool
    {
        return $this !== self::NotDecided;
    }
}
