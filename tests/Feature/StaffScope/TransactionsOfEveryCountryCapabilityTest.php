<?php

namespace Tests\Feature\StaffScope;

use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffEveryCountryTransactions;
use App\Services\Staff\StaffPermissionService;
use Tests\TestCase;

/**
 * The small check of the named permission that lets a finance role read customer transactions of every country (G1-11) — code-completion
 * phase, so it covers only what a half-built scope permission must not get wrong. Full proof is the verification phase's.
 */
class TransactionsOfEveryCountryCapabilityTest extends TestCase
{
    public function test_it_lifts_the_four_transaction_subjects_and_nothing_else(): void
    {
        $capability = app(StaffEveryCountryTransactions::class);

        foreach ([StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS, StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS, StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS, StaffCountryScope::SUBJECT_REFUND_TRANSACTIONS] as $subject) {
            $this->assertTrue($capability->lifts($subject), $subject . ' is a customer transaction and this permission is about those');
        }

        foreach ([StaffCountryScope::SUBJECT_ORDERS, StaffCountryScope::SUBJECT_REFUNDS, StaffCountryScope::SUBJECT_ORDER_LINES, StaffCountryScope::SUBJECT_RETURNS, StaffCountryScope::SUBJECT_PAYOUTS, StaffCountryScope::SUBJECT_FULFILLMENTS] as $subject) {
            $this->assertFalse(
                $capability->lifts($subject),
                $subject . ' is not a customer transaction: an employee told they may read every market\'s money has not been told they may read every market\'s ' . $subject,
            );
        }
    }

    public function test_it_is_held_by_nobody_until_a_role_is_given_it(): void
    {
        $capability = app(StaffEveryCountryTransactions::class);

        $this->assertFalse($capability->granted(admin: null, subject: StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS), 'no employee at all is not an employee who may read everything');
        $this->assertFalse(
            $capability->granted(admin: (object) ['admin_role_id' => 5, 'role' => (object) ['status' => 1, 'module_access' => json_encode(['orders', 'products'])]], subject: StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS),
            'a role that does not list the key holds it',
        );
        $this->assertFalse(
            $capability->granted(admin: (object) ['admin_role_id' => 5, 'role' => (object) ['status' => 0, 'module_access' => json_encode([StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY])]], subject: StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS),
            'a switched-off role still carries its permissions',
        );
    }

    public function test_a_role_that_holds_it_reads_transactions_of_every_country_and_the_master_admin_is_unaffected(): void
    {
        $capability = app(StaffEveryCountryTransactions::class);
        $finance = (object) ['admin_role_id' => 21, 'role' => (object) ['status' => 1, 'module_access' => json_encode([StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY])]];

        $this->assertTrue($capability->granted(admin: $finance, subject: StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS));
        $this->assertFalse($capability->granted(admin: $finance, subject: StaffCountryScope::SUBJECT_ORDERS), 'holding it widened a subject it does not lift');

        $capability->forget();
        $this->assertTrue(
            $capability->granted(admin: (object) ['admin_role_id' => 1], subject: StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS),
            'the master admin, who is not narrowed at all, must get one answer here and not two',
        );
    }

    public function test_the_role_form_offers_it_with_a_label(): void
    {
        $offered = StaffPermissionService::all();

        $this->assertArrayHasKey(StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY, $offered, 'a permission nothing offers cannot be granted');
        $this->assertSame('staff_permission_transactions_every_country', $offered[StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY]);
    }
}
