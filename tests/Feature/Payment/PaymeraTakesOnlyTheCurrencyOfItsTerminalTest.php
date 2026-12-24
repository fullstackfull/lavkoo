<?php

namespace Tests\Feature\Payment;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use App\Models\PaymentRequest;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** What follows a payment below, whichever way it ended: a note of which it was. */
function whatFollowsAPaymeraPayment(PaymentRequest $payment): void
{
    config()->push('tests.paymera_hooks', [$payment->id, (int) $payment->is_paid]);
}

/**
 * Paymera is told a terminal and a figure and no currency, so a payment in a currency its terminal does not take is refused before Paymera is asked for it,
 * and one that Paymera has accepted all the same is left for a person (axis-d:811).
 *
 * Which currency a terminal takes is a setting of the gateway. Until it is recorded, both of the currencies the platform offers Paymera for are taken.
 */
class PaymeraTakesOnlyTheCurrencyOfItsTerminalTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const PAGE = 'https://pay.example.test/session';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheConfirmationRegister();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        config(['services.paymera.secret_key' => 'the-secret-of-this-test']);
        Http::preventStrayRequests();
        Http::fake([
            '*/api/create-payment' => Http::response(['ErrorCode' => 0, 'Data' => ['url' => self::PAGE, 'paymentId' => 'PM-1']]),
            '*/api/get-payment-status/*' => Http::response(['ErrorCode' => 0, 'Data' => ['status' => 'A', 'rrn' => 'RRN-1']]),
        ]);
    }

    /** @return array<string, array{?string, string, bool}> the currency the terminal is recorded with, the payment's, and whether the payment goes on */
    public static function terminals(): array
    {
        return [
            'nothing recorded, a pound payment' => [null, 'SYP', true],
            'nothing recorded, a dollar payment' => [null, 'USD', true],
            'nothing recorded, a currency Paymera is not offered for' => [null, 'SAR', false],
            'nothing recorded, no such currency' => [null, 'XYZ', false],
            'a pound terminal, a pound payment' => ['SYP', 'SYP', true],
            'a pound terminal, a dollar payment' => ['SYP', 'USD', false],
            'a dollar terminal, a dollar payment' => ['USD', 'USD', true],
            'a dollar terminal, a pound payment' => ['USD', 'SYP', false],
            'a terminal recorded with a currency Paymera is not offered for' => ['SAR', 'SAR', false],
            'an empty record, a pound payment' => ['', 'SYP', true],
        ];
    }

    #[DataProvider('terminals')]
    public function test_paymera_is_asked_for_a_payment_only_in_the_currency_its_terminal_takes(?string $recorded, string $currency, bool $goesOn): void
    {
        $this->theTerminalTakes($recorded);
        $payment = $this->aWaitingPayment(currency: $currency);

        $response = $this->get('/payment/paymera/pay?payment_id=' . $payment->id);

        if ($goesOn) {
            $response->assertRedirect(self::PAGE);
            Http::assertSentCount(1);

            return;
        }
        $response->assertRedirectContains('payment-fail');
        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    #[DataProvider('terminals')]
    public function test_an_accepted_payment_is_settled_only_in_the_currency_its_terminal_takes(?string $recorded, string $currency, bool $goesOn): void
    {
        Log::spy();
        $this->theTerminalTakes($recorded);
        $payment = $this->aWaitingPayment(currency: $currency);

        $response = $this->theCustomerComesBack($payment);

        if ($goesOn) {
            $response->assertRedirectContains('payment-success');
            $settled = DB::table('payment_requests')->where('id', $payment->id)->first();
            $this->assertSame([1, 'RRN-1'], [(int) $settled->is_paid, $settled->transaction_id]);
            $this->assertSame([[$payment->id, 1]], config('tests.paymera_hooks'));
            Log::shouldNotHaveReceived('critical');

            return;
        }
        $response->assertRedirectContains('payment-fail');
        $this->assertNothingHappenedTo($payment);
        Log::shouldHaveReceived('critical')->once()->with('gateway.outcome_not_known', Mockery::subset([
            'gateway' => 'paymera', 'payment' => $payment->id, 'reference' => 'RRN-1', 'says_taken' => true,
        ]));
    }

    public function test_one_transaction_of_paymeras_settles_one_payment(): void
    {
        $this->theTerminalTakes('SYP');
        $first = $this->aWaitingPayment(currency: 'SYP');
        $second = $this->aWaitingPayment(currency: 'SYP');

        $this->theCustomerComesBack($first)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack($second)->assertRedirectContains('payment-fail');

        $this->assertSame([[$first->id, 1]], config('tests.paymera_hooks'));
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $second->id)->value('is_paid'));
    }

    /** @return array<string, array{array<string, string>, bool, array<string, string>}> what is typed, whether it is taken, and what is stored of it */
    public static function whatTheScreenPosts(): array
    {
        return [
            'the pound' => [['terminal_currency' => 'SYP'], true, ['terminal_currency' => 'SYP']],
            'the dollar' => [['terminal_currency' => 'USD'], true, ['terminal_currency' => 'USD']],
            'nothing chosen' => [['terminal_currency' => ''], true, []],
            'a screen from before the field' => [[], true, []],
            'a currency Paymera is not offered for' => [['terminal_currency' => 'SAR'], false, []],
        ];
    }

    /** Not recorded is an answer, so nothing is stored for it: a blank one would read as a setting that is missing. */
    #[DataProvider('whatTheScreenPosts')]
    public function test_the_screen_records_the_currency_of_the_terminal_or_nothing(array $typed, bool $isTaken, array $stored): void
    {
        $posted = ['gateway' => 'paymera', 'mode' => 'test', 'status' => 1, 'terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't', 'gateway_title' => 'Paymera'];
        $request = PaymentMethodUpdateRequest::create('/admin/payment', 'PUT', $typed + $posted);
        $validator = Validator::make($request->all(), $request->rules());

        $this->assertSame($isTaken, $validator->passes(), $validator->errors()->first());
        if ($isTaken) {
            $this->assertSame($stored, array_intersect_key($validator->validated(), ['terminal_currency' => true]));
        }
    }

    /** @return array<string, array{?string, string}> what is recorded, and the choice the field opens on */
    public static function whatTheFieldOpensOn(): array
    {
        return ['nothing' => [null, ''], 'the pound' => ['SYP', 'SYP'], 'the dollar' => ['USD', 'USD']];
    }

    #[DataProvider('whatTheFieldOpensOn')]
    public function test_the_field_offers_the_currencies_of_the_gateway_and_opens_on_the_recorded_one(?string $recorded, string $chosen): void
    {
        $this->theTerminalTakes($recorded);
        $form = (string) file_get_contents(resource_path('views/admin-views/third-party/payment-method/_payment-gateways-offcanvas.blade.php'));
        $this->assertSame(1, preg_match("/@if\\(\\\$gateway->key_name === 'paymera'\\).*?@endforeach.*?@endif/s", $form, $field));

        $html = Blade::render($field[0], ['gateway' => (object) ['key_name' => 'paymera', 'live_values' => array_filter(['terminal_currency' => $recorded])]]);

        preg_match_all('/<option\s+value="([^"]*)"\s*(selected)?/', $html, $options);
        $this->assertSame(['', 'SYP', 'USD'], $options[1]);
        $this->assertSame($chosen, array_combine($options[2], $options[1])['selected'] ?? '');
        $this->assertStringContainsString('The currency this terminal takes', $html);
    }

    private function theTerminalTakes(?string $currency): void
    {
        $values = ['terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't'] + ($currency === null ? [] : ['terminal_currency' => $currency]);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'paymera', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode($values), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function aWaitingPayment(string $currency): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: 1, amount: 25, currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0,
            'payment_method' => 'paymera',
            'additional_data' => json_encode(['paymera_payment_id' => 'PM-1']),
            'success_hook' => __NAMESPACE__ . '\whatFollowsAPaymeraPayment',
            'failure_hook' => __NAMESPACE__ . '\whatFollowsAPaymeraPayment',
        ]);

        return $payment->refresh();
    }

    private function theCustomerComesBack(PaymentRequest $payment): TestResponse
    {
        return $this->get('/payment/paymera/callback?payment_id=' . $payment->id);
    }

    private function assertNothingHappenedTo(PaymentRequest $payment): void
    {
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'));
        $this->assertNull(config('tests.paymera_hooks'), 'the payment is open, so nothing follows it yet');
    }
}
