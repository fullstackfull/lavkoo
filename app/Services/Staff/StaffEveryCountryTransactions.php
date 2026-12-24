<?php

namespace App\Services\Staff;

use Illuminate\Container\Attributes\Singleton;

/**
 * The named permission that lets a role — finance is the case the requirement names — read customer TRANSACTIONS of every country, while
 * the rest of that employee's panel stays narrowed to their own markets (G1-11).
 *
 * The platform narrows an employee to the countries they were assigned ({@see StaffCountryScope}), which is right for orders, refunds,
 * products and everything an employee of one market works on. It is wrong for one job: somebody has to reconcile the money of the whole
 * platform. Before this there was no way to say so — the choice was an employee restricted to their markets, who cannot reconcile, or the
 * master admin, who can do everything. So a platform that wanted a finance reader gave them the master role, which is the opposite of what
 * a scope is for.
 *
 * This is one capability key, `staff_transactions_every_country`, held by a ROLE in the role form's module list exactly as every other
 * module permission is (`admin_roles.module_access`, read by `StaffModuleAccess` as `Helpers::module_permission_check()` reads it). It
 * lifts the country narrowing for the four TRANSACTION subjects and for nothing else:
 *
 *  - `wallet_transactions`, `loyalty_point_transactions` — a customer's own money and points;
 *  - `order_transactions`, `refund_transactions` — the money of an order and of a refund.
 *
 * An order, a refund, a return, a product, a payout or a fulfillment is NOT lifted: the employee still sees their own markets' rows there.
 * So the capability answers the requirement's own sentence — "see customer transactions of every country" — and nothing wider. It cannot
 * grant what the scope does not already govern, it cannot write anything, and it is read only while the scope switch is on: with scopes
 * off nobody is narrowed and there is nothing to lift.
 *
 * **It ships held by nobody.** It is a key in a role's list, so an existing role has it only once an operator adds it, and the default
 * roles of an installation carry it nowhere. A master admin is unaffected: they were never narrowed.
 *
 * It is about EVERY country, so an employee whose countries name roles of their own (g:254) has it only when the role of each of them holds
 * it: a role kept from the money of Kuwait must not read it because the role of Riyadh may read everybody's.
 */
#[Singleton]
final class StaffEveryCountryTransactions
{
    /** The capability key, as it appears in a role's `module_access` list. */
    public const CAPABILITY = 'staff_transactions_every_country';

    /**
     * The scope subjects this capability lifts. Deliberately the four transaction subjects and no others: the requirement says customer
     * transactions, and an employee who may read every market's money has not been told they may read every market's orders.
     */
    public const LIFTED_SUBJECTS = [
        StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS,
        StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS,
        StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS,
        StaffCountryScope::SUBJECT_REFUND_TRANSACTIONS,
    ];

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    /** Whether this subject is one the capability can lift at all. */
    public function lifts(string $subject): bool
    {
        return in_array($subject, self::LIFTED_SUBJECTS, true);
    }

    /**
     * Whether this employee reads the transactions of every country.
     *
     * False for an employee with no role, a role that is switched off, a role without the key, and every subject that is not one of the
     * four. True for the master admin, who is not narrowed in the first place, so that a caller asking "is this reader unrestricted here"
     * gets one answer and not two.
     *
     * `mixed` on purpose: the `admin` guard hands over whatever model is configured for it, and a wrong type here would be a TypeError on a
     * money screen rather than a refusal.
     */
    public function granted(mixed $admin, string $subject): bool
    {
        return $this->lifts($subject) && $this->access->everywhere(admin: $admin, permissions: [self::CAPABILITY]);
    }
}
