<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\FinancialDecision as Decision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\EventRow;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;
use App\Services\Odoo\Documents\Register\StatesFactsOfEvents;

/** What a settlement moves, and what is decided about each. */
final class SettlementEvents implements DeclaresFinancialEvents, NamesMoneyPlaces, StatesFactsOfEvents
{
    private const RECEIVED = 'channel.payout_received';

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
            'channel_statements' => ['settlement.fees', 'settlement.held'],
            'channel_statement_lines' => ['channel.sale', 'channel.refund'],
            'channel_payout_parts' => ['settlement.payout'],
            'channel_bank_lines' => [self::RECEIVED, 'settlement.bank_fee'],
            'sales_channel_events' => [self::RECEIVED],
        ];
    }

    public function holdNoMovement(): array
    {
        return [];
    }

    /** @return list<EventRow> */
    private function rows(): array
    {
        $row = static fn (string $code, string $source, Decision $decision, ?string $model, string $dates, string $takenBackBy, string $why): EventRow => new EventRow(
            code: $code, part: 'channels', domain: OdooDomain::Settlements, source: $source, decision: $decision, odooModel: $model, why: $why,
            company: 'the company of the source of the statement', currency: 'of the statement; what the bank shows is in the currency of its account, with the rate and its day kept', dates: $dates, takenBackBy: $takenBackBy,
        );
        $ofTheLine = ['source' => 'channel_statement_lines', 'dates' => 'the day of the line', 'takenBackBy' => 'a line with the other sign in a later statement; a statement taken by mistake is taken back whole'];
        $ofTheBank = ['source' => 'channel_bank_uses', 'dates' => 'the day the bank booked it', 'takenBackBy' => 'the line of the bank that undoes it'];

        return [
            $row(...$ofTheLine, code: 'settlement.fees', decision: Decision::CreatesADocument, model: 'account.move', why: 'A draft bill of the channel, only where it was chosen, and never where the ledger of the costs holds the same fees and posts them (`channel.fee`).'),
            $row(...$ofTheLine, code: 'settlement.fee_tax', decision: Decision::HeldWithAReason, model: 'account.move', why: 'Whether the tax of a fee is claimed back is a decision of tax. Without a tax chosen for it no bill is written.'),
            $row(...$ofTheLine, code: 'settlement.tax_withheld', decision: Decision::HeldWithAReason, model: null, why: 'What the channel paid to the tax office in the name of the shop waits for its accountant.'),
            $row(...$ofTheLine, code: 'settlement.discount', decision: Decision::MatchedOnly, model: null, why: 'A discount changes what is owed and is no fee; who pays it is written beside it.'),
            $row(...$ofTheLine, code: 'settlement.held', decision: Decision::MatchedOnly, model: null, why: 'It is still owed to the shop: no fee and no loss.'),
            $row(...$ofTheLine, code: 'settlement.aside', decision: Decision::HeldWithAReason, model: null, why: 'Nobody has said yet what it is.'),
            $row(code: 'settlement.payout', source: 'channel_payouts', decision: Decision::MatchedOnly, model: null, dates: 'the day it was announced', takenBackBy: 'the payout is ended', why: 'An announcement is a claim and not money.'),
            $row(...$ofTheBank, code: self::RECEIVED, decision: Decision::TiesToADocument, model: 'account.bank.statement.line', why: 'What the bank shows of a payout of a marketplace, a gateway or a carrier. It is no income. Its line is in Odoo already, and a second one is never written, because Odoo books it at once.'),
            $row(...$ofTheBank, code: 'settlement.bank_fee', decision: Decision::HeldWithAReason, model: 'account.move', why: 'It is booked while the line of the bank is reconciled in Odoo. Its account is a choice of the accountant.'),
            $row(...$ofTheBank, code: 'settlement.exchange_difference', decision: Decision::HeldWithAReason, model: 'account.move', why: 'Odoo works out its own when it reconciles. The one here is shown and not written.'),
        ];
    }
}
