<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Payments\WayBackFromAPayment;
use App\Traits\Processor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

/** After a payment a customer lands on the shop, the page believes only what the shop wrote into the address, and nothing left over from old gateways stands open. */
class ACustomerComesBackFromAPaymentToTheShopAloneTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: bool}> */
    public static function addresses(): iterable
    {
        yield 'the page of the website' => ['http://shop.test/web-payment', true];
        yield 'a market in its own path' => ['https://shop.test/kw/user-wallet', true];
        yield 'the address of the installation' => ['http://installed.test/web-payment', true];
        yield 'another site' => ['https://elsewhere.test/web-payment', false];
        yield 'another site that begins like the shop' => ['https://shop.test.elsewhere.test/', false];
        yield 'a name before the host' => ['https://shop.test@elsewhere.test/', false];
        yield 'a backslash' => ['https://elsewhere.test\\@shop.test/', false];
        yield 'no scheme' => ['//elsewhere.test/', false];
        yield 'a script' => ['javascript:alert(1)//shop.test', false];
        yield 'a list' => [['https://shop.test/'], false];
        yield 'nothing' => [null, false];
    }

    #[DataProvider('addresses')]
    public function test_a_payment_leads_back_to_the_shop_alone(mixed $address, bool $isTheShops): void
    {
        config(['app.url' => 'http://installed.test']);
        app()->instance('request', Request::create('http://shop.test/customer/web-payment-request', 'POST'));

        $this->assertSame($isTheShops ? $address : null, WayBackFromAPayment::ofTheShop(address: $address));
    }

    public function test_the_page_after_a_payment_believes_only_the_shops_own_words(): void
    {
        $this->assertSame('TX+1/=a', WayBackFromAPayment::referenceIn(token: WayBackFromAPayment::token(method: 'paypal', reference: 'TX+1/=a')));

        $sealed = base64_decode(WayBackFromAPayment::token(method: 'paypal', reference: 'TX-1'));
        foreach ([base64_encode('payment_method=paypal&&transaction_reference=TX-1'), base64_encode(str_replace('TX-1', 'TX-2', $sealed)), base64_encode('nothing'), 'no base64 %%', '', null, ['x']] as $token) {
            $this->assertNull(WayBackFromAPayment::referenceIn(token: $token));
        }
    }

    /** What is read by an older app and an older page of the address stands where it stood. */
    public function test_the_address_after_a_payment_keeps_its_parts(): void
    {
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_ref')->nullable();
        });
        DB::table('orders')->insert(['id' => 7, 'transaction_ref' => 'TX-1']);
        $payment = new class extends \App\Models\PaymentRequest {
            protected $guarded = [];
        };
        $payment->forceFill(['payment_method' => 'paypal', 'transaction_id' => 'TX-1', 'payment_platform' => 'app', 'external_redirect_link' => null, 'additional_data' => '{}']);

        $address = (new class {
            use Processor;
        })->payment_response($payment, 'success')->getTargetUrl();

        parse_str((string) parse_url($address, PHP_URL_QUERY), $said);
        $this->assertSame(['token', 'new_user', 'order_ids'], array_keys($said));
        $this->assertSame('[7]', base64_decode($said['order_ids']));
        $this->assertStringStartsWith('payment_method=paypal&&transaction_reference=TX-1', base64_decode($said['token']));
    }

    public function test_no_address_that_is_not_there_is_let_through_without_the_token_of_the_page(): void
    {
        $exceptions = (new ReflectionProperty(VerifyCsrfToken::class, 'except'))->getValue(app(VerifyCsrfToken::class));
        $writes = collect(Route::getRoutes()->getRoutes())->filter(static fn (OneRoute $route): bool => in_array('POST', $route->methods(), true))->map(static fn (OneRoute $route): string => $route->uri());
        $unused = array_filter($exceptions, static fn (string $exception): bool => !$writes->contains(static fn (string $uri): bool => Str::is(trim($exception, '/'), $uri)));

        $this->assertSame(['/system_settings'], array_values($unused), 'the installer has a route table of its own');
        $this->assertFalse($writes->contains(static fn (string $uri): bool => $uri === 'customer/choose-shipping-address' && in_array('/' . $uri, $exceptions, true)));
    }

    public function test_no_list_of_the_panels_addresses_lies_among_the_public_files(): void
    {
        foreach (['public/routes.json', 'routes.json'] as $file) {
            $this->assertSame([], json_decode((string) file_get_contents(base_path($file)), true));
        }
    }
}
