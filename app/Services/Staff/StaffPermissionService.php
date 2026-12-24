<?php

namespace App\Services\Staff;

/**
 * The permissions of an employee's SCOPE that a role may hold (G1-11), listed in the role form the way every other module permission is.
 *
 * The platform narrows an employee to the countries they were assigned, which is right for the work of one market. It is wrong for one
 * job: somebody has to reconcile the money of the whole platform. Before this the only way to give a person that reach was the master
 * role, which can do everything — so the platform's answer to "we need a finance reader" was to make them an administrator.
 *
 * One key, granted by nobody until an operator grants it, lifting the country narrowing for CUSTOMER TRANSACTIONS and nothing else.
 */
final class StaffPermissionService
{
    /** Reads wallet, loyalty, order and refund transactions of every country; orders, products and everything else stay narrowed. */
    public const TRANSACTIONS_EVERY_COUNTRY = StaffEveryCountryTransactions::CAPABILITY;

    /** @return array<string, string> the permissions a role may hold, each with the translation key of its label in the role form */
    public static function all(): array
    {
        return [
            self::TRANSACTIONS_EVERY_COUNTRY => 'staff_permission_transactions_every_country',
        ];
    }

    /** A permission that lifts the country narrowing belongs to no country, so every country of the employee has to hold it (g:254). */
    public static function can(string $permission): bool
    {
        return app(StaffModuleAccess::class)->everywhere(admin: auth('admin')->user(), permissions: [$permission]);
    }
}
