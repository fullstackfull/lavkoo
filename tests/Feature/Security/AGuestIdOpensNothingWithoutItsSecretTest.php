<?php

namespace Tests\Feature\Security;

use App\Events\DigitalProductOtpVerificationEvent;
use App\Http\Middleware\APIGuestMiddleware;
use App\Models\User;
use App\Services\Identity\GuestIdentifier;
use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAGuestOfTheApp;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\ReadsResolvedRouteMiddleware;
use Tests\Support\SignsInWithApple;

/**
 * A guest's order, cart and address are not reached by KNOWING the guest's id (A2-07), over every route that reads one.
 *
 * The id is one integer and it is written on every row the guest owns, so it is known to whoever has seen any of them. A guest who holds a
 * secret is therefore reached with the secret, in the header GuestIdentifier names, and by nobody else -- where the shop asks for it. Whom
 * it asks is one setting with three readings, and each test here says what a caller with the right secret, with a wrong one and with none
 * is answered under each of them:
 *
 *   not_asked                      whoever names the id is served, as the shop always did. The shipped default;
 *   asked_of_guests_who_hold_one   a guest who holds a secret is reached only with it, a guest who holds none as before;
 *   asked_of_every_guest           an id without its secret is nobody.
 *
 * What is measured is the ANSWER and the TABLES: a caller who is refused is told exactly what a caller who names no guest is told, and
 * every table a guest owns something in is what it was. Each request is taken back afterwards, so every caller finds the same shop.
 *
 * The routes that ask for a customer's token (the order list, the refunds, the cancellation) have no row here, because a guest cannot call
 * them. The life of the secret itself is {@see TheSecretOfAGuestTest}, and that no route is missing is
 * {@see EveryRouteThatTakesAGuestIdChecksItTest}.
 */
class AGuestIdOpensNothingWithoutItsSecretTest extends ApiAddressTestCase
{
    use BuildsAGuestOfTheApp;
    use KeepsOrderDebugLogClean;
    use ReadsResolvedRouteMiddleware;
    use SignsInWithApple;

    private const READINGS = [
        GuestIdentifier::NOT_ASKED, GuestIdentifier::ASKED_OF_GUESTS_WHO_HOLD_ONE, GuestIdentifier::ASKED_OF_EVERY_GUEST,
    ];

    private const WHAT_A_CALLER_WITHOUT_A_GUEST_IS_TOLD = '{"message":"Unauthorized"}';

    /** Every table a guest owns something in, or that a guest's request writes. */
    private const WHAT_A_GUEST_OWNS_IS_IN = [
        'guest_users', 'carts', 'cart_shippings', 'shipping_addresses', 'orders', 'order_details', 'order_edit_histories', 'offline_payments',
        'payment_requests', 'digital_product_otp_verifications',
    ];

    private const AN_ADDRESS = [
        'contact_person_name' => 'Noura Alotaibi', 'address_type' => 'home', 'address' => 'Olaya St 3', 'city' => 'Riyadh', 'zip' => '12211',
        'country' => 'Saudi Arabia', 'phone' => '0557654321', 'email' => 'noura@example.test', 'latitude' => '24.7', 'longitude' => '46.6',
        'is_billing' => 0,
    ];

    private const BY_CARD_IN_THE_APP = ['payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheShopOfAGuest();
        $this->rememberOrderDebugLog();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->freezeTime();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        $this->removeTheFilesOfTheShop();

        parent::tearDown();
    }

    // ---- a caller who is nobody but the guest they name ----------------------------------------------------------------------------------

