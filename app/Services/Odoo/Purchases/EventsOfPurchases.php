<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/** Every financial event of a purchase, with the one place its amount comes from and what keeps it from being written twice. */
class EventsOfPurchases implements DeclaresFinancialEvents
{
    public function kinds(): array
    {
        $creates = FinancialDecision::CreatesADocument;
        $matches = FinancialDecision::MatchedOnly;
        $held = FinancialDecision::HeldWithAReason;

        return [
            $this->kind('purchasing.order', OdooDomain::Purchasing, 'purchase_orders', $creates, 'purchase.order', 'A promise and no entry in the books; the bill is what is booked.'),
            $this->kind('dropship.request', OdooDomain::Dropship, 'direct_orders', FinancialDecision::TiesToADocument, 'purchase.order', 'The order that the rule of Odoo made from the sale is tied; one is made only where the owner set that the shop makes it.'),
            $this->kind('dropship.delivery', OdooDomain::Dropship, 'direct_deliveries', $matches, 'stock.move', 'The goods never lay on a shelf of ours: no unit, no layer and no value of stock here.'),
            $this->kind('purchasing.supplier_bill', OdooDomain::Purchasing, 'operational_cost_invoices', $creates, 'account.move', 'The bill is the document. The costs it became are never told again as entries of their own.'),
            $this->kind('purchasing.supplier_credit_note', OdooDomain::Purchasing, 'operational_cost_invoices', $creates, 'account.move', 'Only a note that the supplier sent, tied to the bill it corrects.'),
            $this->kind('purchasing.cost_after_closing', OdooDomain::Purchasing, 'operational_cost_entries', $matches, null, 'The difference to a closed month in our own report; in Odoo the bill itself carries it on its own day.'),
            $this->kind('purchasing.supplier_claim', OdooDomain::Purchasing, 'supplier_claims', $held, null, 'What we ask back is no receivable until the supplier says so with a credit note. Whether it is accrued is a question of the books.'),
            $this->kind('purchasing.supplier_money', OdooDomain::Purchasing, 'supplier_money', $matches, 'account.payment', 'The payment is made and written where the money moves; a top-up and what is paid out of it are one outflow.'),
            $this->kind('dropship.collection', OdooDomain::Dropship, 'direct_collections', $held, null, 'What was collected from the customer stands apart from what we owe the supplier. Whether the two may be set off is a question of the contract and the books.'),
            $this->kind('dropship.mediated_sale', OdooDomain::Dropship, 'supply_sources', $held, null, 'The shop only mediates: which document its commission needs, and to whom, is for the tax adviser to say. No purchase is ever written.'),
        ];
    }

    private function kind(string $code, OdooDomain $domain, string $source, FinancialDecision $decision, ?string $model, string $why): FinancialEventKind
    {
        return new FinancialEventKind(code: $code, domain: $domain, source: $source, decision: $decision, odooModel: $model, why: $why);
    }
}
