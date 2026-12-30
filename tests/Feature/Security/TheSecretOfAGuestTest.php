<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\GuestMiddleware;
use App\Models\GuestUser;
use App\Models\User;
use App\Services\Identity\GuestIdentifier;
use App\Utils\CartManager;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAGuestOfTheApp;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * The life of the secret that proves a caller is the guest they name (A2-07): who is told one, once and in which answer; whose guest holds one
 * that nobody is told; what the shop keeps of it; and what is served while the shop can keep none, because its column is not there yet.
 *
 * What the secret opens, door by door and reading by reading, is {@see AGuestIdOpensNothingWithoutItsSecretTest}.
 */
class TheSecretOfAGuestTest extends ApiAddressTestCase
{
    use BuildsAGuestOfTheApp;
    use KeepsOrderDebugLogClean;

    private const READINGS = [
        GuestIdentifier::NOT_ASKED, GuestIdentifier::ASKED_OF_GUESTS_WHO_HOLD_ONE, GuestIdentifier::ASKED_OF_EVERY_GUEST,
    ];

    private const NEW_GUEST = '/api/v1/get-guest-id';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheShopOfAGuest();
        $this->rememberOrderDebugLog();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        $this->removeTheFilesOfTheShop();

        parent::tearDown();
    }

    // ---- who is told one -------------------------------------------------------------------------------------------------------------------

    /** Given whatever the setting says, so that guests are ready before anybody is asked. */
    public function test_an_app_that_can_keep_a_secret_is_told_one_with_its_id_and_the_shop_keeps_only_its_hash(): void
    {
        $told = [];
        foreach (self::READINGS as $reading) {
            $this->read($reading);

            $answer = $this->getJson(self::NEW_GUEST . '?keeps_a_secret=1')->assertOk();
            $secret = $answer->json('guest_secret');
            $guest = (array) DB::table('guest_users')->where('id', $answer->json('guest_id'))->first();

            $this->assertSame(['guest_id', 'guest_secret'], array_keys($answer->json()), $reading);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret, "{$reading}: thirty-two random bytes");
            $this->assertSame(hash('sha256', $secret), $guest['secret_hash'], $reading);
            $this->assertNotContains($secret, $guest, $reading);
            $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'), "{$reading}: no cache keeps it");
            $told[] = $secret;
        }

        $this->assertCount(count(self::READINGS), array_unique($told), 'one secret is one guest\'s');
        // The app has the name of the header in a repository of its own, so here it is written out.
        $this->getJson('/api/v1/cart?guest_id=' . $guest['id'], ['X-Guest-Secret' => $secret])->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function whatABuildThatKeepsNoSecretSends(): array
    {
        return ['nothing' => [''], 'a no' => ['?keeps_a_secret=0'], 'an empty word' => ['?keeps_a_secret='], 'another name' => ['?guest_secret=1']];
    }

    #[DataProvider('whatABuildThatKeepsNoSecretSends')]
    public function test_every_other_caller_is_answered_as_they_always_were(string $query): void
    {
        foreach (self::READINGS as $reading) {
            $this->read($reading);

            $answer = $this->getJson(self::NEW_GUEST . $query)->assertOk();

            $this->assertSame(['guest_id'], array_keys($answer->json()), $reading);
            $this->assertStringNotContainsString('no-store', (string) $answer->headers->get('Cache-Control'), $reading);
            $this->assertNull(DB::table('guest_users')->where('id', $answer->json('guest_id'))->value('secret_hash'), $reading);
        }
    }

    /** The first guest of a shop is given 1, which is also what older builds send where they mean nobody in particular. */
    public function test_the_id_older_builds_send_for_nobody_in_particular_never_holds_a_secret(): void
    {
        $this->createGuestUsersTable();
        $this->read(GuestIdentifier::NOT_ASKED);

        $guest = $this->aNewGuest();

        $this->assertGreaterThan(1, $guest['id']);
        $this->assertSame([1 => false, $guest['id'] => true], $this->whichGuestsHoldASecret());
        foreach (array_combine(self::READINGS, [200, 200, 401]) as $reading => $status) {
            $this->read($reading);
            $this->assertSame($status, $this->getJson('/api/v1/cart?guest_id=1')->getStatusCode(), $reading);
        }
    }

    // ---- the guest nobody is told the secret of ----------------------------------------------------------------------------------------------

    public function test_a_visitor_of_the_website_is_proven_by_their_session_and_their_id_opens_nothing_over_the_api(): void
    {
        foreach (self::READINGS as $reading) {
            $this->read($reading);
            $isAsked = $reading !== GuestIdentifier::NOT_ASKED;

            $visitor = $this->aNewVisitorOfTheWebsite();
            $line = $this->giveTheGuestWhatAGuestCanOwn($visitor)['line'];

            $this->assertSame($isAsked, $this->whichGuestsHoldASecret()[$visitor], $reading);
            $this->assertSame($isAsked ? 401 : 200, $this->getJson('/api/v1/cart?guest_id=' . $visitor)->getStatusCode(), $reading);

            $this->withoutMiddleware()->withSession(['guest_id' => $visitor])
                ->postJson('/cart/updateQuantity-guest', ['key' => $line, 'quantity' => 3]);
            $this->assertSame(3, (int) DB::table('carts')->where('id', $line)->value('quantity'), "{$reading}: their session is the proof");
            $this->withMiddleware()->flushSession();
        }
    }

    /** The two places where the website itself names its visitor by their id: the form that says who pays, and the sign-in that takes their cart along. */
    public function test_a_visitor_of_the_website_pays_as_themselves_and_takes_their_cart_into_their_account(): void
    {
        $byCard = ['payment_method' => 'hyper_pay', 'payment_platform' => 'web', 'payment_request_from' => 'web'];

        foreach (self::READINGS as $position => $reading) {
            $this->read($reading);
            $visitor = $this->aNewVisitorOfTheWebsite();
            $own = $this->giveTheGuestWhatAGuestCanOwn($visitor);
            $customer = $this->makeCustomer(['email' => "visitor{$position}@example.test", 'phone' => "05512341{$position}0"]);

            $this->withoutMiddleware()->withSession(['guest_id' => $visitor, 'address_id' => $own['address']])
                ->post('/customer/web-payment-request', $byCard + ['customer_id' => $visitor]);
            $this->assertSame(1, DB::table('payment_requests')->where('payer_id', $visitor)->count(), $reading);

            $this->actingAs($customer, 'customer');
            CartManager::cartListSessionToDatabase();
            $line = DB::table('carts')->where('id', $own['line'])->first();
            $this->assertSame([$customer->id, 0], [(int) $line->customer_id, (int) $line->is_guest], $reading);
            $this->app['auth']->forgetGuards();
            $this->withMiddleware()->flushSession();
        }
    }

    // ---- the platform's own requests, which carry no header -------------------------------------------------------------------------------------

    /** @return array<string, array{bool}> */
    public static function whoPays(): array
    {
        return ['the guest' => [false], 'a customer whose build names a guest' => [true]];
    }

    /** The proof is asked where the payment starts. What the gateway reports is settled from the stored payment, by a request that names nobody. */
    #[DataProvider('whoPays')]
    public function test_a_payment_is_settled_in_every_reading_though_the_gateway_sends_no_secret(bool $isSignedIn): void
    {
        foreach (self::READINGS as $position => $reading) {
            $this->read($reading);
            $guest = $this->aNewGuest();
            $own = $this->giveTheGuestWhatAGuestCanOwn($guest['id']);
            $payer = $isSignedIn ? $this->aCustomerWithACart("payer{$position}@example.test", "05512340{$position}0") : null;
            $address = $payer === null ? $own['address'] : $this->makeLegacyAddress($payer->id)->id;
            $orders = DB::table('orders')->where(['customer_id' => $payer?->id ?? $guest['id'], 'transaction_ref' => 'TX-' . $position]);

            $payment = $this->startAPayment($guest, $address, $payer);
            $this->assertSame(0, $orders->count(), $reading);
            $this->app->instance('request', Request::create('/payment/hyperpay/callback'));
            digital_payment_success(['is_paid' => 1, 'transaction_id' => 'TX-' . $position] + (array) $payment);

            $this->assertSame([$address], $orders->pluck('shipping_address')->map(static fn (mixed $id): int => (int) $id)->all(), $reading);
        }
    }

    /** The question is asked of every line of a cart, and the guest is read for the first of them. */
    public function test_a_request_reads_its_guest_once_however_many_lines_the_cart_holds(): void
    {
        $this->read(GuestIdentifier::ASKED_OF_EVERY_GUEST);
        config(['gcc.identity.guest_id.must_be_issued' => true]);
        $guest = $this->aNewGuest();
        $line = (array) DB::table('carts')->find($this->giveTheGuestWhatAGuestCanOwn($guest['id'])['line']);
        DB::table('carts')->insert(['id' => null, 'product_id' => 7, 'price' => 40] + $line);
        $this->withHeader(GuestIdentifier::HEADER_OF_THE_PROOF, $guest['secret'])->getJson('/api/v1/cart?guest_id=' . $guest['id'])->assertJsonCount(2);

        DB::enableQueryLog();
        $this->getJson('/api/v1/cart?guest_id=' . $guest['id'])->assertOk();
        $reads = array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_contains($query, 'guest_users'));

        $this->assertCount(1, $reads);
    }

    // ---- where it never appears --------------------------------------------------------------------------------------------------------------

    public function test_the_secret_and_its_hash_are_in_no_log_no_other_answer_and_no_array_of_the_guest(): void
    {
        $said = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $entry) use (&$said): void {
            $said[] = $entry->message . print_r($entry->context, true);
        });
        $this->read(GuestIdentifier::ASKED_OF_EVERY_GUEST);
        $guest = $this->aNewGuest();
        $own = $this->giveTheGuestWhatAGuestCanOwn($guest['id']);
        $hash = DB::table('guest_users')->where('id', $guest['id'])->value('secret_hash');

        $requests = [
            ['GET', '/api/v1/cart', []], ['GET', '/api/v1/customer/address/list', []],
            ['PUT', '/api/v1/customer/cm-firebase-token', ['cm_firebase_token' => 'another-phone']],
            ['GET', '/api/v1/customer/order/get-order-by-id', ['order_id' => $own['order']]],
            ['GET', '/api/v1/customer/order/place', ['address_id' => $own['address']]],
            ['GET', '/api/v1/no-such-route', []],
        ];
        foreach ($requests as [$method, $uri, $parameters]) {
            $answer = $this->withHeader(GuestIdentifier::HEADER_OF_THE_PROOF, $guest['secret'])
                ->json($method, $uri, ['guest_id' => $guest['id']] + $parameters);
            $said[] = $answer->headers . $answer->getContent();
        }
        report(new RuntimeException('Something the shop records with the request that caused it.'));
        $model = GuestUser::query()->findOrFail($guest['id']);
        $said[] = $model->toJson();

        $this->assertArrayNotHasKey('secret_hash', $model->toArray());
        $this->assertStringContainsString('Something the shop records', implode($said), 'the log is read');
        foreach ([$guest['secret'], $hash] as $kept) {
            $this->assertStringNotContainsString($kept, implode($said));
        }
    }

    // ---- a guest the caller cannot prove, beside a caller who is somebody already --------------------------------------------------------------

    /** Input is read from the body first and from the address of the request after it, so a guest is taken out of both. */
    public function test_a_guest_the_caller_cannot_prove_is_taken_out_of_the_whole_request_and_a_proven_one_is_left(): void
    {
        $guest = $this->aNewGuest();
        $named = ['guest_id' => $guest['id'], 'quantity' => 1];

        foreach (self::READINGS as $reading) {
            foreach (['a wrong secret' => str_repeat('0', 64), 'its secret' => $guest['secret']] as $case => $secret) {
                $this->read($reading);
                $request = Request::create('/any?guest_id=' . $guest['id'], 'POST', $named);
                $request->headers->set(GuestIdentifier::HEADER_OF_THE_PROOF, $secret);
                $this->app->instance('request', $request);

                app(GuestIdentifier::class)->forgetAGuestTheCallerCannotProve(request: $request);

                $isLeft = $reading === GuestIdentifier::NOT_ASKED || $case === 'its secret';
                $this->assertSame($isLeft ? $named : ['quantity' => 1], $request->all(), "{$reading}, with {$case}");
                $this->assertSame($isLeft, $request['guest_id'] !== null, "{$reading}, with {$case}");
            }
        }
    }

    // ---- the setting and the column --------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{mixed}> */
    public static function readingsNobodyWrote(): array
    {
        return [
            'nothing' => [null], 'an empty word' => [''], 'a yes' => [true], 'another word' => ['asked'],
            'another case' => ['ASKED_OF_EVERY_GUEST'], 'a list' => [['asked_of_every_guest']],
        ];
    }

    #[DataProvider('readingsNobodyWrote')]
    public function test_a_reading_the_shop_does_not_know_is_the_one_it_ships_with(mixed $reading): void
    {
        $this->read($reading);
        $guest = $this->aNewGuest();

        $this->assertSame(GuestIdentifier::A_NUMBER_ALONE_OPENS_LITTLE, app(GuestIdentifier::class)->proofAsked());
        $this->assertSame(401, $this->getJson('/api/v1/cart?guest_id=' . $guest['id'])->getStatusCode());
    }

    public function test_the_shop_ships_with_guests_protected(): void
    {
        $this->assertNull(config('gcc.identity.guest_id.proof'));
        $this->assertSame(GuestIdentifier::A_NUMBER_ALONE_OPENS_LITTLE, app(GuestIdentifier::class)->proofAsked());
        $this->assertTrue(app(GuestIdentifier::class)->isUnguessable());
    }

    /** A server is updated before its migration runs, and answers requests in between. */
    public function test_until_the_column_is_there_no_guest_holds_a_secret_and_nobody_is_asked_for_one(): void
    {
        $this->createGuestUsersTable(keepsSecrets: false);

        foreach (self::READINGS as $reading) {
            $this->read($reading);
            $answer = $this->getJson(self::NEW_GUEST . '?keeps_a_secret=1')->assertOk()->json();
            $visitor = $this->aNewVisitorOfTheWebsite();

            $this->assertSame(['guest_id'], array_keys($answer), $reading);
            foreach ([$answer['guest_id'], $visitor] as $guest) {
                $line = $this->giveTheGuestWhatAGuestCanOwn($guest)['line'];
                $this->assertSame($line, $this->getJson('/api/v1/cart?guest_id=' . $guest)->assertOk()->json('0.id'), $reading);
            }
        }

        $this->theMigrationOfTheGuestsSecret()->up();
        $this->assertNotNull($this->aNewGuest()['secret'], 'the process that was serving before the migration notices it');
    }

    public function test_the_migration_adds_one_column_once_and_is_not_rolled_back_over_a_guest_who_holds_a_secret(): void
    {
        $this->createGuestUsersTable(keepsSecrets: false);
        $before = Schema::getColumnListing('guest_users');
        $migration = $this->theMigrationOfTheGuestsSecret();

        $migration->up();
        $migration->up();
        $this->assertSame([...$before, 'secret_hash'], Schema::getColumnListing('guest_users'));

        $guest = $this->aNewGuest();
        $refused = null;
        try {
            $migration->down();
        } catch (RuntimeException $refusal) {
            $refused = $refusal->getMessage();
        }
        $this->assertStringContainsString('Guests hold a secret', (string) $refused);
        $this->assertTrue($this->whichGuestsHoldASecret()[$guest['id']], 'and nothing was lost');

        DB::table('guest_users')->update(['secret_hash' => null]);
        $migration->down();
        $migration->down();
        $this->assertSame($before, Schema::getColumnListing('guest_users'));

        Schema::drop('guest_users');
        $migration->up();
        $migration->down();
        $this->assertFalse(Schema::hasTable('guest_users'), 'a shop without the table is not given one');
    }

    // ---- helpers --------------------------------------------------------------------------------------------------------------------------------

    private function read(mixed $reading): void
    {
        config(['gcc.identity.guest_id.proof' => $reading]);
    }

    /** @return array<int, bool> guest id => whether it holds a secret */
    private function whichGuestsHoldASecret(): array
    {
        return DB::table('guest_users')->orderBy('id')->pluck('secret_hash', 'id')->map(static fn (?string $hash): bool => $hash !== null)->all();
    }

    /** What the storefront's middleware puts into the session of somebody who has just arrived. */
    private function aNewVisitorOfTheWebsite(): int
    {
        session()->forget('guest_id');
        app(GuestMiddleware::class)->handle(Request::create('/'), static fn (): null => null);
        $visitor = (int) session('guest_id');
        session()->forget('guest_id');

        return $visitor;
    }

    private function aCustomerWithACart(string $email, string $phone): User
    {
        $customer = $this->makeCustomer(['email' => $email, 'phone' => $phone]);
        $this->cartRow($customer->id, 7, 40);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        return $customer;
    }

    /** A card payment the way the app starts one, by the guest or by a customer who names the guest beside their token. */
    private function startAPayment(array $guest, int $address, ?User $payer): object
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $caller = $payer === null ? $this : $this->asCustomer($payer);
        $caller->withHeader(GuestIdentifier::HEADER_OF_THE_PROOF, $guest['secret'])->postJson('/api/v1/digital-payment', [
            'guest_id' => $guest['id'], 'customer_id' => $payer?->id ?? $guest['id'], 'is_guest' => $payer === null ? 1 : 0, 'address_id' => $address,
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app',
        ])->assertOk();

        return DB::table('payment_requests')->where('payer_id', $payer?->id ?? $guest['id'])->sole();
    }
}
