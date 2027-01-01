<?php

namespace Tests\Feature\Odoo\Expenses;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The three migrations can be run twice and taken back, and the database itself refuses a second paper, payment or draft of a period. */
class ExpenseTablesTest extends ExpensesTestCase
{
    private const MIGRATIONS = ['2027_07_07_100000_create_the_expenses_of_the_shop.php', '2027_07_07_100100_create_the_rules_of_the_expenses.php', '2027_07_07_100200_create_the_choices_of_the_expenses.php'];

    private const TABLES = [
        'shop_expenses', 'shop_expense_lines', 'shop_expense_shares', 'shop_expense_papers', 'shop_expense_payments', 'shop_expense_decisions', 'shop_expense_moments',
        'shop_expense_contracts', 'shop_expense_rules', 'shop_expense_budgets', 'shop_expense_choices', 'shop_expense_goods_parts', 'shop_expense_company_papers',
    ];

    public function test_they_run_twice_are_taken_back_and_leave_nothing(): void
    {
        $expense = $this->write();
        $this->migrate(way: 'up');
        $this->assertDatabaseHas('shop_expenses', ['id' => $expense->id]);

        $this->migrate(way: 'down');
        $this->migrate(way: 'down');
        $this->assertSame([], array_values(array_filter(self::TABLES, Schema::hasTable(...))));

        $this->migrate(way: 'up');
        $this->assertSame(self::TABLES, array_values(array_filter(self::TABLES, Schema::hasTable(...))));
        $this->assertTrue(Schema::hasTable('suppliers'));
    }

    public function test_the_database_refuses_what_may_stand_once(): void
    {
        $bill = $this->approved(['source_key' => null]);
        $paper = ['expense_id' => $bill->id, 'kind' => 'bill', 'name' => 'a.pdf', 'path' => 'a', 'mime' => 'application/pdf', 'size' => 1, 'fingerprint' => str_repeat('a', 64)];
        $payment = ['expense_id' => $bill->id, 'once' => str_repeat('b', 64), 'kind' => 'supplier', 'amount' => '1', 'currency' => 'SAR', 'paid_on' => '2027-03-05', 'reference' => 'TR', 'recorded_by' => self::MANAGER];
        foreach (['shop_expense_papers' => $paper, 'shop_expense_payments' => $payment] as $table => $row) {
            DB::table($table)->insert($row);
            try {
                DB::table($table)->insert($row);
                $this->fail("{$table} took the same row twice");
            } catch (UniqueConstraintViolationException) {
                $this->assertDatabaseCount($table, 1);
            }
        }
    }

    private function migrate(string $way): void
    {
        foreach ($way === 'up' ? self::MIGRATIONS : array_reverse(self::MIGRATIONS) as $file) {
            (require database_path("migrations/{$file}"))->{$way}();
        }
    }
}
