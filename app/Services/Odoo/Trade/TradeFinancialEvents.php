<?php

namespace App\Services\Odoo\Trade;

use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;

/** Goods, prices and names move no money: what was charged stands in the order. */
class TradeFinancialEvents implements DeclaresFinancialEvents, NamesMoneyPlaces
{
    public function kinds(): array
    {
        return [];
    }

    public function recordsBesideTheSource(): array
    {
        return [];
    }

    public function holdNoMovement(): array
    {
        return [
            'odoo_trade_packs' => 'How many pieces a pack holds. No money.',
            'odoo_trade_price_rules' => 'A price or a rate offered. What was charged stands in the order.',
            'odoo_trade_units' => 'The ratio of two units. No money.',
        ];
    }
}
