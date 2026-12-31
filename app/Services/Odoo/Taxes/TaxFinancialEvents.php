<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/** The events a tax makes. None of them makes a document of its own from here: a tax is a line of the document that carries it. */
class TaxFinancialEvents implements DeclaresFinancialEvents
{
    private const DECISIONS = 'odoo_tax_decisions';

    public function kinds(): array
    {
        return [
            $this->kind('tax.output', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a sale is a line of its invoice. The invoice is made once, by the documents part, with the tax decided here.'),
            $this->kind('tax.output_given_back', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a refund is a line of its credit note, by the treatment of the sale.'),
            $this->kind('tax.input', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a purchase is a line of the supplier bill, with the part that may be taken back told apart.'),
            $this->kind('tax.reverse_charge', FinancialDecision::TiesToADocument, 'account.move.line', 'Owed and taken back on the same bill by the tax of Odoo; it adds nothing to what the supplier is paid.'),
            $this->kind('tax.collected_by_platform', FinancialDecision::MatchedOnly, null, 'The marketplace owes it. It is compared with the settlement and enters no account of ours.'),
            $this->kind('tax.import', FinancialDecision::HeldWithAReason, null, 'Duty and tax at the border come with the bill of the carrier or the customs. Until that bill is there, the amount is an estimate.'),
            $this->kind('tax.withheld', FinancialDecision::HeldWithAReason, null, 'What is kept back from a payment abroad is owed to the authority. Its account and its certificate are for the accountant to settle first.'),
            $this->kind('tax.period', FinancialDecision::HeldWithAReason, null, 'Closing a tax period, paying it and the tax on profit stay with the accountant. Only their data is given.'),
        ];
    }

    private function kind(string $code, FinancialDecision $decision, ?string $model, string $why): FinancialEventKind
    {
        return new FinancialEventKind(code: $code, domain: OdooDomain::Taxes, source: self::DECISIONS, decision: $decision, odooModel: $model, why: $why);
    }
}
