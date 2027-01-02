<?php

namespace App\Services\Payments\Settlements\Enums;

/** What happened to the money of a customer at a gateway. */
enum ItemKind: string
{
    case Collected = 'collected';
    case GivenBack = 'given_back';
    case Disputed = 'disputed';

    public function inWords(): string
    {
        return translate('payment_money_' . $this->value);
    }

    public function chargedFor(): ChargedFor
    {
        return match ($this) {
            self::Collected => ChargedFor::Collection,
            self::GivenBack => ChargedFor::Refund,
            self::Disputed => ChargedFor::Dispute,
        };
    }

    /** The line of a statement that says it happened. */
    public function mainLine(): LineKind
    {
        return match ($this) {
            self::Collected => LineKind::Receipt,
            self::GivenBack => LineKind::Refund,
            self::Disputed => LineKind::Dispute,
        };
    }
}
