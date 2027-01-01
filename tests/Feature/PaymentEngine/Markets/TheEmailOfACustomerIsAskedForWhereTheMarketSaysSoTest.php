<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Enums\Markets\CustomerEmail;
use App\Models\User;
use App\Services\Identity\GuestIdentifier;
use App\Services\Markets\CustomerEmailRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsGuestUsersTable;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/** A market may ask for the customer's e-mail before an order or a payment. The server asks, at every door, and asks nobody whose address it knows. */
class TheEmailOfACustomerIsAskedForWhereTheMarketSaysSoTest extends ApiAddressTestCase
{
    use BuildsGuestUsersTable;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    private const GUEST = 741;

    private const ANOTHER_GUEST = 742;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        foreach (['cash_on_delivery', 'offline_payment', 'digital_payment'] as $method) {
            $this->setSetting($method, '{"status":1}');
        }
        $this->setSetting('wallet_status', '1');
        $this->setSetting('guest_checkout', '1');
        if (!Schema::hasTable('guest_users')) {
            $this->createGuestUsersTable();
        }
        DB::table('guest_users')->insert([['id' => self::GUEST, 'ip_address' => '127.0.0.1'], ['id' => self::ANOTHER_GUEST, 'ip_address' => '10.0.0.9']]);
    }

    private function theMarketSays(?CustomerEmail $rule, string $market = 'SA'): void
    {
        $decided = $rule === null ? [] : [$market => $rule->value];
        $this->setSetting(CustomerEmailRule::SETTING, json_encode($decided, JSON_FORCE_OBJECT));
    }

    private function aCustomerWithoutAnEmail(?string $ofTheAddress = null): array
    {
        $customer = $this->makeCustomer(['email' => '']);
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);

        return [$customer, $this->makeStructuredAddress($this->ids, $customer->id, overrides: ['email' => $ofTheAddress])->id];
    }

    /** @param array<string, mixed> $sent */
    private function askTheApp(User $customer, int $addressId, array $sent = [], string $door = '/api/v1/customer/order/place'): TestResponse
    {
        return $this->asCustomer($customer)->withHeaders(['X-Storefront' => 'SA'])->postJson($door, $sent + ['address_id' => $addressId, 'billing_address_id' => $addressId]);
    }

    /** @param array<string, mixed> $sent */
    private function askTheWebsite(User $customer, int $addressId, string $route, array $sent = [], bool $withoutLeaving = false): TestResponse
    {
        return $this->actingAs($customer, 'customer')
            ->withHeaders(['X-Storefront' => 'SA', 'referer' => url('/checkout-payment')] + ($withoutLeaving ? ['X-Requested-With' => 'XMLHttpRequest'] : []))
            ->withSession(['address_id' => $addressId, 'billing_address_id' => $addressId])
            ->post(route($route), $sent);
    }

    private function assertAsked(TestResponse $answer, ?string $words = null): void
    {
        $answer->assertStatus(403)->assertJsonPath('message', $words ?? translate('write_your_email_address_to_complete_the_order'))->assertJsonPath('errors.0.code', 'customer_email');
        $this->assertSame(0, DB::table('orders')->count());
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function doorsOfTheApp(): array
    {
        $gateway = ['payment_method' => 'myfatoorah', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'amount' => 10];

        return [
            'cash' => ['/api/v1/customer/order/place', []],
            'a transfer' => ['/api/v1/customer/order/place-by-offline-payment', []],
            'the wallet' => ['/api/v1/customer/order/place-by-wallet', []],
            'a gateway' => ['/api/v1/digital-payment', $gateway],
            'money for the wallet' => ['/api/v1/add-to-fund', $gateway],
        ];
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function doorsOfTheWebsite(): array
    {
        $gateway = ['payment_method' => 'myfatoorah', 'payment_platform' => 'web'];

        return [
            'cash' => ['checkout-complete', ['payment_method' => 'cash_on_delivery']],
            'a transfer' => ['offline-payment-checkout-complete', ['payment_method' => 'offline_payment']],
            'the wallet' => ['checkout-complete-wallet', []],
            'a gateway' => ['customer.web-payment-request', $gateway],
            'money for the wallet' => ['customer.add-fund-request', $gateway + ['amount' => 10]],
        ];
    }

    #[DataProvider('doorsOfTheApp')]
    public function test_every_door_of_the_app_asks_and_writes_nothing(string $door, array $sent): void
    {
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
        $this->theMarketSays(CustomerEmail::ALWAYS);

        $this->assertAsked($this->askTheApp($customer, $addressId, $sent, $door));
        $this->assertAsked($this->askTheApp($customer, $addressId, $sent + ['customer_email' => 'not an address'], $door), translate('this_email_address_is_not_written_correctly'));
    }

    #[DataProvider('doorsOfTheWebsite')]
    public function test_every_door_of_the_website_asks_and_writes_nothing(string $route, array $sent): void
    {
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $words = translate('write_your_email_address_to_complete_the_order');

        $this->askTheWebsite($customer, $addressId, $route, $sent)->assertRedirect(url('/checkout-payment'))->assertSessionHas('error', $words)->assertSessionHasErrors('customer_email');
        $this->askTheWebsite($customer, $addressId, $route, $sent, withoutLeaving: true)->assertOk()->assertExactJson(['status' => 0, 'message' => $words, 'code' => 'customer_email']);
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_what_is_typed_goes_with_the_order_and_is_not_asked_for_again(): void
    {
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
        $this->theMarketSays(CustomerEmail::ALWAYS);

        $this->askTheApp($customer, $addressId, ['customer_email' => 'mona@example.test'])->assertOk();

        $this->assertSame('mona@example.test', DB::table('shipping_addresses')->where('id', $addressId)->value('email'));
        $this->assertSame('mona@example.test', json_decode((string) DB::table('orders')->value('shipping_address_data'), true)['email']);
        $this->assertSame('', $customer->fresh()->email, 'the account is signed in to by its address, and nobody proved this one');

        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);
        $this->askTheApp($customer, $addressId)->assertOk();
        $this->assertSame(2, DB::table('orders')->count());
    }

    public function test_an_address_that_is_known_is_used_and_never_written_over(): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail(ofTheAddress: 'saved@example.test');

        $this->askTheApp($customer, $addressId, ['customer_email' => 'other@example.test'])->assertOk();
        $this->assertSame('saved@example.test', DB::table('shipping_addresses')->where('id', $addressId)->value('email'));

        $known = $this->makeCustomer(['phone' => '0559998877']);
        DB::table('carts')->delete();
        $this->fillTheCartFrom(customer: $known, country: 'SA', productId: 1);
        $this->askTheApp($known, $this->makeStructuredAddress($this->ids, $known->id, overrides: ['email' => null])->id)->assertOk();
    }

    public function test_an_address_of_somebody_else_neither_answers_nor_is_written(): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        [$customer] = $this->aCustomerWithoutAnEmail();
        $ofAnother = $this->makeStructuredAddress($this->ids, 9999, overrides: ['email' => 'theirs@example.test'])->id;
        $emptyOfAnother = $this->makeStructuredAddress($this->ids, 9999, overrides: ['email' => null])->id;

        $this->assertAsked($this->askTheApp($customer, $ofAnother));
        $this->askTheApp($customer, $emptyOfAnother, ['customer_email' => 'mona@example.test']);
        $this->assertNull(DB::table('shipping_addresses')->where('id', $emptyOfAnother)->value('email'));
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_a_guest_of_the_app_is_asked_too_and_cannot_lean_on_another_guest(): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $addressId = $this->makeStructuredAddress($this->ids, self::GUEST, true, ['email' => null])->id;
        $ofAnother = $this->makeStructuredAddress($this->ids, self::ANOTHER_GUEST, true, ['email' => 'theirs@example.test'])->id;
        $order = fn (array $sent): TestResponse => $this->withHeaders(['X-Storefront' => 'SA'])->postJson('/api/v1/customer/order/place', $sent + ['guest_id' => self::GUEST, 'is_guest' => 1]);

        $this->assertAsked($order(['address_id' => $addressId]));
        $this->assertAsked($order(['address_id' => $ofAnother]));
        $this->assertNotSame('customer_email', $order(['address_id' => $addressId, 'customer_email' => 'guest@example.test'])->json('errors.0.code'));
        $this->assertSame('guest@example.test', DB::table('shipping_addresses')->where('id', $addressId)->value('email'));
    }

    public function test_naming_the_number_of_a_guest_who_holds_a_secret_neither_uses_nor_writes_their_address(): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $guest = $this->getJson('/api/v1/get-guest-id?keeps_a_secret=1')->assertOk()->json();
        $known = $this->makeStructuredAddress($this->ids, (int) $guest['guest_id'], true, ['email' => 'theirs@example.test'])->id;
        $order = function (array $sent, ?string $secret) use ($guest): TestResponse {
            $this->flushHeaders();

            return $this->withHeaders(['X-Storefront' => 'SA'] + ($secret === null ? [] : [GuestIdentifier::HEADER_OF_THE_PROOF => $secret]))
                ->postJson('/api/v1/customer/order/place', $sent + ['guest_id' => $guest['guest_id'], 'is_guest' => 1]);
        };

        $this->assertNotSame('customer_email', $order(['address_id' => $known], $guest['guest_secret'])->json('errors.0.code'), 'the guest who proves it is not asked again');
        $this->assertNotSame(200, $order(['address_id' => $known], null)->status());

        DB::table('shipping_addresses')->where('id', $known)->update(['email' => null]);
        $order(['address_id' => $known, 'customer_email' => 'stranger@example.test'], null);
        $this->assertNull(DB::table('shipping_addresses')->where('id', $known)->value('email'));
    }

    public function test_a_market_that_decided_nothing_or_that_it_is_not_required_asks_nobody(): void
    {
        foreach ([null, CustomerEmail::NOT_REQUIRED] as $rule) {
            DB::table('carts')->delete();
            [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
            $this->theMarketSays($rule);
            $this->askTheApp($customer, $addressId, ['customer_email' => 'mona@example.test'])->assertOk();
            $this->assertNull(DB::table('shipping_addresses')->where('id', $addressId)->value('email'), 'nothing is read or kept where nothing is asked');
            $customer->delete();
        }

        $this->theMarketSays(CustomerEmail::ALWAYS, market: 'KW');
        DB::table('carts')->delete();
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
        $this->askTheApp($customer, $addressId)->assertOk();
    }

    public function test_only_the_gateways_that_need_it_ask_where_the_market_says_so(): void
    {
        $this->theMarketSays(CustomerEmail::WHEN_THE_WAY_TO_PAY_NEEDS_IT);
        [$customer, $addressId] = $this->aCustomerWithoutAnEmail();
        $pay = fn (string $gateway): TestResponse => $this->askTheApp($customer, $addressId, ['payment_method' => $gateway, 'payment_platform' => 'app', 'payment_request_from' => 'app'], '/api/v1/digital-payment');

        foreach (CustomerEmailRule::GATEWAYS_THAT_NEED_IT as $gateway) {
            $this->assertAsked($pay($gateway));
        }
        $this->assertNotSame('customer_email', $pay('myfatoorah')->json('errors.0.code'));
        $this->askTheApp($customer, $addressId)->assertOk();
    }

    public function test_no_door_that_places_an_order_or_starts_a_payment_is_without_the_question(): void
    {
        $asks = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => in_array('storefront.email', (array) $route->middleware(), true))
            ->map(static fn ($route): string => implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri())->sort()->values()->all();

        $this->assertSame([
            'GET api/v1/customer/order/place', 'GET api/v1/customer/order/place-by-wallet', 'POST api/v1/add-to-fund', 'POST api/v1/customer/order/place',
            'POST api/v1/customer/order/place-by-offline-payment', 'POST api/v1/customer/order/place-by-wallet', 'POST api/v1/digital-payment', 'POST checkout-complete',
            'POST checkout-complete-wallet', 'POST customer/customer-add-fund-request', 'POST customer/web-payment-request', 'POST offline-payment-checkout-complete',
        ], $asks);
    }
}
