<?php

namespace Tests\Feature\Checkout;

use App\Exceptions\CheckoutRefusedException;
use App\Http\Controllers\Customer\PaymentController;
use App\Http\Controllers\RestAPI\v1\OrderController;
use App\Http\Controllers\Web\WebController;
use App\Models\User;
use App\Services\Checkout\TriesAtCheckout;
use App\Services\Checkout\WaysToPay;
use App\Services\Monitoring\VisitorsBehindOneServer;
use App\Traits\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * What the panel switches off is off at every door that takes an order, starts a payment or pays the balance of an order, and the app and the website are
 * each told so in the shape they show. The same doors take no more orders and coupon tries from one customer or one address than the operator allows.
 */
class EveryOrderDoorObeysTheWaysToPayTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    private const SETTINGS = ['cash_on_delivery' => '{"status":%d}', 'offline_payment' => '{"status":%d}', 'digital_payment' => '{"status":%d}', 'wallet' => '%d'];

    private const CLOSED_GATEWAY = 'stripe';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        foreach (array_keys(self::SETTINGS) as $method) {
            $this->switchTo($method, isOn: true);
        }
        $this->setSetting('guest_checkout', '1');
        if (!Schema::hasTable('addon_settings')) {
            Schema::create('addon_settings', static function ($table): void {
                $table->string('id')->primary();
                $table->string('key_name')->nullable();
                $table->text('live_values')->nullable();
                $table->text('test_values')->nullable();
                $table->string('settings_type')->nullable();
                $table->string('mode')->default('test');
                $table->boolean('is_active')->default(1);
                $table->text('additional_data')->nullable();
                $table->timestamps();
            });
        }
    }

    private function switchTo(string $method, bool $isOn): void
    {
        $this->setSetting($method === 'wallet' ? 'wallet_status' : $method, sprintf(self::SETTINGS[$method], (int) $isOn));
    }

    /** @return array<string, array{string, string, string, array<string, mixed>}> the way to pay, the verb, the address, what is sent */
    public static function doorsOfTheApp(): array
    {
        $order = '/api/v1/customer/order/';
        $balance = '/api/v1/edit-order/due-payment-by-';
        $gateway = ['payment_method' => 'myfatoorah', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'order_id' => 1, 'current_currency_code' => 'SAR', 'amount' => 10];

        return [
            'cash, the address old apps use' => ['cash_on_delivery', 'GET', $order . 'place', []],
            'cash' => ['cash_on_delivery', 'POST', $order . 'place', []],
            'a transfer' => ['offline_payment', 'POST', $order . 'place-by-offline-payment', []],
            'the wallet, the address old apps use' => ['wallet', 'GET', $order . 'place-by-wallet', []],
            'the wallet' => ['wallet', 'POST', $order . 'place-by-wallet', []],
            'a gateway' => ['digital_payment', 'POST', '/api/v1/digital-payment', $gateway],
            'money for the wallet' => ['digital_payment', 'POST', '/api/v1/add-to-fund', $gateway],
            'a balance in cash' => ['cash_on_delivery', 'POST', $balance . 'cod', ['order_id' => 1, 'payment_method' => 'cash_on_delivery']],
            'a balance by transfer' => ['offline_payment', 'POST', $balance . 'offline-payment', ['order_id' => 1, 'payment_method' => 'offline_payment', 'method_id' => 1]],
            'a balance by gateway' => ['digital_payment', 'POST', $balance . 'digital-payment', $gateway],
            'a balance from the wallet' => ['wallet', 'POST', $balance . 'wallet', ['order_id' => 1, 'payment_method' => 'wallet']],
        ];
    }

    /** @return array<string, array{string, string, array<string, mixed>}> the way to pay, the route, what is sent */
    public static function doorsOfTheWebsite(): array
    {
        $gateway = ['payment_method' => 'myfatoorah', 'payment_platform' => 'web'];

        return [
            'cash' => ['cash_on_delivery', 'checkout-complete', ['payment_method' => 'cash_on_delivery']],
            'a transfer' => ['offline_payment', 'offline-payment-checkout-complete', ['payment_method' => 'offline_payment']],
            'the wallet' => ['wallet', 'checkout-complete-wallet', []],
            'a gateway' => ['digital_payment', 'customer.web-payment-request', $gateway],
            'money for the wallet' => ['digital_payment', 'customer.add-fund-request', $gateway + ['amount' => 10]],
            'a balance in cash' => ['cash_on_delivery', 'customer.customer-order-edit-pay-amount', ['order_id' => 1, 'payment_method' => 'cash_on_delivery', 'payment_platform' => 'web']],
            'a balance by transfer' => ['offline_payment', 'customer.customer-order-edit-pay-amount', ['order_id' => 1, 'payment_method' => 'offline_payment', 'method_id' => 1, 'payment_platform' => 'web']],
            'a balance by gateway' => ['digital_payment', 'customer.customer-order-edit-pay-amount', $gateway + ['order_id' => 1]],
            'a balance from the wallet' => ['wallet', 'customer.customer-order-edit-pay-amount', ['order_id' => 1, 'payment_method' => 'wallet', 'payment_platform' => 'web']],
        ];
    }

    private function wordsFor(string $method): string
    {
        return $method === 'wallet' ? translate('wallet_is_deactivated') : translate('this_payment_method_is_not_available_now');
    }

    private function aCustomerWithABasket(array $line = []): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);
        DB::table('carts')->update($line + ['product_type' => 'physical']);

        return $customer;
    }

    private function askTheApp(User $customer, string $verb, string $address, array $sent): TestResponse
    {
        return $this->asCustomer($customer)->withHeaders(['X-Storefront' => 'SA'])->json($verb, $address, $sent);
    }

    private function askTheWebsite(User $customer, string $route, array $sent, bool $withoutLeaving = false): TestResponse
    {
        $addressId = $this->makeStructuredAddress($this->ids, $customer->id)->id;

        return $this->actingAs($customer, 'customer')
            ->withHeaders(['X-Storefront' => 'SA', 'referer' => url('/checkout-payment')] + ($withoutLeaving ? ['X-Requested-With' => 'XMLHttpRequest'] : []))
            ->withSession(['address_id' => $addressId, 'billing_address_id' => $addressId])
            ->post(route($route), $sent);
    }

    #[DataProvider('doorsOfTheApp')]
    public function test_a_way_to_pay_that_is_switched_off_is_refused_to_the_app_in_words_it_shows(string $method, string $verb, string $address, array $sent): void
    {
        $customer = $this->aCustomerWithABasket();
        $this->switchTo($method, isOn: false);

        $this->askTheApp($customer, $verb, $address, $sent)
            ->assertStatus(403)
            ->assertJsonPath('message', $this->wordsFor($method))
            ->assertJsonPath('errors.0.message', $this->wordsFor($method));
        $this->assertSame(0, DB::table('orders')->count());
    }

    #[DataProvider('doorsOfTheApp')]
    public function test_the_same_door_is_open_while_it_is_switched_on(string $method, string $verb, string $address, array $sent): void
    {
        $answer = $this->askTheApp($this->aCustomerWithABasket(), $verb, $address, $sent);

        $this->assertNotContains($answer->getStatusCode(), [404, 405]);
        $this->assertNotSame($this->wordsFor($method), $answer->json('message'));
    }

    #[DataProvider('doorsOfTheWebsite')]
    public function test_a_way_to_pay_that_is_switched_off_is_refused_on_the_website(string $method, string $route, array $sent): void
    {
        $customer = $this->aCustomerWithABasket();
        $this->switchTo($method, isOn: false);

        $this->askTheWebsite($customer, $route, $sent)->assertRedirect(url('/checkout-payment'))->assertSessionHas('error', $this->wordsFor($method));
        $this->askTheWebsite($customer, $route, $sent, withoutLeaving: true)->assertOk()->assertJson(['status' => 0, 'message' => $this->wordsFor($method)]);
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_a_gateway_that_is_switched_off_starts_no_payment_while_others_do(): void
    {
        DB::table('addon_settings')->insert(['id' => 'a', 'key_name' => self::CLOSED_GATEWAY, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 0]);
        $sent = ['payment_method' => self::CLOSED_GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app'];

        $this->askTheApp($this->aCustomerWithABasket(), 'POST', '/api/v1/digital-payment', $sent)
            ->assertStatus(403)->assertJsonPath('message', translate('this_payment_method_is_not_available_now'));
    }

    public function test_a_shop_that_sells_to_no_guests_takes_no_order_of_one_by_any_door(): void
    {
        $this->setSetting('guest_checkout', '0');
        Schema::dropIfExists('guest_users');
        if (!class_exists(\CreateGuestUsersTable::class, false)) {
            require database_path('migrations/2023_08_12_215346_create_guest_users_table.php');
        }
        (new \CreateGuestUsersTable())->up();
        $guestId = DB::table('guest_users')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $gateway = ['payment_method' => 'myfatoorah', 'payment_platform' => 'app', 'payment_request_from' => 'app'];

        foreach ([['GET', 'customer/order/place', []], ['POST', 'customer/order/place', []], ['POST', 'customer/order/place-by-offline-payment', []], ['POST', 'digital-payment', $gateway]] as [$verb, $address, $sent]) {
            $this->withHeaders(['X-Storefront' => 'SA'])->json($verb, '/api/v1/' . $address . '?guest_id=' . $guestId, $sent)
                ->assertStatus(403)->assertJsonPath('message', translate('please_login_your_account'));
        }
        foreach (['checkout-complete' => 'cash_on_delivery', 'offline-payment-checkout-complete' => 'offline_payment', 'customer.web-payment-request' => 'myfatoorah'] as $route => $method) {
            $this->withSession(['guest_id' => $guestId, 'address_id' => 1])->from('/checkout-payment')
                ->post(route($route), ['payment_method' => $method, 'payment_platform' => 'web'])
                ->assertRedirect(url('/checkout-payment'))->assertSessionHas('error', translate('please_login_your_account'));
        }
    }

    public function test_a_shop_that_never_said_which_ways_it_takes_has_switched_none_off(): void
    {
        DB::table('business_settings')->whereIn('type', ['cash_on_delivery', 'offline_payment', 'digital_payment', 'wallet_status', 'guest_checkout'])->delete();
        clearWebConfigCacheKeys();

        foreach (['cash_on_delivery', 'offline_payment', 'digital_payment', 'wallet', 'myfatoorah'] as $method) {
            app(WaysToPay::class)->assertMayPayANewOrder(method: $method, isAGuest: true, cartGroupIds: []);
        }
        $this->addToAssertionCount(1);
    }

    public function test_one_customer_and_one_address_order_no_oftener_than_the_operator_allows(): void
    {
        $this->setSetting('checkout_orders_per_customer', '5');
        $first = $this->aCustomerWithABasket();
        $answers = array_map(fn (): int => $this->askTheApp($first, 'POST', '/api/v1/customer/order/place', [])->getStatusCode(), range(1, 5));

        $this->assertNotContains(429, $answers);
        $refused = $this->askTheApp($first, 'GET', '/api/v1/customer/order/place', [])->assertStatus(429)->assertJsonPath('message', translate('too_many_requests_in_a_short_time'));
        $this->assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        $this->assertNotSame(429, $this->askTheApp($this->aCustomerWithABasket(), 'POST', '/api/v1/customer/order/place', [])->getStatusCode(), 'somebody else at the same address');

        $this->travel(11)->minutes();
        $this->assertNotSame(429, $this->askTheApp($first, 'POST', '/api/v1/customer/order/place', [])->getStatusCode());
    }

    public function test_one_customer_tries_no_more_coupons_than_the_operator_allows(): void
    {
        $this->setSetting('checkout_coupons_per_customer', '5');
        $customer = $this->aCustomerWithABasket();
        $byTheApp = fn (User $who): TestResponse => $this->askTheApp($who, 'GET', '/api/v1/coupon/apply?code=NOTHING', []);

        foreach (range(1, 5) as $time) {
            $this->assertSame(202, $byTheApp($customer)->getStatusCode(), (string) $time);
        }
        $byTheApp($customer)->assertStatus(429);
        $this->askTheWebsite($customer, 'coupon.apply', ['code' => 'NOTHING'], withoutLeaving: true)
            ->assertOk()->assertJson(['status' => 0, 'messages' => [translate('too_many_requests_in_a_short_time')]]);
        $this->assertSame(202, $byTheApp($this->aCustomerWithABasket())->getStatusCode());
    }

    /** Behind a server nobody named every customer has one address. What a request says of itself opens nothing: the shop learns it from its own people. */
    public function test_the_customers_behind_one_server_do_not_shut_each_other_out(): void
    {
        config(['trustedproxy.proxies' => null]);
        $this->setSetting('checkout_orders_per_address', '50');
        $places = static function (int $orders): int {
            $request = Request::create('/checkout-complete', 'POST');
            $request->headers->set('X-Forwarded-For', '203.0.113.9');
            for ($placed = 0; $placed < $orders; $placed++) {
                try {
                    app(TriesAtCheckout::class)->countAnOrder(request: $request);
                } catch (CheckoutRefusedException) {
                    break;
                }
            }

            return $placed;
        };

        $this->assertSame(50, $places(60), 'a header alone widens nothing');

        $this->travel(11)->minutes();
        $ofThePanel = Request::create('/admin/dashboard');
        $ofThePanel->headers->set('X-Forwarded-For', '203.0.113.9');
        app(VisitorsBehindOneServer::class)->learnFrom(request: $ofThePanel);

        $this->assertSame(60, $places(60));
        $this->assertSame(50 * VisitorsBehindOneServer::AS_MANY_AS - 60, $places(2000), 'and there is an end to it');
    }

    public function test_the_shipped_figures_are_far_above_what_a_person_does_by_hand(): void
    {
        $customer = $this->aCustomerWithABasket();

        foreach (range(1, 20) as $time) {
            $this->assertNotSame(429, $this->askTheApp($customer, 'POST', '/api/v1/customer/order/place', [])->getStatusCode(), (string) $time);
        }
    }

    /** A door that is added beside these and asks nobody is caught here: every method that writes an order or starts a payment names the service. */
    public function test_the_address_that_writes_passes_every_gate_of_the_one_the_old_apps_use(): void
    {
        foreach (['place', 'place-by-wallet'] as $address) {
            [$reading, $writing] = array_map(
                static fn (string $verb): array => Route::getRoutes()->match(Request::create("/api/v1/customer/order/{$address}", $verb))->gatherMiddleware(),
                ['GET', 'POST'],
            );

            $this->assertSame([], array_diff($reading, $writing), $address);
            $this->assertContains('storefront.sellable', $writing, $address);
        }
    }

    public function test_every_handler_that_writes_an_order_or_starts_a_payment_asks_the_one_service(): void
    {
        $silent = [];
        foreach ([OrderController::class, WebController::class, PaymentController::class, Payment::class] as $class) {
            foreach ((new ReflectionClass($class))->getMethods() as $method) {
                $words = $method->getFileName() === (new ReflectionClass($class))->getFileName() ? $this->bodyOf($method) : '';
                $writes = preg_match('/OrderManager::generateOrder\(|new PaymentRequest\(\)|getCustomerPaymentRequest\(\$request, \$/', $words) === 1 && $method->getName() !== 'getCustomerPaymentRequest';
                if ($writes && !str_contains($words, 'WaysToPay::class') && !str_contains($words, '$this->assertMayOrder(')) {
                    $silent[] = class_basename($class) . '::' . $method->getName();
                }
            }
        }

        $this->assertSame([], $silent);
    }

    private function bodyOf(ReflectionMethod $method): string
    {
        return implode('', array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }
}
