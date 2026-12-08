<?php

namespace Tests\Feature\Customer;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The ongoing-order refusal weighs THIS customer's orders, and a guest's order is not one of them.
 *
 * A guest order keeps the guest id in `orders.customer_id` beside `is_guest = 1`, and a guest id comes from `guest_users`' own
 * auto-increment counter, which starts at 1 exactly as the customers' does. So guest 5 and customer 5 both exist in an ordinary shop, and
 * their orders sit in one column telling each other apart only by that flag -- which is why `Order::ownedByCustomer()` exists and why the
 * REST v1 route has always asked the question through both halves.
 *
 * The WEBSITE did not: `App\Http\Controllers\Web\UserProfileController::account_delete` counted ongoing orders by `customer_id` alone, so a
 * stranger's unfinished guest order refused a customer their own account closure -- on the website only, while the app let the same person
 * through, and with nothing on the screen a customer or a support agent could act on. The two routes answer the same question now, by
 * asking it in the one place that knows what a guest order is.
 */
class AGuestsOrderIsNotThisCustomersOngoingOrderTest extends CustomerLedgerTestCase
{
    public function test_the_website_closes_an_account_blocked_only_by_a_guests_unfinished_order(): void
    {
        $customer = $this->makeCustomer();
        $this->anOngoingOrderOf($customer->id, isGuest: true);

        $this->deleteThroughTheWebsite($customer)->assertRedirect(route('home'));

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_the_api_closes_the_same_account_which_is_how_the_two_routes_disagreed(): void
    {
        $customer = $this->makeCustomer();
        $this->anOngoingOrderOf($customer->id, isGuest: true);

        $this->deleteThroughTheApi($customer)->assertOk();

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
    }

    public function test_the_guests_order_is_left_exactly_as_it_was(): void
    {
        $customer = $this->makeCustomer();
        $orderId = $this->anOngoingOrderOf($customer->id, isGuest: true);

        $this->deleteThroughTheWebsite($customer)->assertRedirect(route('home'));

        // Read first, so this case says something even though `redirect()->back()` lands on the same place when there is no referer:
        // what separates the closure from the refusal is that the account is gone, not where the browser was sent.
        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame('processing', $order->order_status, 'the guest is still waiting for their parcel, and closing somebody else\'s account changes nothing about it');
        $this->assertSame($customer->id, (int) $order->customer_id);
        $this->assertSame(1, (int) $order->is_guest);
    }

    public function test_the_customers_own_unfinished_order_still_refuses_both_routes(): void
    {
        $customer = $this->makeCustomer();
        $this->anOngoingOrderOf($customer->id);

        $this->deleteThroughTheWebsite($customer)->assertRedirect();
        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($customer->id));
        $this->assertSame('Sara', DB::table('users')->where('id', $customer->id)->value('f_name'), 'refused means nothing was touched, not even anonymously');

        $this->deleteThroughTheApi($customer)->assertForbidden();
        $this->assertSame(1, (int) DB::table('users')->where('id', $customer->id)->value('is_active'));
    }

    /**
     * Each of the four statuses an order is counted as unfinished at, so the list itself has teeth: dropping one of them from
     * `Order::ON_ITS_WAY` lets an account be closed while the shop still owes the customer a parcel.
     *
     * Spelled out rather than read off the constant. A provider derived from the thing it is testing loses a case whenever the constant
     * loses an entry, and a case that is not run cannot fail: measured, dropping `out_for_delivery` from the constant then left this file
     * green at eleven tests instead of red.
     *
     * @return array<string, array{string}>
     */
    public static function theStatusesThatRefuse(): array
    {
        return ['pending' => ['pending'], 'confirmed' => ['confirmed'], 'processing' => ['processing'], 'out_for_delivery' => ['out_for_delivery']];
    }

    public function test_the_list_of_unfinished_statuses_is_exactly_the_four_this_file_drives(): void
    {
        $this->assertSame(
            array_keys(self::theStatusesThatRefuse()),
            Order::ON_ITS_WAY,
            'the cases above are the whole of the list, so neither can change without the other being looked at',
        );
    }

    #[DataProvider('theStatusesThatRefuse')]
    public function test_an_order_at_any_unfinished_status_refuses_both_routes(string $status): void
    {
        $website = $this->makeCustomer();
        $app = $this->makeCustomer(['email' => 'app@example.test', 'phone' => '+966500000099']);
        $this->anOngoingOrderOf($website->id, status: $status);
        $this->anOngoingOrderOf($app->id, status: $status);

        $this->deleteThroughTheWebsite($website);
        $this->deleteThroughTheApi($app)->assertForbidden();

        $this->assertSame(['users' => 1, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($website->id));
        $this->assertSame('Sara', DB::table('users')->where('id', $website->id)->value('f_name'));
        $this->assertSame('Sara', DB::table('users')->where('id', $app->id)->value('f_name'));
    }

    /**
     * @return array<string, array{string}> the states an order is FINISHED at, which stop refusing
     */
    public static function theStatusesThatDoNot(): array
    {
        return ['delivered' => ['delivered'], 'canceled' => ['canceled'], 'returned' => ['returned'], 'failed' => ['failed']];
    }

    #[DataProvider('theStatusesThatDoNot')]
    public function test_an_order_at_a_finished_status_refuses_neither_route(string $status): void
    {
        $website = $this->makeCustomer();
        $app = $this->makeCustomer(['email' => 'app@example.test', 'phone' => '+966500000099']);
        $this->anOngoingOrderOf($website->id, status: $status);
        $this->anOngoingOrderOf($app->id, status: $status);

        $this->deleteThroughTheWebsite($website)->assertRedirect(route('home'));
        $this->deleteThroughTheApi($app)->assertOk();

        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($website->id));
        $this->assertSame(['users' => 0, 'wallet' => 0, 'loyalty' => 0], $this->moneyRowsOf($app->id));
    }

    /**
     * @param string $status one of the four the two routes count as on its way
     * @return int the order's id
     */
    private function anOngoingOrderOf(int $customerId, bool $isGuest = false, string $status = 'processing'): int
    {
        return (int) DB::table('orders')->insertGetId([
            'customer_id' => $customerId,
            'is_guest' => $isGuest ? 1 : 0,
            'order_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
