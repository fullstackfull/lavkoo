<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\EventRow;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;
use App\Services\Odoo\Documents\Register\StatesFactsOfEvents;

/** What the parcels of shipping companies, and the statements of these companies, are for Odoo. */
final class EventsOfCarriers implements DeclaresFinancialEvents, NamesMoneyPlaces, StatesFactsOfEvents
{
    private const HANDED_OVER = 'carrier.cash_handed_over';

    private const COLLECTED = 'carrier.cash_collected';

    /** The running costs tell it; told from here too it would be a second cost. */
    private const COST = 'expense.cost_of_an_order';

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
            'carrier_transfer_parts' => [self::HANDED_OVER],
            'courier_cash_statements' => [self::HANDED_OVER],
            'courier_cash_lines' => [self::HANDED_OVER],
            'carrier_statement_lines' => [self::COLLECTED, self::HANDED_OVER, self::COST],
            'direct_file_rows' => [self::COLLECTED, self::HANDED_OVER],
            'entrusted_money_lines' => [self::COLLECTED, self::HANDED_OVER],
            'entrusted_errands' => [self::COLLECTED],
            ...array_fill_keys(['oto_parcels', 'carrier_parcels', 'direct_parcels', 'entrusted_parcels'], [self::COST]),
        ];
    }

    public function holdNoMovement(): array
    {
        return [
            ...array_fill_keys(['oto_parcel_units', 'carrier_parcel_units', 'direct_parcel_units', 'entrusted_parcel_units'], 'What the units in a parcel were sold for, for its papers. The sale stands in the order.'),
            'carrier_account_roads' => 'The most cash a company may be asked to collect on a road. A limit.',
            'packing_units' => 'What a packed unit weighs. No money.',
        ];
    }

    /** @return list<EventRow> */
    private function rows(): array
    {
        return [
            new EventRow(code: self::COLLECTED, part: 'shipping', domain: OdooDomain::Settlements, source: 'carrier_money_lines', decision: FinancialDecision::MatchedOnly, odooModel: null,
                why: 'What a company says it took at the doors. Each order was paid by `payment.cash_on_delivery` already, and the company holds the cash until it hands it over. The fees in the same lines are costs and go by `expense.cost_of_an_order`.',
                company: 'the company of the country of the account', currency: 'of the line', dates: 'the day the company names', takenBackBy: 'the statement is taken back'),
            new EventRow(code: self::HANDED_OVER, part: 'shipping', domain: OdooDomain::Settlements, source: 'carrier_cash_movements', decision: FinancialDecision::TiesToADocument, odooModel: 'account.bank.statement.line',
                why: 'Cash a company collected at the doors and paid over, less what it kept. It empties the clearing account of the company and is no income. Its line of the bank is in Odoo already, and a second one is never written. The sheet of a courier without a connection is the same event from another paper.',
                company: 'the company of the country of the account; of a sheet, the companies of the orders in it', currency: 'of the transfer', dates: 'the day the bank booked it', takenBackBy: 'the line of the bank that undoes it, or a corrected statement'),
        ];
    }
}
