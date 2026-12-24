<?php

namespace Tests\Unit\Architecture;

use App\Services\Fulfillment\Readiness\Staging\PersonalColumns;
use Tests\Support\ColumnsTheRepositoryNames;
use Tests\TestCase;

/**
 * A copy of the shop's database is worked on by people who may not see its customers (`m:29`, `m:491`). So each column that looks like a
 * person's or a secret is emptied by the sanitization plan, or is named with the reason it stays; a new one is neither until its author says.
 */
class EveryPersonalColumnOfACopyIsAnsweredForTest extends TestCase
{
    /** What the shop owes and is owed. The copy is reconciled, so nothing of these is changed. */
    private const NEVER_TOUCHED = [
        'wallet_transactions', 'customer_wallets', 'customer_wallet_histories', 'loyalty_point_transactions', 'customer_market_wallet_accounts', 'customer_market_loyalty_accounts',
        'seller_wallets', 'seller_wallet_histories', 'vendor_ledger_entries', 'vendor_settlements', 'admin_wallets', 'admin_wallet_histories', 'deliveryman_wallets', 'deliveryman_balances', 'delivery_man_transactions',
        'order_transactions', 'transactions', 'refund_transactions', 'order_payment_shares', 'order_payment_returns', 'legal_entity_invoice_numbers', 'legal_entity_credit_notes', 'platform_admin_audit_logs',
    ];

    public function test_every_column_that_looks_like_a_persons_is_emptied_or_explained(): void
    {
        $columns = ColumnsTheRepositoryNames::byTable();
        $this->assertGreaterThan(250, count($columns), 'the reader finds no tables any more');

        $unanswered = [];
        foreach ($columns as $table => $names) {
            foreach (PersonalColumns::unanswered($table, $names) as $column) {
                $unanswered[] = "{$table}.{$column}";
            }
        }

        $this->assertSame([], $unanswered, 'Empty each of these in PersonalDataScrub, or name it in PersonalColumns under the reason it stays.');
    }

    public function test_no_reason_is_kept_for_a_column_that_is_gone_or_emptied(): void
    {
        $columns = ColumnsTheRepositoryNames::byTable();
        $emptied = PersonalColumns::emptiedByThePlan();

        foreach (PersonalColumns::staying() as $table => $names) {
            $this->assertSame([], array_values(array_diff($names, $columns[$table] ?? [])), "{$table} has no such column");
            if ($table !== 'seller_webhooks' && $table !== 'zender_settings') {
                $this->assertSame([], array_values(array_intersect($names, $emptied[$table] ?? [])), "{$table}: emptied, so there is nothing to explain");
            }
        }
    }

    public function test_the_plan_never_changes_what_the_shop_owes_or_is_owed(): void
    {
        $this->assertSame([], array_values(array_intersect(self::NEVER_TOUCHED, array_keys(PersonalColumns::emptiedByThePlan()))));
        $this->assertSame(
            [],
            preg_grep('/balance|amount|credit|debit|loyalty_point|total|price|currency/', array_merge(...array_values(PersonalColumns::emptiedByThePlan()))),
        );
    }
}
