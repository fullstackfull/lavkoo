<?php

namespace Tests\Feature\Security;

use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Models\GuestUser;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAGuestOfTheApp;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * The guests who were there before a guest could hold a secret, and the releases of the app that still send nothing but a number. The shop runs as
 * it ships here: no setting is named. Going through the numbers reads nothing, and such a release still finishes a purchase.
 */
class AGuestKnownByANumberAloneReadsBackLittleTest extends ApiAddressTestCase
{
    use BuildsAGuestOfTheApp;
    use KeepsOrderDebugLogClean;

    private const AN_ADDRESS = [
        'contact_person_name' => 'Noura Alotaibi', 'address_type' => 'home', 'address' => 'Olaya St 3', 'city' => 'Riyadh', 'zip' => '12211',
        'country' => 'Saudi Arabia', 'phone' => '0557654321', 'email' => 'noura@example.test', 'latitude' => '24.7', 'longitude' => '46.6',
        'is_billing' => 0,
    ];

    private const OF_THE_GUEST = ['Sara', '0551234567', 'guest@example.test'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheShopOfAGuest();
        $this->rememberOrderDebugLog();
        $this->withoutMiddleware(ThrottleRequests::class);
        (require database_path('migrations/2027_03_31_100000_add_read_back_to_guest_users_table.php'))->up();
        $this->freezeTime();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        $this->removeTheFilesOfTheShop();

        parent::tearDown();
    }

    public function test_going_through_the_numbers_reads_no_address_and_no_order(): void
    {
        $own = $this->anOldGuest(2);
        $order = ['order_id' => $own['order']];

        foreach ([1, 2, 3] as $number) {
            foreach ([
                'the addresses' => ['GET', 'customer/address/list', []],
                'changing an address' => ['POST', 'customer/address/update', ['id' => $own['address']] + self::AN_ADDRESS],
                'deleting an address' => ['DELETE', 'customer/address', ['address_id' => $own['address']]],
                'the order' => ['GET', 'customer/order/get-order-by-id', $order],
                'its lines' => ['GET', 'customer/order/details', $order],
                'its parcels' => ['GET', 'customer/order/fulfillments', $order],
                'its invoice' => ['GET', 'customer/order/generate-invoice', $order],
                'tracking it' => ['GET', 'order/track', $order],
                'its steps' => ['GET', 'order/track-order-details', $order],
                'an order to that address' => ['GET', 'customer/order/place', ['address_id' => $own['address']]],
                'its amount due' => ['POST', 'edit-order/due-payment-by-cod', ['order_id' => $own['edited'], 'payment_method' => 'cash_on_delivery']],
            ] as $what => [$method, $uri, $parameters]) {
                $answer = $this->asks($method, $uri, ['guest_id' => $number] + $parameters);

                foreach (self::OF_THE_GUEST as $ofTheGuest) {
                    $this->assertStringNotContainsString($ofTheGuest, (string) $answer->getContent(), "{$what}, as guest {$number}");
                }
                $this->assertContains([$answer->getStatusCode(), $answer->json() === []], [[200, true], [401, false], [403, false], [404, false]], "{$what}, as guest {$number}: {$answer->getContent()}");
            }
        }

        $this->assertSame(1, DB::table('shipping_addresses')->where(['id' => $own['address'], 'phone' => '0551234567'])->count(), 'the address is as it was');
        $this->assertSame(2, DB::table('orders')->count(), 'nothing was ordered to it');
    }

    /** What a release from before the secret does from the first start to the order it has placed. */
    public function test_an_old_release_still_buys_and_reads_back_what_it_wrote(): void
    {
        $guest = $this->aNewGuest(keepsASecret: false);
        $this->anOldGuest(2);

        foreach ([$guest['id'], 2] as $number) {
            $address = $this->savesAnAddress($number);
            $this->assertSame([$address], $this->asks('GET', 'customer/address/list', ['guest_id' => $number])->assertOk()->json('*.id'));

            $order = $this->orders($number, $address);
            $this->asks('GET', 'customer/order/get-order-by-id', ['guest_id' => $number, 'order_id' => $order])->assertOk()->assertJsonPath('id', $order);
            $this->asks('GET', 'order/track', ['guest_id' => $number, 'order_id' => $order])->assertOk()->assertJsonPath('id', $order);
        }
    }

    public function test_what_it_wrote_is_not_read_back_from_another_network_or_after_some_hours(): void
    {
        $address = $this->savesAnAddress(guest: $this->anOldGuest(2)['guest']);
        $order = $this->orders(2, $address);
        $reads = fn (): array => [
            $this->asks('GET', 'customer/address/list', ['guest_id' => 2])->json('*.id'),
            $this->asks('GET', 'order/track', ['guest_id' => 2, 'order_id' => $order])->getStatusCode(),
        ];

        $this->serverVariables = ['REMOTE_ADDR' => '198.51.100.7'];
        $this->assertSame([[], 404], $reads(), 'another network');
        $this->serverVariables = ['REMOTE_ADDR' => '127.0.0.99'];
        $this->assertSame([[$address], 200], $reads(), 'the same one, where a phone was given another last number');

        $this->travel(WhatAGuestReadsBack::HOURS * 60 + 1)->minutes();
        $this->assertSame([[], 404], $reads(), 'some hours later');
    }

