<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\GlobalConstant;
use App\Enums\Payments\PaymentState;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\Support\Payments\PaysWithZiina;
use Tests\TestCase;

use function App\Utils\payment_gateways;

/** What a shop sees of Ziina while nobody opened it: its name in the lists, and nothing else. */
class ZiinaInTheListsOfTheShopTest extends TestCase
{
    use PaysWithZiina;

    private const PAGE = 'https://pay.ziina.com/payment_intent/made-up';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        session(['local' => 'en']);

        Schema::dropIfExists('payment_requests');
        Schema::create('payment_requests', static function ($table): void {
            $table->uuid('id')->primary();
            $table->string('payment_method');
            $table->string('currency_code')->nullable();
            $table->integer('is_paid')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    public function test_every_list_knows_it_once_and_the_connector_takes_its_currencies_from_the_catalogue(): void
    {
        $this->assertContains('ziina', GlobalConstant::DEFAULT_PAYMENT_GATEWAYS);
        $this->assertSame(['Ziina'], array_column(array_filter(GATEWAYS_PAYMENT_METHODS, static fn (array $method): bool => $method['key'] === 'ziina'), 'value'));
        $this->assertSame(['Ziina'], array_column(array_filter(GlobalConstant::GATEWAYS_PAYMENT_METHODS, static fn (array $method): bool => $method['key'] === 'ziina'), 'value'));

        $currencies = app(ZiinaConnector::class)->describe()->currencies;

        $this->assertSame(['AED', 'BHD', 'EUR', 'GBP', 'INR', 'KWD', 'OMR', 'QAR', 'SAR', 'USD'], array_keys($currencies));
        $this->assertSame(array_keys((new PaymentGatewayCatalog())->declaredCurrencies()['ziina']), array_keys($currencies));
        $this->assertSame(['places' => 3, 'step' => 10], $currencies['KWD']);
        $this->assertSame(['places' => 2, 'step' => 1, 'least' => '2.00'], $currencies['AED']);
    }

    public function test_a_row_of_the_older_page_never_offers_it_and_leaves_the_others_as_they_were(): void
    {
        $this->rowsOfTheOlderPage('stripe', 'paytabs');
        $before = payment_gateways()->pluck('key_name')->sort()->values()->all();

        $this->rowsOfTheOlderPage('stripe', 'paytabs', 'ziina');

        foreach ([0, 1] as $published) {
            config(['get_payment_publish_status' => $published]);
            $this->assertSame($before, payment_gateways()->pluck('key_name')->sort()->values()->all());
        }

        $this->assertSame(['paytabs', 'stripe'], $before);
    }

    public function test_the_older_page_saves_nothing_for_it_whichever_status_is_posted(): void
    {
        foreach (['0', '1'] as $status) {
            $posted = ['gateway' => 'ziina', 'mode' => 'test', 'status' => $status, 'access_token' => 'made-up'];
            $request = PaymentMethodUpdateRequest::createFrom(Request::create('/', 'PUT', $posted), new PaymentMethodUpdateRequest());
            $request->setContainer(app())->setRedirector(app('redirect'));
            $validator = validator($posted, $request->rules());

            $this->assertTrue($validator->fails());
            $this->assertSame(['status'], $validator->errors()->keys());
        }
    }

    public function test_the_page_that_opens_a_payment_answers_nothing_while_no_payment_is_open(): void
    {
        $this->get('payment/ziina/pay')->assertNotFound();
        $this->get('payment/ziina/pay?payment_id=1')->assertNotFound();
        $this->get('payment/ziina/pay?payment_id[]=1')->assertNotFound();
        $this->get('payment/ziina/pay?payment_id=' . Str::uuid())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_it_takes_the_customer_to_the_page_ziina_gave_the_payment(): void
    {
        $this->thePaymentStands(state: PaymentState::WAITING, page: self::PAGE);

        $this->get('payment/ziina/pay?payment_id=' . Str::uuid())->assertRedirect(self::PAGE);
        Http::assertNothingSent();
    }

    public function test_a_payment_of_another_gateway_is_refused_before_the_engine_is_asked(): void
    {
        $this->thePaymentStands(state: PaymentState::WAITING, page: self::PAGE);

        foreach (['ziina' => 302, 'stripe' => 404] as $gateway => $status) {
            $payment = (string) Str::uuid();
            DB::table('payment_requests')->insert(['id' => $payment, 'payment_method' => $gateway, 'currency_code' => 'AED']);
            $this->get('payment/ziina/pay?payment_id=' . $payment)->assertStatus($status);
        }
    }

    public function test_a_payment_that_is_over_or_has_a_page_elsewhere_is_not_opened(): void
    {
        foreach ([
            [PaymentState::COLLECTED, self::PAGE],
            [PaymentState::CANCELLED, self::PAGE],
            [PaymentState::UNKNOWN, self::PAGE],
            [PaymentState::WAITING, null],
            [PaymentState::WAITING, 'https://pay.ziina.com.elsewhere.example/x'],
            [PaymentState::WAITING, 'http://pay.ziina.com/x'],
        ] as [$state, $page]) {
            $this->thePaymentStands(state: $state, page: $page);
            $this->get('payment/ziina/pay?payment_id=' . Str::uuid())->assertNotFound();
        }
    }

    public function test_the_panel_shows_the_address_and_sends_it_nowhere(): void
    {
        $shown = view('admin-views.payments.ziina.partials._notification-address', ['address' => 'https://shop.example/notify?a=1&b=2'])->render();

        $this->assertStringContainsString('data-k-copy="https://shop.example/notify?a=1&amp;b=2"', $shown);
        $this->assertStringNotContainsString('<form', $shown);
        $this->assertStringContainsString('Saving and testing here never send this address to Ziina.', $shown);
        Http::assertNothingSent();
    }

    public function test_every_word_it_uses_is_written_in_every_language(): void
    {
        $description = app(ZiinaConnector::class)->describe();
        $sources = file_get_contents(app_path('Services/Payments/Ziina/ZiinaConnector.php'))
            . file_get_contents(resource_path('views/admin-views/payments/ziina/partials/_notification-address.blade.php'))
            . file_get_contents(app_path('Http/Requests/Admin/PaymentMethodUpdateRequest.php'));
        preg_match_all("/(?:words|help): '([a-z_]+)'|translate\('((?:ziina|a_new_address|nothing_here|register_it|address_to|this_gateway_is|copy|copied)[a-z_]*)'\)/", $sources, $found);
        $keys = array_unique(array_filter([...$found[1], ...$found[2], $description->limit]));

        $this->assertGreaterThan(20, count($keys));
        foreach (glob(resource_path('lang/*'), GLOB_ONLYDIR) as $folder) {
            $this->assertSame([], array_values(array_diff($keys, array_keys((include $folder . '/new-messages.php') + (include $folder . '/messages.php')))), basename($folder));
        }
    }

    private function thePaymentStands(PaymentState $state, ?string $page): void
    {
        $opened = $this->attemptOf(amount: '10.00', currency: 'AED');
        $attempts = Mockery::mock(PaymentAttempts::class);
        $attempts->shouldReceive('ofPayment')->andReturn(new Attempt(
            id: $opened->id,
            paymentRequestId: $opened->paymentRequestId,
            orderGroupId: null,
            route: $opened->route,
            state: $state,
            providerReference: 'made-up',
            kept: ['page' => $page],
        ));
        $this->app->instance(PaymentAttempts::class, $attempts);
    }

    private function rowsOfTheOlderPage(string ...$gateways): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function ($table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name');
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type');
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        foreach ($gateways as $gateway) {
            DB::table('addon_settings')->insert(['id' => (string) Str::uuid(), 'key_name' => $gateway, 'settings_type' => 'payment_config', 'is_active' => 1, 'live_values' => '{}', 'test_values' => '{}']);
        }
    }
}
