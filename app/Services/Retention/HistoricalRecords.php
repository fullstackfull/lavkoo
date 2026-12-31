<?php

namespace App\Services\Retention;

use App\Services\Platform\Policy;
use App\Services\Storefront\StorefrontCountry;

/**
 * How long each country keeps each kind of its historical records, and the tables they are in (R-105; the owner's decision 7 of 2026-12-24).
 *
 * The periods are recorded in the operating rules, for one country and one kind at a time, because a trading record and a customer's complaint are kept as long
 * as the law of a country asks and six laws do not agree. **A country that has recorded no period keeps the kind without end**, which is what every country does
 * until somebody who has read its law writes a number there.
 *
 * **Recording a period removes nothing.** No job removes a row of these tables by its age. What a period does is allow: whatever is ever asked to remove one has
 * to ask here first, and the one command that can, which cuts the oldest lines of the platform's audit trail when an operator runs it, does.
 *
 * The legal texts and their acceptances have rules of their own, which no number changes: {@see LegalRecordRetention}.
 */
final class HistoricalRecords
{
    public const AUDIT_TRAIL = 'audit_trail';

    public const LEDGERS = 'ledgers';

    public const STOCK_MOVEMENTS = 'stock_movements';

    public const ORDERS = 'orders';

    /** @var array<string, array{period: string, tables: list<string>}> each kind, the operating rule its periods are recorded in, and where its rows are */
    private const KINDS = [
        self::AUDIT_TRAIL => [
            'period' => 'records_kept_days_audit_trail',
            'tables' => [
                'audit_logs', 'platform_admin_audit_logs', 'platform_admin_audit_checkpoints', 'platform_admin_audit_tail', 'approval_requests', 'approval_decisions',
            ],
        ],
        self::LEDGERS => [
            'period' => 'records_kept_days_ledgers',
            'tables' => [
                'wallet_transactions', 'loyalty_point_transactions', 'vendor_ledger_entries', 'order_transactions', 'refund_transactions', 'transactions',
                'delivery_man_transactions', 'vendor_settlements', 'vendor_payout_requests', 'withdraw_requests', 'legal_entity_invoice_numbers', 'legal_entity_credit_notes',
                'profile_commission_rules', 'profile_commission_lines', 'profile_commission_movements', 'profile_ledger_entries', 'profile_statements',
            ],
        ],
        self::STOCK_MOVEMENTS => [
            'period' => 'records_kept_days_stock_movements',
            'tables' => ['stock_movements', 'inventory_cost_layers', 'inventory_cost_consumptions'],
        ],
        self::ORDERS => [
            'period' => 'records_kept_days_orders',
            'tables' => ['orders', 'order_details', 'order_status_histories', 'order_edit_histories', 'order_taxes', 'refund_requests', 'refund_statuses'],
        ],
    ];

    public function __construct(private readonly Policy $operatingRules)
    {
    }

    /** @return list<string> the tables of every kind */
    public static function tables(): array
    {
        return array_merge(...array_column(self::KINDS, 'tables'));
    }

    /** How old a record of this kind has to be before no country keeps it any more, or null while one of them keeps it without end. */
    public function daysEveryCountryKeeps(string $kind): ?int
    {
        return $this->countriesThatKeepWithoutEnd($kind) === [] ? max($this->periodsOf($kind)) : null;
    }

    /** @return list<string> */
    public function countriesThatKeepWithoutEnd(string $kind): array
    {
        return array_values(array_diff(StorefrontCountry::served(), array_keys($this->periodsOf($kind))));
    }

    /** @return array<string, int> the days of each country that has recorded a period */
    private function periodsOf(string $kind): array
    {
        return $this->operatingRules->get(self::KINDS[$kind]['period']);
    }
}