    /** Nobody counts up to the number a new guest is drawn, so a phone that leaves its wireless network keeps the address it has just typed. */
    public function test_a_new_guest_buys_although_the_phone_changes_its_network(): void
    {
        $guest = GuestUser::query()->forceCreate(['id' => GuestIdentifier::CEILING - 7]);
        $address = $this->savesAnAddress($guest->id);
        $this->serverVariables = ['REMOTE_ADDR' => '198.51.100.7'];

        $this->assertSame([$address], $this->asks('GET', 'customer/address/list', ['guest_id' => $guest->id])->assertOk()->json('*.id'));
        $order = $this->orders($guest->id, $address);
        $this->asks('GET', 'customer/order/get-order-by-id', ['guest_id' => $guest->id, 'order_id' => $order])->assertOk()->assertJsonPath('id', $order);

        $this->travel(WhatAGuestReadsBack::HOURS * 60 + 1)->minutes();
        $this->assertSame([], $this->asks('GET', 'customer/address/list', ['guest_id' => $guest->id])->json());
    }

    /** The shops keep whose an order and an address are in fifteen characters, and a real engine cuts or refuses what is longer. */
    public function test_the_longest_number_a_guest_can_have_fits_every_column_and_a_longer_one_is_nobodys(): void
    {
        foreach (['orders', 'shipping_addresses'] as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->string('customer_id', 15)->nullable()->change());
        }
        $this->assertSame(15, strlen((string) GuestIdentifier::CEILING));
        $guest = GuestUser::query()->forceCreate(['id' => GuestIdentifier::CEILING]);

        $address = $this->savesAnAddress($guest->id);
        $this->assertSame([$address], $this->asks('GET', 'customer/address/list', ['guest_id' => $guest->id])->assertOk()->json('*.id'));
        $this->asks('GET', 'order/track', ['guest_id' => $guest->id, 'order_id' => $this->orders($guest->id, $address)])->assertOk();

