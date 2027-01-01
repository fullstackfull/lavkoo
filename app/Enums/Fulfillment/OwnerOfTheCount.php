<?php

namespace App\Enums\Fulfillment;

/** Whose count of the goods in a place is the true one. Only the owner's count is written to the other side, never both ways. */
enum OwnerOfTheCount: string
{
    case Shop = 'shop';
    case Carrier = 'carrier';

    public function labelKey(): string
    {
        return 'count_owner_' . $this->value;
    }
}
