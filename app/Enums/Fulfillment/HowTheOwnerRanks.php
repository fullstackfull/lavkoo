<?php

namespace App\Enums\Fulfillment;

/** How a rule tells its companies apart once all that is not allowed is gone. Cheapest and fastest are used only where the owner chose them. */
enum HowTheOwnerRanks: string
{
    /** The places the owner gave. Two on one place are undecided. */
    case OwnPlaces = 'own_places';
    case Cheapest = 'cheapest';
    case Fastest = 'fastest';

    public function labelKey(): string
    {
        return 'ranked_by_' . $this->value;
    }
}
