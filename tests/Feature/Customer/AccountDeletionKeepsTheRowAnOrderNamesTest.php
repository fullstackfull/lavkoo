<?php

namespace Tests\Feature\Customer;

use Illuminate\Support\Facades\DB;

/**
 * E-08's last clause: closing an account leaves no ORDER naming a row that is gone.
 *
 * `orders.customer_id` carries no foreign key and nothing re-parents an order, so until now a customer who had never moved wallet money
 * or loyalty points was removed outright and every finished order they placed went on naming an id nobody could resolve. An ongoing order
 * already refuses the deletion at both of the customer's own routes, so the orders this is about are the finished ones -- delivered,
 * canceled, returned, failed -- which are also the ones a store is most likely to be asked about afterwards.
 *
 * Keeping the row is a RETENTION decision, not an engineering one, so it is behind `gcc.account_deletion.keep_the_row_an_order_names`
 * and that switch ships off. The first group below is the platform exactly as it stands with the switch off, including the removal this
 * change must not alter; the second is what the owner gets when they turn it on; the third is the boundary the question is asked at --
 * a guest's order, another customer's order, and money history that decides the answer on its own either way.
 */
class AccountDeletionKeepsTheRowAnOrderNamesTest extends CustomerLedgerTestCase
{
    private const ON = ['gcc.account_deletion.keep_the_row_an_order_names' => true];

    public function test_the_switch_ships_off(): void
    {
        $this->assertFalse(
            (bool) config('gcc.account_deletion.keep_the_row_an_order_names'),
            'a live store must not begin keeping rows it has never kept until the owner says so',
        );
    }

    public function test_with_the_switch_off_the_api_removes_an_account_whose_only_history_is_an_order(): void
    {
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
        $this->assertSame(1, $this->ordersOf($customer->id), 'the order itself was never the thing at risk: it survives, naming nobody');
    }

    public function test_with_the_switch_off_the_website_removes_such_an_account_too(): void
    {
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheWebsite($customer)->assertRedirect(route('home'));

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_with_the_switch_off_the_admin_panel_removes_such_an_account_too(): void
    {
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheAdminPanel($customer);

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_with_the_switch_on_the_api_keeps_the_row_the_order_names(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();
        $orderId = $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheApi($customer)->assertOk()->assertJson(['message' => 'Your account deleted successfully']);

        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
        $this->assertSame(
            $customer->id,
            (int) DB::table('orders')->where('id', $orderId)->value('customer_id'),
            'the order goes on naming the customer it was placed by, and that row is really there',
        );
    }

    public function test_with_the_switch_on_the_website_keeps_the_row_the_order_names(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheWebsite($customer)->assertRedirect(route('home'));

        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_with_the_switch_on_the_admin_panel_keeps_the_row_the_order_names(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheAdminPanel($customer);

        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_with_the_switch_on_the_kept_row_carries_none_of_the_customers_details(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer(['f_name' => 'Sara', 'l_name' => 'Al-Harbi', 'email' => 'sara@example.com', 'phone' => '+966500000001']);
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheApi($customer)->assertOk();

        $closed = DB::table('users')->where('id', $customer->id)->first();
        $this->assertSame('deleted', $closed->f_name);
        $this->assertSame('deleted', $closed->l_name);
        $this->assertSame('deleted-' . $customer->id . '@deleted.invalid', $closed->email);
        $this->assertSame('deleted-' . $customer->id, $closed->phone);
        $this->assertSame(0, (int) $closed->is_active, 'keeping the row for the order is not keeping the account usable');
    }

    public function test_with_the_switch_on_an_account_with_no_order_and_no_money_is_still_removed(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_with_the_switch_on_a_guests_order_is_not_this_customers_history(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();
        $this->aFinishedOrderOf($customer->id, isGuest: true);

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(
            ['users' => 0, 'wallet' => 0, 'loyalty' => 0],
            $this->moneyRowsOf($customer->id),
            'a guest order keeps the guest id in customer_id, so matching on that column alone would keep a row for somebody else\'s history',
        );
    }

    public function test_with_the_switch_on_another_customers_order_is_not_this_customers_history(): void
    {
        config(self::ON);
        $customer = $this->makeCustomer();
        $neighbour = $this->makeCustomer(['email' => 'neighbour@example.com', 'phone' => '+966500000002']);
        $this->aFinishedOrderOf($neighbour->id);

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($neighbour->id), 'the neighbour is untouched, order and all');
    }

    public function test_with_the_switch_off_money_history_keeps_the_row_on_its_own_as_it_already_did(): void
    {
        $customer = $this->makeCustomerWithMoneyHistory();
        $this->aFinishedOrderOf($customer->id);

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(
            ['users' => 1, 'wallet' => 2, 'loyalty' => 2],
            $this->moneyRowsOf($customer->id),
            'the switch decides nothing for an account that has moved money: that row was already kept',
        );
    }

    public function test_an_ongoing_order_refuses_the_deletion_whichever_way_the_switch_is_set(): void
    {
        $customer = $this->makeCustomer();
        DB::table('orders')->insert(['customer_id' => $customer->id, 'is_guest' => 0, 'order_status' => 'processing', 'created_at' => now(), 'updated_at' => now()]);

        $this->deleteThroughTheApi($customer)->assertForbidden();
        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));

        config(self::ON);
        $this->deleteThroughTheApi($customer)->assertForbidden();
        $this->assertSame(1, (int) DB::table('users')->where('id', $customer->id)->value('is_active'), 'the older refusal keeps its precedence: nothing is closed, not even anonymously');
    }

    /** @return int the order's id */
    private function aFinishedOrderOf(int $customerId, bool $isGuest = false, string $status = 'delivered'): int
    {
        return (int) DB::table('orders')->insertGetId([
            'customer_id' => $customerId,
            'is_guest' => $isGuest ? 1 : 0,
            'order_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ordersOf(int $customerId): int
    {
        return DB::table('orders')->where('customer_id', $customerId)->count();
    }
}
