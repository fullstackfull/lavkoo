<?php

namespace Tests\Feature\Address;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Looking an order up from the app (POST /api/v1/order/track-order), by its number and a phone or as the customer who placed it.
 *
 * The route has no sign-in middleware, so for a GUEST order the phone is the only proof: it has to be the text the order was placed with,
 * and nothing a JSON body can spell as equal to it. For the CUSTOMER'S OWN order the second group below is what the endpoint answers, and
 * what it answered before was neither of those two things: it asked `whereHas('details', ...->where('customer_id'))`, and `order_details`
 * carries no `customer_id` column -- not in production, not in the three builders that mirror that table -- so SQL resolved the name
 * outwards to `orders.customer_id` and the condition lost `is_guest` on the way. The id a guest order is filed under comes from
 * `guest_users`' own auto-increment counter, which starts at 1 as the customers' does, so that condition opened guest N's order for
 * customer N. It also read the id from `auth('customer')`, the SESSION guard, which answers null for an app caller holding a token.
 */
class ApiTrackOrderTest extends ApiAddressTestCase
{
    private const TRACK = '/api/v1/order/track-order';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('order_edit_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_due_amount', 16, 2)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->decimal('order_return_amount', 16, 2)->default(0);
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });

        // What the answer of an order that HAS lines reads beyond the order: each line's delivery photographs, and the colour names the
        // product snapshot is formatted with. A guest order with no line reached neither.
        Schema::create('order_delivery_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->text('image')->nullable();
            $table->timestamps();
        });
        Schema::create('colors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
    }

    private function placeGuestOrder(int $id, array $shipping): void
    {
        $this->insertOrder($id, ['is_guest' => 1, 'order_type' => 'default_type', 'shipping_address_data' => json_encode($shipping)]);
    }

    public function test_the_phone_the_order_was_placed_with_opens_it_in_any_saudi_spelling(): void
    {
        $this->placeGuestOrder(500, ['phone' => '0551234567', 'address' => 'Street']);

        foreach (['0551234567', '+966551234567'] as $phone) {
            $this->postJson(self::TRACK, ['order_id' => 500, 'phone_number' => $phone])->assertOk();
        }
    }

    public function test_another_phone_does_not(): void
    {
        $this->placeGuestOrder(501, ['phone' => '0551234567']);

        $this->postJson(self::TRACK, ['order_id' => 501, 'phone_number' => '0551234568'])->assertStatus(403);
        $this->postJson(self::TRACK, ['order_id' => 501, 'phone_number' => ''])->assertStatus(403);
        $this->postJson(self::TRACK, ['order_id' => 501])->assertStatus(403);
    }

    public function test_a_phone_that_is_not_text_opens_nothing(): void
    {
        $this->placeGuestOrder(502, ['phone' => '0551234567']);

        foreach ([true, 1, 551234567, ['0551234567']] as $notAPhone) {
            $this->postJson(self::TRACK, ['order_id' => 502, 'phone_number' => $notAPhone])->assertStatus(403);
        }
    }

    public function test_an_order_whose_copy_has_no_phone_opens_for_nobody(): void
    {
        $this->placeGuestOrder(503, ['address' => 'Street only']);

        foreach (['0551234567', '', null] as $phone) {
            $this->postJson(self::TRACK, ['order_id' => 503, 'phone_number' => $phone])->assertStatus(403);
        }
        $this->assertSame(1, DB::table('orders')->where('id', 503)->count());
    }

    private function aLineOf(int $orderId): void
    {
        DB::table('order_details')->insert([
            // Neither id is set: the answer eager-loads the line's product and the seller's shop, and what is under test is whose order
            // it is, not what was in it. A null key is a relation Eloquent does not go looking for.
            'order_id' => $orderId, 'qty' => 1, 'price' => 100,
            'variation' => '[]',
            'product_details' => json_encode([
                'id' => 1, 'name' => 'Paracetamol', 'product_type' => 'physical', 'digital_product_type' => null, 'images' => '[]',
                'thumbnail' => 'thumb.png', 'colors' => '[]', 'variation' => '[]', 'choice_options' => '[]', 'attributes' => '[]',
                'category_ids' => '[]', 'unit_price' => 100,
            ]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function placeOwnOrder(int $id, int $customerId): void
    {
        $this->insertOrder($id, ['customer_id' => $customerId, 'is_guest' => 0, 'order_type' => 'default_type']);
        $this->aLineOf($id);
    }

    /** A guest order filed under the SAME integer as a registered customer's id, which is the collision the two counters make possible. */
    private function placeGuestOrderUnder(int $id, int $customerId, string $phone = '0559999999'): void
    {
        $this->insertOrder($id, [
            'customer_id' => $customerId, 'is_guest' => 1, 'order_type' => 'default_type',
            'shipping_address_data' => json_encode(['phone' => $phone, 'address' => 'Street']),
        ]);
        $this->aLineOf($id);
    }

    public function test_an_order_line_records_no_customer_of_its_own(): void
    {
        $this->assertFalse(
            Schema::hasColumn('order_details', 'customer_id'),
            'an order line names a product and a seller, never a customer: a filter written against order_details.customer_id is resolved by SQL to the orders row instead',
        );
    }

    public function test_the_signed_in_customers_own_order_opens_with_their_telephone_number(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->placeOwnOrder(600, $customer->id);

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 600, 'phone_number' => '0551112222'])
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_the_order_details_screen_opens_the_customers_own_order_without_asking_the_telephone_number_again(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->placeOwnOrder(601, $customer->id);

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 601, 'from_order_details' => 1])
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_the_order_details_screen_does_not_open_a_guests_order_of_the_same_id(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->placeGuestOrderUnder(602, $customer->id);

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 602, 'from_order_details' => 1])->assertStatus(403);
        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 602, 'phone_number' => '0551112222', 'from_order_details' => 1])->assertStatus(403);
    }

    public function test_the_order_details_screen_does_not_open_another_customers_order(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $neighbour = $this->makeCustomer(['phone' => '0553334444']);
        $this->placeOwnOrder(603, $neighbour->id);

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 603, 'from_order_details' => 1])->assertStatus(403);
    }

    public function test_a_guest_order_opened_by_its_telephone_number_is_not_closed_again_by_the_order_details_screen(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->placeGuestOrderUnder(604, $customer->id, phone: '0557778888');

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 604, 'phone_number' => '0557778888', 'from_order_details' => 1])->assertOk();
    }

    public function test_an_order_with_no_lines_is_not_tracked(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->insertOrder(605, ['customer_id' => $customer->id, 'is_guest' => 0, 'order_type' => 'default_type']);

        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 605, 'phone_number' => '0551112222'])->assertStatus(403);
        $this->asCustomer($customer)->postJson(self::TRACK, ['order_id' => 605, 'from_order_details' => 1])->assertStatus(403);
    }

    public function test_the_phone_lookup_of_a_signed_out_caller_still_opens_the_customers_own_order(): void
    {
        $customer = $this->makeCustomer(['phone' => '0551112222']);
        $this->placeOwnOrder(606, $customer->id);

        $this->postJson(self::TRACK, ['order_id' => 606, 'phone_number' => '0551112222'])->assertOk()->assertJsonCount(1);
    }
}
