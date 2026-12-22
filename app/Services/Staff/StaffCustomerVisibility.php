<?php

namespace App\Services\Staff;

use App\Models\Admin;
use App\Models\Order;
use App\Models\User;

/**
 * Whether an employee may be shown WHOSE number it is when a number they typed is taken (A2-06, GCC-14c).
 *
 * The refusal itself says nothing about the account, because a seller's screen and a public form read the same one. The platform's own staff
 * serve the customer who is there already, so they are told which account it is -- inside the countries they hold. A customer belongs to no
 * country, one account shops in all six; what ties one to a country is an order of their own placed there ({@see StaffOrderVisibility}). An
 * employee who is held to some countries is therefore shown an account only when it has such an order, and an employee who is held to none is
 * shown every account, as the customer list shows them.
 */
final class StaffCustomerVisibility
{
    public function __construct(private readonly StaffCountryScope $scope)
    {
    }

    /** The account as staff read it -- the name and the row id the customer list opens -- or null when this employee may not be shown it. */
    public function labelOf(int $customerId, ?Admin $employee): ?string
    {
        if ($employee === null || !$this->isWithinTheirCountries(customerId: $customerId, employee: $employee)) {
            return null;
        }

        $customer = User::query()->find($customerId);

        return $customer === null ? null : trim($customer->f_name . ' ' . $customer->l_name . ' (#' . $customerId . ')');
    }

    private function isWithinTheirCountries(int $customerId, Admin $employee): bool
    {
        $countries = $this->scope->countriesOf(admin: $employee);

        if ($countries === null) {
            return true;
        }

        $orders = Order::query()->ownedByCustomer(customerId: $customerId);
        StaffOrderVisibility::constrainOrders(query: $orders, orderIdColumn: 'orders.id', countries: $countries);

        return $orders->exists();
    }
}
