<?php

namespace App\Services\Payments\Settlements\Odoo;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/**
 * What the settlement of a payment moves, and what is decided about each. None of them writes a document: the payment is entered by the part "Documents", the
 * bill of the fees by the costs or the general settlements, and the line of the bank stands in Odoo already.
 */
final class SettlementOfPaymentEvents implements DeclaresFinancialEvents
{
    public function kinds(): array
    {
        $kind = static fn (string $code, string $source, FinancialDecision $decision, ?string $model, string $why): FinancialEventKind => new FinancialEventKind(
            code: 'gateway_settlement.' . $code, domain: OdooDomain::Settlements, source: $source, decision: $decision, odooModel: $model, why: $why,
        );

        return [
            $kind('expected', 'payment_settlement_items', FinancialDecision::MatchedOnly, null, 'What a payment should bring is an estimate and books nothing. The payment itself is entered once, by the event of the payment.'),
            $kind('fee', 'payment_settlement_ties', FinancialDecision::TiesToADocument, 'account.move', 'The real fee takes the place of the estimate in the running costs, in the same slot. Those entries, or the bill of the general settlements where it was chosen, tell it; this part does not.'),
            $kind('fee_tax', 'payment_settlement_ties', FinancialDecision::HeldWithAReason, 'account.move', 'Whether the tax of a fee is claimed back is a decision of tax.'),
            $kind('held', 'payment_settlement_ties', FinancialDecision::MatchedOnly, null, 'Held money is still owed to the shop: no fee, no loss, and no sale when it is released.'),
            $kind('share_of_a_transfer', 'payment_settlement_shares', FinancialDecision::MatchedOnly, null, 'How much of a transfer was for one payment. The transfer is booked once, from the line of the bank.'),
            $kind('difference', 'payment_settlement_differences', FinancialDecision::HeldWithAReason, null, 'A difference is shown until there is evidence or two people agreed why. No entry is made to balance it.'),
        ];
    }
}
