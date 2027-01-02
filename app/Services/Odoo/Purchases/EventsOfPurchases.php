<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\EventRow;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;
use App\Services\Odoo\Documents\Register\StatesFactsOfEvents;

/** Every financial event of a purchase, with the one place its amount comes from and what keeps it from being written twice. */
class EventsOfPurchases implements DeclaresFinancialEvents, NamesMoneyPlaces, StatesFactsOfEvents
{
    private const COMPANY_OF_THE_SCOPE = 'the company of the scope';

    private const COMPANY_OF_THE_BILL = 'the company the bill was approved for; another company is refused';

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
            'direct_order_lines' => ['dropship.request'],
            'supplier_bills' => ['purchase.supplier_bill', 'purchase.supplier_credit_note'],
            'supplier_bill_shares' => ['purchase.supplier_bill', 'purchase.supplier_credit_note'],
            'supplier_money_uses' => ['purchase.supplier_paid'],
        ];
    }

    public function holdNoMovement(): array
    {
        return ['supply_agreements' => 'A rule: who sells the goods and at what commission. What it came to stands in the lines of the sale.'];
    }

    /** @return list<EventRow> */
    private function rows(): array
    {
        $creates = FinancialDecision::CreatesADocument;
        $matches = FinancialDecision::MatchedOnly;
        $held = FinancialDecision::HeldWithAReason;

        return [
            $this->row('purchase.order', OdooDomain::Purchasing, 'purchase_orders', $creates, 'purchase.order', 'An order for our own shelves, written as a request nobody has confirmed. It books nothing until goods or a bill come.', currency: '`purchase_orders.currency`', dates: '`ordered_at`', takenBackBy: 'cancellation'),
            $this->row('purchase.goods_received', OdooDomain::Purchasing, 'inventory_cost_layers', $held, 'stock.picking', 'Goods in stock at a cost, before their bill. Odoo books it by itself where stock is valued automatically; no entry is made from here.', currency: '`inventory_cost_layers.currency`', dates: '`received_at`', takenBackBy: 'a return to the supplier'),
            $this->row('purchase.supplier_bill', OdooDomain::Purchasing, 'operational_cost_invoices', $creates, 'account.move', 'One `in_invoice` for each supplier and number of theirs, looked for first and written as a draft. The costs it became are never told beside it, and the estimate before it is no bill.', currency: '`operational_cost_invoices.currency`', dates: '`invoice_date`', takenBackBy: '`purchase.supplier_credit_note`', company: self::COMPANY_OF_THE_BILL),
            $this->row('purchase.supplier_credit_note', OdooDomain::Purchasing, 'operational_cost_invoices', $creates, 'account.move', 'Only a note the supplier sent: one `in_refund`, tied to the bill it corrects.', currency: '`operational_cost_invoices.currency`', dates: '`invoice_date`', takenBackBy: 'the supplier', company: self::COMPANY_OF_THE_BILL),
            $this->row('purchase.supplier_paid', OdooDomain::Purchasing, 'supplier_money', $matches, 'account.payment', 'What was given to a supplier: a top-up, a prepayment or a payment. It is made and written where the money moves. A top-up and what is paid out of it later are one outflow, and the use is no second one.', currency: '`supplier_money.currency`', dates: '`happened_on`', takenBackBy: 'what the supplier gives back'),
            $this->row('purchase.claim_on_supplier', OdooDomain::Purchasing, 'supplier_claims', $held, null, 'What we ask back is no receivable until the supplier says so with a credit note. Whether it is accrued before is a question of the books.', currency: 'of the request', dates: 'the day it was opened', takenBackBy: 'their credit note, or giving it up'),
            $this->row('dropship.request', OdooDomain::Dropship, 'direct_orders', FinancialDecision::TiesToADocument, 'purchase.order', 'The order that the rule of Odoo made from the sale is tied. One is made from here only where the owner set that the shop makes it.', currency: '`direct_orders.currency`', dates: '`sent_at`', takenBackBy: 'cancellation'),
            $this->row('dropship.delivery', OdooDomain::Dropship, 'direct_deliveries', $matches, 'stock.move', 'From the supplier to the customer. The goods never lay on a shelf of ours: no unit, no layer and no value of stock here.', currency: 'of the request', dates: '`happened_at`', takenBackBy: 'a return to the supplier'),
            $this->row('dropship.supplier_cost', OdooDomain::Dropship, 'provider_fulfillments', $held, 'purchase.order', '`provider_cost`: what whoever sends the goods says they cost. It is an estimate until their bill comes, and is then told as `purchase.supplier_bill`, never beside it.', currency: '`provider_fulfillments.currency`', dates: '`shipped_at`', takenBackBy: 'cancellation or return'),
            $this->row('dropship.collected_from_customer', OdooDomain::Dropship, 'direct_collections', $held, null, 'What was collected from the customer stands apart from what we owe the supplier. Whether the two may be set off is a question of the contract and the books.', currency: '`direct_collections.currency`', dates: '`happened_on`', takenBackBy: 'the refund of the customer'),
            $this->row('dropship.mediated_sale', OdooDomain::Dropship, 'supply_sources', $held, null, 'The shop only mediates: which document its commission needs, and to whom, is for the tax adviser to say. No purchase is ever written.', currency: 'of the sale', dates: 'the day of the sale', takenBackBy: 'a return'),
        ];
    }

    private function row(string $code, OdooDomain $domain, string $source, FinancialDecision $decision, ?string $model, string $why, string $currency, string $dates, string $takenBackBy, string $company = self::COMPANY_OF_THE_SCOPE): EventRow
    {
        return new EventRow(
            code: $code, domain: $domain, source: $source, decision: $decision, odooModel: $model, why: $why, company: $company, currency: $currency, dates: $dates, takenBackBy: $takenBackBy, part: 'purchases',
        );
    }
}
