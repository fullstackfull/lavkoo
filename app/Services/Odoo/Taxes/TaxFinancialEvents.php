<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\EventFacts;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;
use App\Services\Odoo\Documents\Register\StatesFactsOfEvents;

/** The events a tax makes. None of them makes a document of its own from here: a tax is a line of the document that carries it. */
class TaxFinancialEvents implements DeclaresFinancialEvents, NamesMoneyPlaces, StatesFactsOfEvents
{
    private const DECISIONS = 'odoo_tax_decisions';

    public function kinds(): array
    {
        return [
            $this->kind('tax.output', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a sale is a line of its invoice. The invoice is made once, by the documents part, with the tax decided here.'),
            $this->kind('tax.output_given_back', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a refund is a line of its credit note, by the treatment of the sale.'),
            new FinancialEventKind(code: 'tax.charged_on_an_order', domain: OdooDomain::Taxes, source: 'order_taxes', decision: FinancialDecision::MatchedOnly, odooModel: null,
                why: 'What the order charged, which stays as it is. It is compared with what the rules say, `tax.output`, and a difference is for a person. An order with none recorded is an order whose tax is not known here, not one without tax.'),
            $this->kind('tax.input', FinancialDecision::TiesToADocument, 'account.move.line', 'The tax of a purchase is a line of the supplier bill, with the part that may be taken back told apart.'),
            $this->kind('tax.reverse_charge', FinancialDecision::TiesToADocument, 'account.move.line', 'Owed and taken back on the same bill by the tax of Odoo; it adds nothing to what the supplier is paid.'),
            $this->kind('tax.collected_by_platform', FinancialDecision::MatchedOnly, null, 'The marketplace owes it. It is compared with the settlement and enters no account of ours.'),
            $this->kind('tax.owed_by_a_seller', FinancialDecision::MatchedOnly, null, 'A seller of ours owes it. It is passed on with what the seller is paid and is no tax of the company.'),
            $this->kind('tax.import', FinancialDecision::HeldWithAReason, null, 'Duty and tax at the border come with the bill of the carrier or the customs. Until that bill is there, the amount is an estimate.'),
            $this->kind('tax.withheld', FinancialDecision::HeldWithAReason, null, 'What is kept back from a payment abroad is owed to the authority. Its account and its certificate are for the accountant to settle first.'),
            $this->kind('tax.period', FinancialDecision::HeldWithAReason, null, 'Closing a tax period, paying it and the tax on profit stay with the accountant. Only their data is given.'),
        ];
    }

    public function facts(): array
    {
        $own = static fn (string $dates, string $takenBackBy): EventFacts => new EventFacts(part: 'taxes', company: 'the company that was asked about', currency: 'of the document', dates: $dates, takenBackBy: $takenBackBy);
        $byTheSale = 'a correction of its own, by the rule and the rate of the original';

        return [
            'tax.output' => $own('the day the company chose: of the order or of its delivery', $byTheSale),
            'tax.output_given_back' => $own('the day it was given back', 'nothing: what is given back is not taken again'),
            'tax.charged_on_an_order' => new EventFacts(part: 'taxes', company: 'the company of the order', currency: 'as the order, at the rate kept with its tax', dates: 'the day of the order', takenBackBy: '`tax.output_given_back`'),
            'tax.input' => $own('the tax day of the bill', $byTheSale),
            'tax.reverse_charge' => $own('the tax day of the bill', $byTheSale),
            'tax.collected_by_platform' => $own('as the sale', $byTheSale),
            'tax.owed_by_a_seller' => $own('as the sale', $byTheSale),
            'tax.import' => $own('the day of the customs paper', $byTheSale),
            'tax.withheld' => $own('the day of the payment', $byTheSale),
            'tax.period' => $own('the period of the registration', 'a later period, by the accountant'),
        ];
    }

    public function recordsBesideTheSource(): array
    {
        return [];
    }

    public function holdNoMovement(): array
    {
        return ['odoo_tax_rules' => 'A rule. What it came to stands in `odoo_tax_decisions`.'];
    }

    private function kind(string $code, FinancialDecision $decision, ?string $model, string $why): FinancialEventKind
    {
        return new FinancialEventKind(code: $code, domain: OdooDomain::Taxes, source: self::DECISIONS, decision: $decision, odooModel: $model, why: $why);
    }
}
