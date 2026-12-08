<?php

namespace Tests\Feature\Security;

use App\User as GuardCustomer;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * The two relations a customer's own rows are read through, and the guest id that shares their number (A2-10).
 *
 * `orders.customer_id` and `shipping_addresses.customer_id` hold a GUEST's id as readily as a customer's: a guest keeps the id
 * `guest_users`' own auto-increment counter gave it, and that counter's floor is 1 exactly as the customers' is. Every query of those
 * two tables in this round was taught to ask `is_guest` as well -- but `User::orders()` and `User::addresses()` were plain `hasMany` on
 * the id, on BOTH user models (`App\Models\User` and `App\User`, which is the customer guard's own model in `config/auth.php`). A
 * relation is the shape a future reader reaches for first, so these were the family's last two open doors: `$customer->orders` handed
 * over the purchases of the guest whose id matched, and `$customer->addresses` that guest's address book.
 *
 * Each test puts one row of each kind under ONE id, so a relation that answers by the id alone answers with two rows and a relation
 * that asks the pair answers with one.
 */
class TheCustomerRelationsAreTheirOwnRowsTest extends ApiAddressTestCase
{
    private const THE_CUSTOMERS_ORDER = 400;

    private const THE_GUESTS_ORDER = 500;

    private function anOrderOf(int $id, int $customerId, bool $byAGuest): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => $customerId, 'is_guest' => $byAGuest, 'seller_id' => 1, 'seller_is' => 'admin',
            'payment_status' => 'paid', 'order_status' => 'delivered', 'order_amount' => 400, 'init_order_amount' => 400,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<int> */
    private function orderIdsOf(object $customer): array
    {
        return $customer->orders()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function test_the_orders_relation_leaves_out_the_order_of_the_guest_whose_id_matches(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderOf(id: self::THE_CUSTOMERS_ORDER, customerId: $customer->id, byAGuest: false);
        $this->anOrderOf(id: self::THE_GUESTS_ORDER, customerId: $customer->id, byAGuest: true);

        $this->assertSame(
            [self::THE_CUSTOMERS_ORDER],
            $this->orderIdsOf($customer),
            'the guest sharing this number bought the second order, and it is not this customer\'s history',
        );
    }

    public function test_the_orders_relation_still_carries_every_order_the_customer_placed(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderOf(id: self::THE_CUSTOMERS_ORDER, customerId: $customer->id, byAGuest: false);
        $this->anOrderOf(id: self::THE_CUSTOMERS_ORDER + 1, customerId: $customer->id, byAGuest: false);
        $this->anOrderOf(id: self::THE_GUESTS_ORDER, customerId: $customer->id, byAGuest: true);

        $this->assertSame(
            [self::THE_CUSTOMERS_ORDER, self::THE_CUSTOMERS_ORDER + 1],
            $this->orderIdsOf($customer),
            'narrowing the relation to the customer must not cost them an order of their own',
        );
    }

    public function test_the_orders_relation_of_the_guards_own_user_model_asks_the_same_question(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderOf(id: self::THE_CUSTOMERS_ORDER, customerId: $customer->id, byAGuest: false);
        $this->anOrderOf(id: self::THE_GUESTS_ORDER, customerId: $customer->id, byAGuest: true);

        // `config/auth.php` resolves the `customer` and `api` guards to App\User, so this is the model a signed-in customer IS. The
        // instance is built rather than fetched because that model eager-loads a relation this fixture has no table for; only the
        // relation's own query is under test here.
        $guardCustomer = new GuardCustomer();
        $guardCustomer->id = $customer->id;

        $this->assertSame([self::THE_CUSTOMERS_ORDER], $this->orderIdsOf($guardCustomer));
    }

    public function test_the_addresses_relation_leaves_out_the_address_book_of_the_guest_whose_id_matches(): void
    {
        $customer = $this->makeCustomer();
        $theirs = $this->makeLegacyAddress($customer->id);
        $this->makeLegacyAddress($customer->id, true);

        $this->assertSame(
            [(int) $theirs->id],
            $customer->addresses()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'the guest sharing this number saved the second address, and it is not this customer\'s to see or deliver to',
        );
    }

    public function test_the_addresses_relation_still_carries_every_address_the_customer_saved(): void
    {
        $customer = $this->makeCustomer();
        $first = $this->makeLegacyAddress($customer->id);
        $second = $this->makeLegacyAddress($customer->id, false, ['address_type' => 'office']);
        $this->makeLegacyAddress($customer->id, true);

        $this->assertSame(
            [(int) $first->id, (int) $second->id],
            $customer->addresses()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
    }
}
