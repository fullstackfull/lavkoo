<?php

namespace App\Enums\DirectSupply;

/** What the shop is in a sale of goods a supplier sends: their buyer and seller, or only the one who brings the two together. */
enum SupplyRole: string
{
    case BuysAndSells = 'buys_and_sells';
    case Mediates = 'mediates';

    public function label(): string
    {
        return translate('supply_role_' . $this->value);
    }
}
