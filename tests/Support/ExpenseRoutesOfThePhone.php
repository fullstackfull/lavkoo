<?php

namespace Tests\Support;

/**
 * The expenses of the management app, DECLARED beside {@see DailyManagementRoutes}: what the owner asked for with the books of Odoo, one line to a route
 * and in the order of the route file. While the switch of the phone is off none of them is there. What each does, for whom, and what it writes down is
 * held by \Tests\Feature\PlatformAdmin\ExpensesFromThePhoneTest.
 */
final class ExpenseRoutesOfThePhone
{
    /** @var array<string, string> what only reads, to the capability it is behind */
    public const READS = [
        'platform_admin.expenses.desk' => 'expenses',
        'platform_admin.expenses.view' => 'expenses',
        'platform_admin.expenses.one' => 'expenses',
        'platform_admin.expenses.paper' => 'expenses',
    ];

    /** @var array<string, string> what changes something, in the order of the route file */
    public const ACTS = [
        'platform_admin.expenses.write' => 'expense_entry',
        'platform_admin.expenses.papers' => 'expense_entry',
        'platform_admin.expenses.submit' => 'expense_entry',
        'platform_admin.expenses.decide' => 'expense_approval',
        'platform_admin.expenses.pay' => 'expense_payments',
    ];

    public const WEIGHTY = ['platform_admin.expenses.decide', 'platform_admin.expenses.pay'];

    private function __construct()
    {
    }
}
