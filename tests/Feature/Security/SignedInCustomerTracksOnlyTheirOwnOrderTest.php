<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsTrackOrderPage;

/**
 * The website's track-order page as the SIGNED-IN customer: their own order opens, a guest's order of the same number does not.
 *
 * A guest checkout files its order under an id from `guest_users`' own auto-increment counter, which starts at 1 exactly as the customers'
 * does, so the same integer names a registered customer and a guest, and `is_guest = 0` is the only thing telling them apart. The page
 * asked instead for an order whose LINES named the customer -- `whereHas('details', ...->where('customer_id'))` -- and `order_details`
 * carries no `customer_id` column: not in production, not in the three builders that mirror that table, and nothing in the application
 * ever writes one. SQL resolves an unqualified name in a correlated subquery outwards, so the condition was `orders.customer_id` with the
 * `is_guest` half missing, and guest N's order opened for customer N.
 *
 * `from_order_details=1` is the way in from the customer's own order-details screen, where they are signed in already and the telephone
 * number is not asked for a second time. It ran unconditionally and overwrote whatever had been decided above it, so it was also the one
 * read of somebody else's order that no telephone number stood in front of.
 */
class SignedInCustomerTracksOnlyTheirOwnOrderTest extends CustomerPasswordResetTestCase
{
    use BuildsTrackOrderPage;

    private const PHONE = '+966551234567';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTrackOrderPage();
    }

    public function test_an_order_line_records_no_customer_of_its_own(): void
    {
        $this->assertFalse(
            Schema::hasColumn('order_details', 'customer_id'),
            'an order line names a product and a seller, never a customer: a filter written against order_details.customer_id is resolved by SQL to the orders row instead',
        );
    }

    public function test_the_customers_own_order_opens_with_the_telephone_number_they_registered(): void
    {
        $customer = $this->signedInCustomer();
        $this->orderOf($customer->id, 700);

        $this->track(orderId: 700, phone: self::PHONE)->assertOk()->assertSee('TRACKING PAGE OF ORDER 700');
    }

    public function test_the_order_details_screen_opens_the_customers_own_order_without_the_telephone_number(): void
    {
        $customer = $this->signedInCustomer();
        $this->orderOf($customer->id, 701);

        $this->track(orderId: 701, fromOrderDetails: true)->assertOk()->assertSee('TRACKING PAGE OF ORDER 701');
    }

    public function test_a_guests_order_of_the_customers_own_id_does_not_open_for_them(): void
    {
        $customer = $this->signedInCustomer();
        // Placed with a telephone number that is not this customer's: knowing the number the order was placed with is what opens a guest
        // order, and being customer N is what must not.
        $this->orderOf($customer->id, 702, isGuest: true, placedWith: '+966557776666');

        $this->track(orderId: 702, fromOrderDetails: true)->assertRedirect();
        $this->track(orderId: 702, phone: self::PHONE, fromOrderDetails: true)->assertRedirect();
    }

    public function test_the_order_details_screen_does_not_open_another_customers_order(): void
    {
        $customer = $this->signedInCustomer();
        $neighbour = $this->customer(phone: '+966551234568', email: 'neighbour@example.test');
        $this->orderOf($neighbour, 703);

        $this->track(orderId: 703, fromOrderDetails: true)->assertRedirect();
        $this->assertSame($neighbour, (int) DB::table('orders')->where('id', 703)->value('customer_id'), 'the neighbour keeps their order');
        $this->assertNotSame($neighbour, $customer->id);
    }

    public function test_a_guest_order_opened_by_the_telephone_number_it_was_placed_with_is_not_closed_again(): void
    {
        $this->signedInCustomer();
        $this->orderOf(9_000_001, 704, isGuest: true, placedWith: '+966559998888');

        $this->track(orderId: 704, phone: '+966559998888', fromOrderDetails: true)->assertOk()->assertSee('TRACKING PAGE OF ORDER 704');
    }

    public function test_an_order_with_no_lines_is_not_tracked(): void
    {
        $customer = $this->signedInCustomer();
        DB::table('orders')->insert([
            'id' => 705, 'customer_id' => $customer->id, 'is_guest' => 0, 'order_type' => 'default_type', 'order_status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->track(orderId: 705, phone: self::PHONE)->assertRedirect();
        $this->track(orderId: 705, fromOrderDetails: true)->assertRedirect();
    }

    public function test_a_signed_out_visitor_still_opens_an_order_by_the_telephone_number_that_placed_it(): void
    {
        $customer = $this->customer(phone: self::PHONE, email: 'visitor@example.test');
        $this->orderOf($customer, 706);

        $this->track(orderId: 706, phone: self::PHONE)->assertOk()->assertSee('TRACKING PAGE OF ORDER 706');
    }

    private function signedInCustomer(): User
    {
        $customer = User::findOrFail($this->customer(phone: self::PHONE, email: 'signed-in@example.test'));
        $this->actingAs($customer, 'customer');

        return $customer;
    }

    /** An order with one line, which is what a parcel to track is. A guest order keeps the telephone number in its address copy. */
    private function orderOf(int $customerId, int $orderId, bool $isGuest = false, ?string $placedWith = null): void
    {
        DB::table('orders')->insert([
            'id' => $orderId, 'customer_id' => $customerId, 'is_guest' => $isGuest ? 1 : 0, 'order_type' => 'default_type',
            'order_status' => 'pending', 'shipping_address_data' => json_encode(['phone' => $placedWith ?? self::PHONE, 'address' => 'Street']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_details')->insert(['order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function track(int $orderId, mixed $phone = null, bool $fromOrderDetails = false): TestResponse
    {
        $query = ['order_id' => $orderId, 'phone_number' => $phone];
        if ($fromOrderDetails) {
            $query['from_order_details'] = 1;
        }

        return $this->get(route('track-order.result', $query));
    }
}