    /** Every route the gate stands in front of, found in the router, so a route added tomorrow is asked too. */
    public function test_every_route_behind_the_gate_refuses_a_guest_id_without_its_secret(): void
    {
        $guest = $this->aNewGuest();
        $strangers = Arr::except($this->callersNaming($guest), 'the guest\'s secret');
        $routes = $this->routesDeclaredWith(APIGuestMiddleware::class);
        $this->assertGreaterThan(70, count($routes), 'the gate stands in front of ' . count($routes) . ' routes, so this read almost nothing');

        foreach ([GuestIdentifier::ASKED_OF_GUESTS_WHO_HOLD_ONE, GuestIdentifier::ASKED_OF_EVERY_GUEST] as $reading) {
            config(['gcc.identity.guest_id.proof' => $reading]);
            foreach ($routes as $route) {
                // A payment is named by a uuid and by nothing else, so a number there is no address at all.
                [$method, $uri] = [$route->methods()[0], '/' . preg_replace(['/\{[^}]+\?\}/', '/\{paymentId\}/', '/\{[^}]+\}/'], ['', '5b3c1f0e-8a0d-4a52-9d0e-3f6f1f8a2c11', '1'], $route->uri())];
                foreach ($strangers as $stranger => $secret) {
                    $answer = $this->sending($secret)->json($method, $uri, ['guest_id' => $guest['id']]);
                    $this->assertSame(401, $answer->getStatusCode(), "{$reading}: {$method} {$uri}, with {$stranger}");
                }
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function whatAGuestOwns(): array
    {
        return [
            'a cart' => ['doorsToTheCart'], 'saved addresses' => ['doorsToTheAddresses'], 'an order' => ['doorsToTheOrder'],
            'a digital file' => ['doorsToTheDigitalFile'], 'an amount due' => ['doorsToTheAmountDue'], 'a checkout' => ['doorsToTheCheckout'],
            'a push token' => ['doorsToThePushToken'],
        ];
    }

    #[DataProvider('whatAGuestOwns')]
    public function test_a_guest_who_holds_a_secret_is_reached_with_it_and_by_nobody_else(string $doorsTo): void
    {
        $guest = $this->aNewGuest();
        $whatTheShopKeeps = ['the hash the shop keeps of it' => DB::table('guest_users')->where('id', $guest['id'])->value('secret_hash')];

        $this->assertDoors($doorsTo, $guest, $this->callersNaming($guest) + $whatTheShopKeeps);
    }

    /** The guest of a build that never asked for a secret: nothing changes for it until the shop asks every guest. */
    #[DataProvider('whatAGuestOwns')]
    public function test_a_guest_who_holds_no_secret_is_reached_as_before_until_every_guest_is_asked(string $doorsTo): void
    {
        $guest = $this->aNewGuest(keepsASecret: false);

        $this->assertDoors($doorsTo, $guest, Arr::except($this->callersNaming($guest), 'the guest\'s secret'));
    }

    /** A guest who is not there has no phone to write a token on. Where an id is not asked for a proof, that is said and not a server error. */
    public function test_the_push_token_of_a_guest_who_is_not_there_is_answered_not_found(): void
    {
        foreach (array_combine(self::READINGS, [404, 404, 401]) as $reading => $status) {
            $answer = $this->takenBack($reading, fn (): TestResponse => $this->sending(null)
                ->putJson('/api/v1/customer/cm-firebase-token', ['guest_id' => 987654, 'cm_firebase_token' => 'a-phone']));

            $this->assertSame([$status, []], [$answer['status'], $answer['written']], "{$reading}: {$answer['body']}");
        }
    }

    /** With its own secret in hand, and somebody else's address in the request. */
    public function test_a_guest_does_not_order_to_the_address_of_another_guest(): void
    {
        $address = $this->giveTheGuestWhatAGuestCanOwn($this->aNewGuest()['id'])['address'];
        $guest = $this->aNewGuest();
        $this->giveTheGuestWhatAGuestCanOwn($guest['id']);

        foreach (self::READINGS as $reading) {
            foreach (Arr::except($this->placementsTo($address), 'the wallet') as $payment => [$method, $uri, $parameters]) {
                $answer = $this->takenBack($reading, fn (): TestResponse => $this->sending($guest['secret'])
                    ->json($method, $uri, ['guest_id' => $guest['id']] + $parameters));

                $this->assertSame([403, []], [$answer['status'], $answer['written']], "{$reading}: {$payment}: {$answer['body']}");
            }
        }
    }

    // ---- a signed-in customer who names a guest beside their token -----------------------------------------------------------------------

    /** The app names the guest it was before signing in, so an address saved then can be ordered to now -- by whoever was that guest. */
    public function test_a_signed_in_customer_orders_to_the_address_of_a_guest_only_with_that_guests_secret(): void
    {
        $guest = $this->aNewGuest();
        $address = $this->giveTheGuestWhatAGuestCanOwn($guest['id'])['address'];
        $customer = $this->aCustomerWithACart();

        foreach ($this->everyReadingAndCaller($guest) as $case => [$reading, $secret, $isServed]) {
            foreach ($this->placementsTo($address) as $payment => [$method, $uri, $parameters]) {
                $answer = $this->takenBack($reading, fn (): TestResponse => $this->sending($secret, $customer)
                    ->json($method, $uri, ['guest_id' => $guest['id']] + $parameters));
                $placed = array_values(array_intersect($answer['written'], ['orders', 'payment_requests']));

                $this->assertSame($isServed ? 200 : 403, $answer['status'], "{$payment}: {$case}: {$answer['body']}");
                $this->assertSame($isServed ? [$payment === 'a card' ? 'payment_requests' : 'orders'] : [], $placed, "{$payment}: {$case}");
            }
        }
    }

    /** Builds in use name a guest with nearly every request, signed in or not: a guest they cannot prove costs a customer nothing of their own. */
    public function test_a_signed_in_customer_is_served_their_own_whatever_guest_their_build_names(): void
    {
        $guest = $this->aNewGuest();
        $this->giveTheGuestWhatAGuestCanOwn($guest['id']);
        $customer = $this->aCustomerWithACart();
        $order = DB::table('orders')->insertGetId([
            'customer_id' => $customer->id, 'is_guest' => 0, 'order_amount' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $own = $this->placementsTo($this->makeLegacyAddress($customer->id)->id) + [
            'the cart' => ['GET', '/api/v1/cart', []],
            'the addresses' => ['GET', '/api/v1/customer/address/list', []],
            'the orders' => ['GET', '/api/v1/customer/order/list', ['limit' => 10, 'offset' => 1]],
            'one order' => ['GET', '/api/v1/order/track', ['order_id' => $order]],
        ];

        foreach (self::READINGS as $reading) {
            foreach ($own as $what => [$method, $uri, $parameters]) {
                $asking = fn (array $named): array => $this->takenBack($reading, fn (): TestResponse => $this->sending(null, $customer)
                    ->json($method, $uri, $named + $parameters));
                $alone = $asking([]);
                $namingAGuest = $asking(['guest_id' => $guest['id']]);
                // The answer to an order carries the group the order was given, which is new each time.
                $compared = $alone['written'] === [] ? ['status', 'written', 'body'] : ['status', 'written'];

                $this->assertSame(200, $alone['status'], "{$reading}: {$what}: {$alone['body']}");
                $this->assertSame(Arr::only($alone, $compared), Arr::only($namingAGuest, $compared), "{$reading}: {$what}");
            }
        }
    }

    // ---- the cart that follows a guest into an account -----------------------------------------------------------------------------------

    /** @return array<string, array{string, string}> a way to sign in, and the name it gives the guest */
    public static function theDoorsOfAMerge(): array
    {
        return ['the app\'s own merge' => ['theAppsOwnMerge', 'cart_guest_id'], 'a social sign-in' => ['aSocialSignIn', 'guest_id']];
    }

    #[DataProvider('theDoorsOfAMerge')]
    public function test_a_guests_cart_joins_an_account_only_with_that_guests_secret(string $door, string $parameter): void
    {
        $this->letCustomersSignInWithApple();
        $guest = $this->aNewGuest();
        $line = $this->giveTheGuestWhatAGuestCanOwn($guest['id'])['line'];
        $customer = $this->makeCustomer(['email' => 'sara@example.test']);

        foreach ($this->everyReadingAndCaller($guest) as $case => [$reading, $secret, $isServed]) {
            $owner = null;
            $answer = $this->takenBack($reading, function () use ($door, $parameter, $guest, $secret, $customer, $line, &$owner): TestResponse {
                $response = $this->{$door}($customer, $secret, [$parameter => $guest['id']]);
                $owner = (array) DB::table('carts')->where('id', $line)->first(['customer_id', 'is_guest']);

                return $response;
            });
            $expected = $isServed ? ['customer_id' => $customer->id, 'is_guest' => 0] : ['customer_id' => $guest['id'], 'is_guest' => 1];

            $this->assertSame(200, $answer['status'], "{$case}: {$answer['body']}");
            $this->assertEquals($expected, $owner, $case);
        }
    }

    private function theAppsOwnMerge(User $customer, ?string $secret, array $named): TestResponse
    {
        return $this->sending($secret, $customer)->postJson('/api/v1/cart/get-merge-guest-cart', $named);
    }

    private function aSocialSignIn(User $customer, ?string $secret, array $named): TestResponse
    {
        return $this->sending($secret)->postJson('/api/v1/auth/social-login', $this->whatAppleSaysOf($customer) + $named)
            ->assertJsonStructure(['token']);
    }

    // ---- the website's routes, asked without the session that proves its visitor ----------------------------------------------------------

    public function test_the_website_reaches_a_guest_without_a_session_only_with_that_guests_secret(): void
    {
        $guest = $this->aNewGuest();
        $own = $this->giveTheGuestWhatAGuestCanOwn($guest['id']);
        $this->withoutMiddleware();
        $payer = ['customer_id' => $guest['id'], 'is_guest' => 1, 'address_id' => $own['address']];
        $doors = [
            'a cart line\'s quantity' => ['/cart/updateQuantity-guest', ['key' => $own['line'], 'quantity' => 3], 'carts'],
            'the app\'s payment, started there' => ['/customer/web-payment-request', self::BY_CARD_IN_THE_APP + $payer, 'payment_requests'],
        ];

        foreach ($this->everyReadingAndCaller($guest) as $case => [$reading, $secret, $isServed]) {
            foreach ($doors as $door => [$uri, $parameters, $table]) {
                $answer = $this->takenBack($reading, fn (): TestResponse => $this->sending($secret)
                    ->postJson($uri, ['guest_id' => $guest['id']] + $parameters));
                $said = "{$door}: {$case}: {$answer['status']} {$answer['body']}";

                $isServed ? $this->assertContains($table, $answer['written'], $said) : $this->assertSame([], $answer['written'], $said);
                $this->assertSame(!$isServed && $table === 'payment_requests', $answer['status'] === 401, $said);
            }
        }
    }

    /** What a form of the website names beside its shopper: the payer it writes on the payment, and the address it is delivered to. */
    public function test_a_shopper_of_the_website_names_another_guest_only_with_that_guests_secret(): void
    {
        $guest = $this->aNewGuest();
        $address = $this->giveTheGuestWhatAGuestCanOwn($guest['id'])['address'];
        $customer = $this->aCustomerWithACart();
        $visitor = $this->aNewGuest(keepsASecret: false)['id'];
        $session = ['guest_id' => $visitor, 'address_id' => $this->giveTheGuestWhatAGuestCanOwn($visitor)['address']];
        $this->withoutMiddleware();
        $byCard = ['payment_method' => 'hyper_pay', 'payment_platform' => 'web', 'payment_request_from' => 'web'];
        $pay = '/customer/web-payment-request';

        foreach ($this->everyReadingAndCaller($guest) as $case => [$reading, $secret, $isServed]) {
            $payer = 'nobody was asked';
            $this->takenBack($reading, function () use ($secret, $session, $pay, $byCard, $guest, &$payer): TestResponse {
                $response = $this->sending($secret)->withSession($session)->post($pay, $byCard + ['customer_id' => $guest['id']]);
                $payer = DB::table('payment_requests')->sole()->payer_id;

                return $response;
            });
            $this->flushSession();
            $this->assertSame($isServed ? (string) $guest['id'] : null, $payer === null ? null : (string) $payer, "a visitor: {$case}");

            $named = ['guest_id' => $guest['id'], 'address_id' => $address, 'customer_id' => $customer->id, 'is_guest' => 0];
            $answer = $this->takenBack($reading, fn (): TestResponse => $this->sending($secret)->actingAs($customer, 'customer')
                ->postJson($pay, $named + self::BY_CARD_IN_THE_APP));
            $this->assertSame($isServed ? 200 : 403, $answer['status'], "a customer: {$case}: {$answer['body']}");
        }
    }

    // ---- the doors, each with what shows that it opened -----------------------------------------------------------------------------------

    /**
     * @param array<string, int|string> $own
     * @return array<string, array{string, string, array<string, mixed>, Closure(TestResponse): bool}>
     */
    private function doorsToTheCart(int $guestId, array $own): array
    {
        $line = static fn (): ?object => DB::table('carts')->where('id', $own['line'])->first();
        $courier = static fn (): object => DB::table('cart_shippings')->where('cart_group_id', $own['group'])->first();
        $isAdded = static fn (): bool => DB::table('carts')->where(['customer_id' => $guestId, 'product_id' => 7])->exists();
        $isGone = static fn (): bool => $line() === null;
        $isAnswered = static fn (TestResponse $answer): bool => $answer->isOk();

        return [
            'reading it' => ['GET', 'cart', [], static fn (TestResponse $answer): bool => $answer->json('0.id') === $own['line']],
            'adding to it' => ['POST', 'cart/add', ['id' => 7, 'quantity' => 1], $isAdded],
            'changing a quantity' => ['PUT', 'cart/update', ['key' => $own['line'], 'quantity' => 3],
                static fn (): bool => (int) $line()->quantity === 3],
            'leaving a line for later' => ['POST', 'cart/select-cart-items', ['ids' => [$own['line']], 'action' => 'unchecked'],
                static fn (): bool => (int) $line()->is_checked === 0],
            'taking a line out' => ['DELETE', 'cart/remove', ['key' => $own['line']], $isGone],
            'emptying it' => ['DELETE', 'cart/remove-all', ['key' => 1], $isGone],
            'choosing a courier' => ['POST', 'shipping-method/choose-for-order', ['cart_group_id' => $own['group'], 'id' => 2],
                static fn (): bool => (int) $courier()->shipping_method_id === 2],
            'the chosen courier' => ['GET', 'shipping-method/chosen', [],
                static fn (TestResponse $answer): bool => $answer->json('0.cart_group_id') === $own['group']],
            'who delivers it' => ['GET', 'cart/fulfillment-notice', [], $isAnswered],
            'its customs duty' => ['GET', 'cart/customs-duty', [], $isAnswered],
        ];
    }

    private function doorsToTheAddresses(int $guestId, array $own): array
    {
        $phones = static fn (): array => DB::table('shipping_addresses')->where(['customer_id' => $guestId, 'is_guest' => 1])
            ->orderBy('id')->pluck('phone')->all();
        $saved = $phones()[0];
        $new = self::AN_ADDRESS['phone'];

        return [
            'reading them' => ['GET', 'customer/address/list', [], static fn (TestResponse $answer): bool => $answer->json('0.id') === $own['address']],
            'adding one' => ['POST', 'customer/address/add', self::AN_ADDRESS, static fn (): bool => $phones() === [$saved, $new]],
            'changing one' => ['POST', 'customer/address/update', ['id' => $own['address']] + self::AN_ADDRESS,
                static fn (): bool => $phones() === [$new]],
            'deleting one' => ['DELETE', 'customer/address', ['address_id' => $own['address']], static fn (): bool => $phones() === []],
        ];
    }

    private function doorsToTheOrder(int $guestId, array $own): array
    {
        $order = ['order_id' => $own['order']];
        $isTheOrder = static fn (TestResponse $answer): bool => $answer->json('id') === $own['order'];
        $isAnInvoice = static fn (TestResponse $answer): bool => $answer->isOk()
            && array_slice($answer->json(), 0, 4) === array_values(unpack('C*', '%PDF'));

        return [
            'the order' => ['GET', 'customer/order/get-order-by-id', $order, $isTheOrder],
            'its lines' => ['GET', 'customer/order/details', $order, static fn (TestResponse $answer): bool => $answer->json('0.id') === $own['guide']],
            'its parcels' => ['GET', 'customer/order/fulfillments', $order, static fn (TestResponse $answer): bool => $answer->isOk()],
            'its invoice' => ['GET', 'customer/order/generate-invoice', $order, $isAnInvoice],
            'tracking it' => ['GET', 'order/track', $order, $isTheOrder],
            'the steps of its delivery' => ['GET', 'order/track-order-details', $order,
                static fn (TestResponse $answer): bool => $answer->json('history.order_placed.status') === true],
        ];
    }

    /** The code opens the file, and it goes to the address on the order: the id gets a caller as far as asking for one. */
    private function doorsToTheDigitalFile(int $guestId, array $own): array
    {
        Event::fake([DigitalProductOtpVerificationEvent::class]);
        $this->setTheShopsSetting('mail_config', '{"status":1}');
        $isANewCode = static fn (): bool => DB::table('digital_product_otp_verifications')->where('order_details_id', $own['guide'])
            ->value('token') !== self::ONE_TIME_CODE;
        $withTheCode = ['otp' => self::ONE_TIME_CODE, 'order_details_id' => $own['guide'], 'action' => 'download'];

        return [
            'asking for the code' => ['GET', 'customer/order/digital-product-download/' . $own['guide'], [], $isANewCode],
            'asking for it again' => ['POST', 'customer/order/digital-product-download-otp-resend', ['order_details_id' => $own['guide']], $isANewCode],
            'downloading it with the code' => ['GET', 'customer/order/digital-product-download-otp-verify', $withTheCode,
                static fn (TestResponse $answer): bool => $answer->baseResponse instanceof BinaryFileResponse],
        ];
    }

    private function doorsToTheAmountDue(int $guestId, array $own): array
    {
        $isPaidBy = static fn (string $method): bool => DB::table('order_edit_histories')->where('order_id', $own['edited'])
            ->value('order_due_payment_method') === $method;
        $onDelivery = ['order_id' => $own['edited'], 'payment_method' => 'cash_on_delivery', 'bring_change_amount' => 20];
        $byTransfer = ['order_id' => $own['edited'], 'payment_method' => 'offline_payment', 'order_due_payment_note' => 'Paid'] + $this->aTransfer();
        $byCard = ['order_id' => $own['edited'], 'current_currency_code' => 'SAR', 'order_due_payment_note' => ''] + self::BY_CARD_IN_THE_APP;

        return [
            'on delivery' => ['POST', 'edit-order/due-payment-by-cod', $onDelivery, static fn (): bool => $isPaidBy('cash_on_delivery')],
            'by a transfer' => ['POST', 'edit-order/due-payment-by-offline-payment', $byTransfer, static fn (): bool => $isPaidBy('offline_payment')],
            'by card' => ['POST', 'edit-order/due-payment-by-digital-payment', $byCard,
                static fn (TestResponse $answer): bool => $answer->json('redirect_link') !== null && DB::table('payment_requests')->count() === 1],
        ];
    }

    private function doorsToTheCheckout(int $guestId, array $own): array
    {
        $isPlaced = static fn (string $method): bool => DB::table('orders')
            ->where(['customer_id' => $guestId, 'is_guest' => 1, 'shipping_address' => $own['address'], 'payment_method' => $method])->exists();
        $opened = [
            'cash' => static fn (): bool => $isPlaced('cash_on_delivery'),
            'a transfer' => static fn (): bool => $isPlaced('offline_payment'),
            'a card' => static fn (): bool => (int) DB::table('payment_requests')->value('payer_id') === $guestId,
        ];
        $placements = Arr::only($this->placementsTo($own['address']), array_keys($opened));

        return Arr::map($placements, static fn (array $placement, string $payment): array => [
            $placement[0], substr($placement[1], strlen('/api/v1/')), ['billing_address_id' => $own['address']] + $placement[2], $opened[$payment],
        ]);
    }

    private function doorsToThePushToken(int $guestId, array $own): array
    {
        $isMoved = static fn (): bool => DB::table('guest_users')->where('id', $guestId)->value('fcm_token') === 'another-phone';

        return ['moving it to another phone' => ['PUT', 'customer/cm-firebase-token', ['cm_firebase_token' => 'another-phone'], $isMoved]];
    }

    /**
     * Every way the app places an order, each to this address. Who pays is who the request is authenticated as: the `customer_id` and the
     * `is_guest` the app also sends to a card payment are asked for, and decide nothing.
     *
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    private function placementsTo(int $address): array
    {
        $to = ['address_id' => $address];

        return [
            'cash' => ['GET', '/api/v1/customer/order/place', $to],
            'a transfer' => ['POST', '/api/v1/customer/order/place-by-offline-payment', $to + ['payment_note' => 'Paid'] + $this->aTransfer()],
            'a card' => ['POST', '/api/v1/digital-payment', $to + ['customer_id' => 0, 'is_guest' => 0] + self::BY_CARD_IN_THE_APP],
            'the wallet' => ['GET', '/api/v1/customer/order/place-by-wallet', $to],
        ];
    }

    // ---- who asks, and how a door is tried -------------------------------------------------------------------------------------------------

    /**
     * @param array{id: int, secret: string|null} $guest
     * @return array<string, string|null> what a caller who names this guest sends as its secret
     */
    private function callersNaming(array $guest): array
    {
        return ['the guest\'s secret' => $guest['secret'], 'another guest\'s secret' => $this->aNewGuest()['secret'], 'no secret' => null];
    }

    /** @return array<string, array{string, string|null, bool}> case => the reading, what the caller sends, and whether they are the guest */
    private function everyReadingAndCaller(array $guest): array
    {
        $cases = [];
        foreach ($this->callersNaming($guest) as $caller => $secret) {
            foreach (self::READINGS as $reading) {
                $cases["{$reading}, with {$caller}"] = [$reading, $secret, $this->isTheGuest($reading, $secret, $guest)];
            }
        }

        return $cases;
    }

    /** The rule, said once: whom the shop takes for this guest under this reading. */
    private function isTheGuest(string $reading, ?string $secret, array $guest): bool
    {
        return match ($reading) {
            GuestIdentifier::NOT_ASKED => true,
            GuestIdentifier::ASKED_OF_GUESTS_WHO_HOLD_ONE => $guest['secret'] === null || $secret === $guest['secret'],
            GuestIdentifier::ASKED_OF_EVERY_GUEST => $guest['secret'] !== null && $secret === $guest['secret'],
        };
    }

    /**
     * Every door to one kind of the guest's belongings, under every reading, by every caller.
     *
     * @param array<string, string|null> $callers
     */
    private function assertDoors(string $doorsTo, array $guest, array $callers): void
    {
        $doors = $this->{$doorsTo}($guest['id'], $this->giveTheGuestWhatAGuestCanOwn($guest['id']));

        foreach (self::READINGS as $reading) {
            foreach ($doors as $door => [$method, $uri, $parameters, $opened]) {
                foreach ($callers as $caller => $secret) {
                    $hasOpened = false;
                    $request = function () use ($secret, $method, $uri, $parameters, $guest, $opened, &$hasOpened): TestResponse {
                        $response = $this->sending($secret)->json($method, '/api/v1/' . $uri, ['guest_id' => $guest['id']] + $parameters);
                        $hasOpened = $response->getStatusCode() !== 401 && $opened($response);

                        return $response;
                    };
                    $answer = $this->takenBack($reading, $request);
                    $case = "{$reading}: {$door}, with {$caller}: {$answer['status']} {$answer['body']}";

                    $this->assertSame($this->isTheGuest($reading, $secret, $guest), $hasOpened, $case);
                    if (!$hasOpened) {
                        $this->assertSame([401, self::WHAT_A_CALLER_WITHOUT_A_GUEST_IS_TOLD], [$answer['status'], $answer['body']], $case);
                        $this->assertSame([], $answer['written'], "{$case}: something was written");
                    }
                }
            }
        }
    }

    /**
     * What one request is answered and which tables it wrote, under this reading; the shop is put back as it was.
     *
     * @param Closure(): TestResponse $request
     * @return array{status: int, body: string, written: list<string>}
     */
    private function takenBack(string $reading, Closure $request): array
    {
        config(['gcc.identity.guest_id.proof' => $reading]);
        $before = $this->whatTheTablesHold();
        Cache::store('limiter')->flush();

        DB::beginTransaction();
        $response = $request();
        $written = array_keys(array_diff_assoc($this->whatTheTablesHold(), $before));
        DB::rollBack();

        $body = substr((string) $response->baseResponse->getContent(), 0, 400);

        return ['status' => $response->getStatusCode(), 'body' => $body, 'written' => $written];
    }

    /** @return array<string, string> */
    private function whatTheTablesHold(): array
    {
        return Arr::mapWithKeys(
            self::WHAT_A_GUEST_OWNS_IS_IN,
            static fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->toJson()],
        );
    }

    /** The next request, as the app of this caller sends it: the secret in its header, and the customer's token where they have signed in. */
    private function sending(?string $secret, ?User $customer = null): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        if ($customer !== null) {
            $this->asCustomer($customer);
        }

        return $secret === null ? $this : $this->withHeader(GuestIdentifier::HEADER_OF_THE_PROOF, $secret);
    }

    /** @return array{method_id: int, method_informations: string} */
    private function aTransfer(): array
    {
        return ['method_id' => 1, 'method_informations' => base64_encode((string) json_encode(['transaction_number' => 'TX-1']))];
    }

    private function aCustomerWithACart(): User
    {
        $customer = $this->makeCustomer(['wallet_balance' => 1000]);
        $this->cartRow($customer->id, 7, 40);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        return $customer;
    }
}
