<?php

namespace App\Services\Odoo\Documents\Register;

use App\Enums\Odoo\FinancialDecision as Decision;
use App\Enums\Odoo\OdooDomain as Domain;
use App\Enums\OperationalCosts\CostClass;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/**
 * The events other parts will tell, with the decision the register proposes, until the part declares them itself.
 *
 * A part that declares a kind of the same code takes its place without a change here. This class carries no tag for that reason.
 */
final class EventsOfTheOtherParts implements DeclaresFinancialEvents, StatesFactsOfEvents, NamesMoneyPlaces, NamesLedgerWords
{
    private const COMPANY_OF_THE_SCOPE = 'the company of the scope';

    private const COMPANY_OF_THE_ORDER = 'the company of the order; none on the document of a supplier, so it waits until one is named';

    public function kinds(): array
    {
        return array_map(static fn (EventRow $row): FinancialEventKind => $row->kind, $this->rows());
    }

    public function facts(): array
    {
        return collect($this->rows())->mapWithKeys(static fn (EventRow $row): array => [$row->kind->code => $row->facts])->all();
    }

    public function recordsBesideTheSource(): array
    {
        return [
            'purchase_order_items' => ['purchase.order'],
            'inventory_cost_layers' => ['purchase.goods_received', 'stock.cost_of_goods_sold'],
            'operational_cost_invoice_items' => ['purchase.supplier_bill', 'expense.service_bill', 'channel.statement_line'],
            'operational_cost_allocations' => ['expense.cost_of_an_order'],
            'external_order_lines' => ['channel.sale'],
            'provider_fulfillment_items' => ['dropship.supplier_cost'],
            'delivery_syria_parcels' => ['carrier.cash_handed_over', 'expense.cost_of_an_order'],
            'courier_cash_lines' => ['carrier.cash_handed_over'],
            ...array_fill_keys(['carrier_cash_movements', 'carrier_transfer_parts', 'entrusted_errands'], ['carrier.cash_handed_over']),
            ...array_fill_keys(['carrier_money_lines', 'carrier_statement_lines', 'direct_file_rows', 'entrusted_money_lines'], ['carrier.cash_handed_over', 'expense.cost_of_an_order']),
            ...array_fill_keys(['carrier_parcels', 'direct_parcels', 'entrusted_parcels', 'oto_parcels'], ['expense.cost_of_an_order']),
            'wholesale_order_lines' => ['invoice.order_sale'],
        ];
    }

    public function holdNoMovement(): array
    {
        $price = 'A price or a rate offered. What was charged stands in the order.';
        $figure = 'A figure for a report, counted from records that have events of their own.';
        $rule = 'A rule. What it came to stands where it was applied.';

        return [
            ...array_fill_keys([
                'products', 'product_stocks', 'digital_product_variations', 'deal_of_the_days', 'flash_deal_products', 'stock_clearance_products', 'stock_clearance_setups',
                'category_shipping_costs', 'cross_border_shipping_rates', 'delivery_syria_governorate_rates', 'shipping_methods', 'shipping_zones', 'shipping_rule_drafts',
                'provider_catalog_items', 'provider_product_mappings', 'sales_channel_product_mappings',
                'product_card_offers', 'wholesale_prices',
            ], $price),
            ...array_fill_keys(['product_price_changes', 'provider_price_changes', 'exchange_rate_logs'], 'The history of a price or a rate. The rate an order was made at is frozen in the order.'),
            ...array_fill_keys(['carts', 'cart_shippings', 'abandoned_cart_reminders'], 'A basket. Nothing is owed until it is an order.'),
            ...array_fill_keys(['analytics_daily', 'analytics_events', 'analytics_sessions', 'analytics_visitors', 'telemetry_daily', 'seller_insights', 'seller_sla_breaches', 'product_metrics'], $figure),
            ...array_fill_keys(['carrier_parcel_units', 'direct_parcel_units', 'entrusted_parcel_units', 'oto_parcel_units'], 'What lies in a parcel, at the price frozen in the order.'),
            ...array_fill_keys(['operational_cost_reconciliations', 'odoo_reconciliations', 'odoo_matching_closing_items', 'odoo_matching_items', 'odoo_matching_shares'], 'A comparison of records that have events of their own.'),
            ...array_fill_keys([
                'inventory_pools', 'inventory_source_policies', 'seller_pricing_policies', 'sellers', 'taxes', 'carrier_account_roads', 'odoo_matching_limits', 'pay_plan_papers',
                'payment_account_assignments', 'payment_account_ways', 'payment_settlement_tariffs', 'wholesale_groups',
            ], $rule),
            'inventory_location_balances' => 'Pieces, not money. Their value stands in `inventory_cost_consumptions`.',
            ...array_fill_keys([
                'address_cities', 'ai_setting_logs', 'ai_settings', 'api_snapshots', 'product_works', 'provider_city_sync_runs', 'reviews', 'seller_bulk_jobs',
                'geo_country_levels', 'geo_places', 'packing_units',
            ], 'Counts, places, sizes or marks. No money.'),
        ];
    }

