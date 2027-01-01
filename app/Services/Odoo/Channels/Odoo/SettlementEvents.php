<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;

/** What a settlement moves, and what is decided about each. */
final class SettlementEvents implements DeclaresFinancialEvents
{
    public function kinds(): array
    {
        $kind = static fn (string $code, string $source, FinancialDecision $decision, ?string $model, string $why): FinancialEventKind => new FinancialEventKind(
            code: 'settlement.' . $code, domain: OdooDomain::Settlements, source: $source, decision: $decision, odooModel: $model, why: $why,
        );

        return [
            $kind('sale', 'orders', FinancialDecision::MatchedOnly, 'sale.order', 'The order is the one source of the sale. The statement only says that the channel saw it too.'),
            $kind('refund', 'refund_requests', FinancialDecision::MatchedOnly, 'account.move', 'The refund here is its one source.'),
            $kind('discount', 'channel_statement_lines', FinancialDecision::MatchedOnly, null, 'A discount changes what is owed and is no fee; who pays it is written beside it.'),
            $kind('fees', 'channel_statement_lines', FinancialDecision::CreatesADocument, 'account.move', 'A draft bill of the channel, only where it was chosen, and never where the ledger of the costs holds the same fees and posts them.'),
            $kind('fee_tax', 'channel_statement_lines', FinancialDecision::HeldWithAReason, 'account.move', 'Whether the tax of a fee is claimed back is a decision of tax. Without a tax chosen for it no bill is written.'),
            $kind('tax_withheld', 'channel_statement_lines', FinancialDecision::HeldWithAReason, null, 'What the channel paid to the tax office in the name of the shop waits for its accountant.'),
            $kind('held', 'channel_statement_lines', FinancialDecision::MatchedOnly, null, 'It is still owed to the shop: no fee and no loss.'),
            $kind('payout', 'channel_payouts', FinancialDecision::MatchedOnly, null, 'An announcement is a claim and not money.'),
            $kind('arrived', 'channel_bank_uses', FinancialDecision::TiesToADocument, 'account.bank.statement.line', 'The line of the bank is in Odoo already. A second one is never written, because Odoo books it at once.'),
            $kind('bank_fee', 'channel_bank_uses', FinancialDecision::HeldWithAReason, 'account.move', 'It is booked while the bank line is reconciled in Odoo. Its account is a choice of the accountant.'),
            $kind('exchange_difference', 'channel_bank_uses', FinancialDecision::HeldWithAReason, 'account.move', 'Odoo works out its own when it reconciles. The one here is shown and not written.'),
            $kind('aside', 'channel_statement_lines', FinancialDecision::HeldWithAReason, null, 'Nobody has said yet what it is.'),
        ];
    }
}
