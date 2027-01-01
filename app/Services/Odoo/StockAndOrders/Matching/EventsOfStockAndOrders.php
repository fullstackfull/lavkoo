<?php

namespace App\Services\Odoo\StockAndOrders\Matching;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/** What of stock and orders touches a value. This part books none of it: a sale is a promise, and the value of stock is Odoo's own or that of the costs that stand, never both. */
final class EventsOfStockAndOrders implements DeclaresFinancialEvents
{
    public function kinds(): array
    {
        return [
            new FinancialEventKind(
                code: 'sale.order_placed', domain: OdooDomain::Sales, source: 'orders', decision: FinancialDecision::MatchedOnly, odooModel: 'sale.order',
                why: 'An order is a promise and books nothing. Its sale in Odoo is written once under the reference of the order, and the invoice is made from it where one exists.',
            ),
            new FinancialEventKind(
                code: 'stock.cost_of_goods_sold', domain: OdooDomain::Stock, source: 'inventory_cost_consumptions', decision: FinancialDecision::HeldWithAReason, odooModel: 'account.move',
                why: 'The cost of what left. Odoo books it by itself when the stock is valued automatically, and the present draft entries of costs book it too: one of the two, chosen in the scope and never both. Until it is chosen, the present way stays.',
            ),
            new FinancialEventKind(
                code: 'stock.value_lost_or_found', domain: OdooDomain::Stock, source: 'stock_movements', decision: FinancialDecision::HeldWithAReason, odooModel: 'stock.move',
                why: 'Counting differences, damage and expiry. The shop records pieces and no value, and Odoo values an adjustment itself, so an entry from here would be the second.',
            ),
        ];
    }
}