    public function words(): array
    {
        return [
            'operational_cost_entries.cost_class' => [
                CostClass::ProductCost->value => 'stock.cost_of_goods_sold',
                CostClass::Fulfillment->value => 'expense.cost_of_an_order',
                CostClass::Storage->value => 'expense.cost_of_an_order',
                CostClass::PaymentFee->value => 'gateway.fee',
                CostClass::MarketplaceFee->value => 'channel.fee',
                CostClass::Other->value => 'expense.cost_of_an_order',
            ],
        ];
    }

    /** @return list<EventRow> */
    private function rows(): array
    {
        return [...$this->stockAndOrders(), ...$this->purchases(), ...$this->channels(), ...$this->expenses(), ...$this->taxes()];
    }

    /** @return list<EventRow> */
    private function stockAndOrders(): array
    {
        return [
            new EventRow(part: 'stock-orders', code: 'sale.order_placed', domain: Domain::Sales, source: 'orders', decision: Decision::MatchedOnly, odooModel: 'sale.order',
                why: 'An order is a promise and books nothing. The sales order is made from the same row as the invoice, and the invoice is made from the sales order where one exists.',
                company: 'the company of the order', currency: '`orders.currency_code`', dates: 'the day it was placed', takenBackBy: 'cancellation'),
            new EventRow(part: 'stock-orders', code: 'stock.cost_of_goods_sold', domain: Domain::Stock, source: 'inventory_cost_consumptions', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: 'The cost of what left. Odoo books it by itself when the stock is valued automatically, and the present draft entries of costs book it too: one of the two, chosen in the scope and never both. Until it is chosen, the present way stays.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`inventory_cost_consumptions.currency`', dates: '`consumed_at`', takenBackBy: '`reversed_at`, when goods come back sound'),
            new EventRow(part: 'stock-orders', code: 'stock.value_lost_or_found', domain: Domain::Stock, source: 'stock_movements', decision: Decision::HeldWithAReason, odooModel: 'stock.move',
                why: 'Counting differences, damage and expiry. The shop records pieces and no value. Odoo values an adjustment itself, so an entry from here would be the second.',
                company: self::COMPANY_OF_THE_SCOPE, currency: 'not recorded', dates: 'the day of the movement', takenBackBy: 'the opposite movement'),
        ];
    }