        // The words and the status on which the app asks for a new guest and sends the request again.
        $this->asks('GET', 'customer/address/list', ['guest_id' => GuestIdentifier::CEILING + 1])->assertUnauthorized()->assertExactJson(['message' => 'Unauthorized']);
    }

    /** The messages to a guest tell of the orders. */
    public function test_naming_an_old_guest_does_not_bring_its_messages_to_another_phone(): void
    {
        $this->anOldGuest(2);
        $moves = fn (int $guest, string $to): array => [
            $this->asks('PUT', 'customer/cm-firebase-token', ['guest_id' => $guest, 'cm_firebase_token' => $to])->assertOk()->json('message'),
            DB::table('guest_users')->where('id', $guest)->value('fcm_token'),
        ];

        $this->assertSame([translate('successfully_updated'), 'the-phone-of-the-guest'], $moves(2, 'another-phone'));
        DB::table('guest_users')->where('id', 2)->update(['fcm_token' => null]);
        $this->assertNull($moves(2, 'another-phone')[1], 'nor when it has none and orders are under way');

        $guest = $this->aNewGuest(keepsASecret: false)['id'];
        $this->assertSame('its-own-phone', $moves($guest, 'its-own-phone')[1], 'an old release says at its start which phone it is on');
    }

    /** A guest's own telephone number opens the order, as on the tracking page of the website, and the screens the app shows after it. */
    public function test_an_order_tracked_with_its_telephone_number_is_opened(): void
    {
        $own = $this->anOldGuest(2);
        DB::table('orders')->update(['order_type' => 'default_type']);
        DB::table('order_details')->delete();
        $steps = fn (): int => $this->asks('GET', 'order/track-order-details', ['guest_id' => 2, 'order_id' => $own['order']])->getStatusCode();

        $this->asks('POST', 'order/track-order', ['order_id' => $own['order'], 'phone_number' => '0559999999'])->assertForbidden();
        $this->assertSame(404, $steps());
        $this->asks('POST', 'order/track-order', ['order_id' => $own['order'], 'phone_number' => '0551234567'])->assertOk();
        $this->assertSame(200, $steps());
    }

    /** A gateway prints whom it is told on its page, so a payment names an old guest to nobody, through either door that starts one. */
    public function test_a_payment_started_with_the_number_of_an_old_guest_names_nobody(): void
    {
        $this->anOldGuest(2);
        $names = ['guest_id' => 2, 'customer_id' => 2, 'is_guest' => 1];
        $inTheApp = ['payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app'];

        foreach ([
            'the app, as json' => fn (): TestResponse => $this->asks('POST', 'digital-payment', $names + $inTheApp),
            'the app, as a form' => fn (): TestResponse => $this->post('/api/v1/digital-payment', $names + $inTheApp),
            'the app, in the address' => fn (): TestResponse => $this->postJson('/api/v1/digital-payment?' . http_build_query($names), $inTheApp),
            'the app, not saying so' => fn (): TestResponse => $this->postJson('/api/v1/digital-payment', ['payment_request_from' => 'web'] + $names + $inTheApp),
            'the website, as the app' => fn (): TestResponse => $this->postJson('/customer/web-payment-request', $names + $inTheApp),
            'the website' => fn (): TestResponse => $this->post('/customer/web-payment-request?' . http_build_query($names), ['payment_request_from' => 'web'] + $inTheApp),
        ] as $door => $starts) {
            DB::table('payment_requests')->delete();
            $starts();

            foreach (self::OF_THE_GUEST as $ofTheGuest) {
                $this->assertStringNotContainsString($ofTheGuest, json_encode(DB::table('payment_requests')->get()), $door);
            }
            str_starts_with($door, 'the app, ') && $door !== 'the app, not saying so' && $this->assertSame(1, DB::table('payment_requests')->count(), "{$door}: the payment itself still starts");
        }
    }

    /** What the guest has just typed is what its own payment says. */
    public function test_a_payment_names_the_address_it_is_for(): void
    {
        $address = $this->savesAnAddress($this->anOldGuest(2)['guest']);
        $this->travel(1)->minutes();
        DB::table('shipping_addresses')->insert(['contact_person_name' => 'Somebody later', 'customer_id' => 2, 'is_guest' => 1, 'phone' => '0550000001', 'created_at' => now(), 'updated_at' => now()]);

        $this->asks('POST', 'digital-payment', [
            'guest_id' => 2, 'customer_id' => 2, 'is_guest' => 1, 'address_id' => $address, 'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app',
        ])->assertOk();

        $this->assertSame(self::AN_ADDRESS['contact_person_name'], json_decode(DB::table('payment_requests')->value('payer_information'), true)['name']);
    }

    public function test_the_basket_of_an_old_guest_is_kept(): void
    {
        $own = $this->anOldGuest(2);

        $this->asks('GET', 'cart', ['guest_id' => 2])->assertOk()->assertJsonPath('0.id', $own['line']);
    }

    /** The owner closes the shop to numbers without a proof in the panel, once the old releases are gone. */
    public function test_the_owner_can_ask_every_guest_for_the_proof_in_the_panel(): void
    {
        $this->anOldGuest(2);
        $this->setTheShopsSetting(GuestIdentifier::THE_RULE, '0');

        $this->asks('GET', 'cart', ['guest_id' => 2])->assertUnauthorized();
        $this->asks('GET', 'customer/address/list', ['guest_id' => 2])->assertUnauthorized();
    }

    /** A signed-in customer orders to an address they saved as a guest, never to one of a guest they only name. */
    public function test_a_customer_does_not_order_to_the_address_of_an_old_guest_they_name(): void
    {
        $own = $this->anOldGuest(2);
        $customer = $this->makeCustomer(['wallet_balance' => 1000]);
        $this->cartRow($customer->id, 7, 40);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        $this->asCustomer($customer);

        $this->asks('GET', 'customer/order/place', ['guest_id' => 2, 'address_id' => $own['address']])->assertForbidden();
        $this->assertSame(0, DB::table('orders')->where('is_guest', 0)->count());
    }

    /** @return array{guest: int, line: int, group: string, address: int, order: int, guide: int, edited: int} a guest from the days of the counter, holding no secret */
    private function anOldGuest(int $number): array
    {
        DB::table('guest_users')->insert(['id' => $number, 'ip_address' => '203.0.113.9', 'created_at' => now()->subYear(), 'updated_at' => now()->subYear()]);

        return ['guest' => $number] + $this->giveTheGuestWhatAGuestCanOwn($number);
    }

    private function savesAnAddress(int $guest): int
    {
        $this->asks('POST', 'customer/address/add', ['guest_id' => $guest] + self::AN_ADDRESS)->assertOk();

        return (int) DB::table('shipping_addresses')->where(['customer_id' => $guest, 'is_guest' => 1])->max('id');
    }

    private function orders(int $guest, int $address): int
    {
        DB::table('carts')->where('customer_id', $guest)->delete();
        DB::table('cart_shippings')->delete();
        $this->asks('POST', 'cart/add', ['guest_id' => $guest, 'id' => 7, 'quantity' => 1])->assertOk();
        $group = DB::table('carts')->where('customer_id', $guest)->value('cart_group_id');
        $this->asks('POST', 'shipping-method/choose-for-order', ['guest_id' => $guest, 'cart_group_id' => $group, 'id' => 2])->assertOk();
        $this->asks('GET', 'customer/order/place', ['guest_id' => $guest, 'address_id' => $address, 'billing_address_id' => $address])->assertOk();

        return (int) DB::table('orders')->where('customer_id', $guest)->max('id');
    }

    /** @param array<string, mixed> $parameters */
    private function asks(string $method, string $uri, array $parameters): TestResponse
    {
        return $this->json($method, '/api/v1/' . $uri, $parameters);
    }
}