    /** @return list<EventRow> */
    private function purchases(): array
    {
        return [
            new EventRow(part: 'purchases', code: 'purchase.order', domain: Domain::Purchasing, source: 'purchase_orders', decision: Decision::MatchedOnly, odooModel: 'purchase.order',
                why: 'An order to a supplier books nothing until goods or a bill come.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`purchase_orders.currency`', dates: '`ordered_at`', takenBackBy: 'cancellation'),
            new EventRow(part: 'purchases', code: 'purchase.goods_received', domain: Domain::Purchasing, source: 'inventory_cost_layers', decision: Decision::HeldWithAReason, odooModel: 'stock.picking',
                why: 'Goods in stock at a cost, before their bill. Odoo books it by itself where stock is valued automatically; no entry is made from here.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`inventory_cost_layers.currency`', dates: '`received_at`', takenBackBy: 'a return to the supplier'),
            new EventRow(part: 'purchases', code: 'purchase.supplier_bill', domain: Domain::Purchasing, source: 'operational_cost_invoices', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A bill of kind `purchase`: one `in_invoice` per supplier and number of theirs, tied first. The estimate of the cost before it is not a bill.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`operational_cost_invoices.currency`', dates: '`invoice_date`', takenBackBy: 'a credit note of the supplier'),
            new EventRow(part: 'purchases', code: 'purchase.supplier_paid', domain: Domain::Purchasing, source: 'operational_cost_invoices', decision: Decision::MatchedOnly, odooModel: 'account.payment',
                why: 'The shop records no payment to a supplier. It is made in Odoo or at the bank and only read from there.',
                company: self::COMPANY_OF_THE_SCOPE, currency: 'of the bill', dates: 'the day of the payment', takenBackBy: 'in Odoo'),
            new EventRow(part: 'purchases', code: 'dropship.supplier_cost', domain: Domain::Dropship, source: 'provider_fulfillments', decision: Decision::HeldWithAReason, odooModel: 'purchase.order',
                why: '`provider_cost`: what whoever sends the goods straight to the customer says it costs. It is a claim until their bill comes and is then told as `purchase.supplier_bill`, never beside it.',
                company: self::COMPANY_OF_THE_ORDER, currency: '`provider_fulfillments.currency`', dates: '`shipped_at`', takenBackBy: 'cancellation or return'),
        ];
    }

    /** @return list<EventRow> */
    private function channels(): array
    {
        $ofTheAccount = ['part' => 'channels', 'company' => 'the company the account of the channel is set to', 'currency' => 'of the statement'];

        return [
            new EventRow(...$ofTheAccount, code: 'channel.sale', domain: Domain::Settlements, source: 'external_order_mappings', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A sale on a marketplace. One sale, also when an internal order (`payment_method = marketplace_prepaid`) was made to ship it: `invoice.order_sale` leaves those orders out. Per order or summed by settlement is a setting of the scope.',
                dates: 'the day of the order; tax by the tax decision', takenBackBy: '`channel.refund`'),
            new EventRow(...$ofTheAccount, code: 'channel.refund', domain: Domain::Settlements, source: 'external_order_mappings', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'What the marketplace gave its customer back (`refunded_total`). The shop pays nothing itself: the next settlement is lower.',
                dates: 'the day the marketplace states', takenBackBy: 'an adjustment of the marketplace'),
            new EventRow(...$ofTheAccount, code: 'channel.fee', domain: Domain::Settlements, source: 'operational_cost_entries', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'A fee of the marketplace. The draft entries of costs that stand tell it today; the settlement ties to them and books no fee twice.',
                dates: '`occurred_at`', takenBackBy: 'an adjustment of the marketplace'),
            new EventRow(...$ofTheAccount, code: 'channel.statement_line', domain: Domain::Settlements, source: 'operational_cost_invoices', decision: Decision::MatchedOnly, odooModel: null,
                why: 'A line of a statement (`kind = marketplace_statement`). It proves sales, refunds, fees and holds that have events of their own, and is no event beside them. A line that belongs to nothing waits for a person.',
                dates: 'the period of the statement', takenBackBy: 'a corrected statement'),
            new EventRow(...$ofTheAccount, code: 'channel.payout_received', domain: Domain::Settlements, source: 'sales_channel_events', decision: Decision::TiesToADocument, odooModel: 'account.bank.statement.line',
                why: 'A transfer of a marketplace, a gateway or a carrier reaching the bank. It empties the clearing account of whoever held the money and is no income.',
                dates: 'the day of the bank', takenBackBy: 'the bank'),
            new EventRow(code: 'gateway_settlement.held', part: 'payments', domain: Domain::Settlements, source: 'operational_cost_invoices', decision: Decision::MatchedOnly, odooModel: null,
                why: 'Money a gateway keeps back for a time, and its release. It is still owed to the shop: no fee and no loss when it is held, and no sale when it is let go. Today only a statement says so.',
                company: 'the company of the account of the gateway', currency: 'of the statement', dates: 'the day it was held and the day it was let go', takenBackBy: 'its release'),
            new EventRow(...$ofTheAccount, code: 'gateway.fee', domain: Domain::Settlements, source: 'operational_cost_entries', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'What a gateway kept. The draft entries of costs that stand tell it; the settlement of the gateway ties to them.',
                dates: 'the day of the payment, or of the statement', takenBackBy: 'the statement'),
            new EventRow(code: 'carrier.cash_handed_over', part: 'channels', domain: Domain::Settlements, source: 'courier_cash_statements', decision: Decision::TiesToADocument, odooModel: 'account.bank.statement.line',
                why: 'Cash an outside courier collected at the door and handed over, less its fee. It empties the clearing account of the courier. The payment of each order is `payment.cash_on_delivery` already.',
                company: 'the companies of the orders in it', currency: 'of the statement', dates: 'the day it was paid out', takenBackBy: 'a corrected statement'),
        ];
    }

    /** @return list<EventRow> */
    private function expenses(): array
    {
        return [
            new EventRow(part: 'expenses', code: 'expense.cost_of_an_order', domain: Domain::Expenses, source: 'operational_cost_entries', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'Picking, packing, storage, delivery and the like, from `OperationalCosts`. The draft entries that stand (`PKSA-COST-…`) stay the one way they are told. A bill for the same service replaces the estimate and is not told beside it.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`operational_cost_entries.base_currency`', dates: '`period_date`', takenBackBy: 'the entry that supersedes it'),
            new EventRow(part: 'expenses', code: 'expense.service_bill', domain: Domain::Expenses, source: 'operational_cost_invoices', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A bill of kind `service`. One `in_invoice` per provider and number; the costs it covers become what it says.',
                company: self::COMPANY_OF_THE_SCOPE, currency: '`operational_cost_invoices.currency`', dates: '`invoice_date`', takenBackBy: 'a credit note of the provider'),
        ];
    }

    /** @return list<EventRow> */
    private function taxes(): array
    {
        return [
            new EventRow(part: 'taxes', code: 'tax.charged_on_an_order', domain: Domain::Taxes, source: 'order_taxes', decision: Decision::TiesToADocument, odooModel: 'account.tax',
                why: 'The tax an order was charged. It is a line of the invoice and never an entry of its own. An order with none recorded is an order whose tax is not known here, not one without tax.',
                company: 'the company of the order', currency: 'as the order; `order_taxes.currency_rate`', dates: 'the tax day of the invoice', takenBackBy: 'the credit note, by the same class'),
        ];
    }
}
