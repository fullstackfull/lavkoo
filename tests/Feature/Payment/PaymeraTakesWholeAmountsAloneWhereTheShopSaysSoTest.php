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
use App\Services\Payments\HookOfASettledPayment;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** A switch of the gateway: off, an amount is sent rounded as it always was; on, one that is not whole is not sent and the customer chooses another way. */
class PaymeraTakesWholeAmountsAloneWhereTheShopSaysSoTest extends TestCase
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
            '*/api/get-payment-status/*' => Http::response(['ErrorCode' => 0, 'Data' => ['status' => 'A', 'rrn' => 'RRN-1', 'amount' => 13]]),
        ]);
    }

    /** @return array<string, array{?string, string, ?int}> the switch, the amount, and the figure Paymera is asked for, or null for none */
    public static function amounts(): array
    {
        return [
            'off, a fraction is rounded as before' => [null, '12.75', 13],
            'on, a fraction is not sent' => ['1', '12.75', null],
            'on, a whole amount is sent as it is' => ['1', '1500.00', 1500],
        ];
    }

    #[DataProvider('amounts')]
    public function test_what_paymera_is_asked_for(?string $switch, string $amount, ?int $asked): void
    {
        $this->theShopSendsWholeAmountsAlone($switch);
        $payment = $this->aPaymentOf($amount, platform: 'web', hook: HookOfASettledPayment::WRITES_THE_ORDERS);

        $response = $this->get('/payment/paymera/pay?payment_id=' . $payment->id);

        if ($asked !== null) {
            $response->assertRedirect(self::PAGE);
            Http::assertSent(static fn (Sent $sent): bool => $sent['amount'] === $asked);

            return;
        }
        $response->assertRedirect(route('checkout-payment'));
        Http::assertNothingSent();
        $this->assertSame(0, (int) $payment->refresh()->is_paid);
    }

    public function test_the_app_is_told_that_it_did_not_work_and_nothing_follows(): void
    {
        $this->theShopSendsWholeAmountsAlone('1');
        $payment = $this->aPaymentOf('12.75', platform: 'app', hook: HookOfASettledPayment::WRITES_THE_ORDERS);

        $this->get('/payment/paymera/pay?payment_id=' . $payment->id)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
    }

    public function test_a_payment_sent_before_the_switch_keeps_the_figure_it_was_sent_with(): void
    {
        $this->theShopSendsWholeAmountsAlone('1');
        $payment = $this->aPaymentOf('12.75', platform: 'web', hook: null);

        $this->get('/payment/paymera/callback?payment_id=' . $payment->id)->assertRedirectContains('payment-success');

        $this->assertSame(1, (int) $payment->refresh()->is_paid);
    }

    /** @return array<string, array{array<string, string>, bool, array<string, string>}> */
    public static function whatTheScreenPosts(): array
    {
        return [
            'on' => [['whole_amounts_only' => '1'], true, ['whole_amounts_only' => '1']],
            'off' => [['whole_amounts_only' => ''], true, []],
            'a screen from before the field' => [[], true, []],
            'something else' => [['whole_amounts_only' => 'yes'], false, []],
        ];
    }

    /**
     * @param array<string, string> $typed
     * @param array<string, string> $stored
     */
    #[DataProvider('whatTheScreenPosts')]
    public function test_the_screen_records_the_switch_and_nothing_for_off(array $typed, bool $isTaken, array $stored): void
    {
        $posted = ['gateway' => 'paymera', 'mode' => 'test', 'status' => 1, 'terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't', 'gateway_title' => 'Paymera'];
        $request = PaymentMethodUpdateRequest::create('/admin/payment', 'PUT', $typed + $posted);
        $validator = Validator::make($request->all(), $request->rules());

        $this->assertSame($isTaken, $validator->passes(), $validator->errors()->first());
        if ($isTaken) {
            $this->assertSame($stored, array_intersect_key($validator->validated(), ['whole_amounts_only' => true]));
        }
    }

    public function test_the_field_opens_on_what_is_recorded(): void
    {
        $form = (string) file_get_contents(resource_path('views/admin-views/third-party/payment-method/_payment-gateways-offcanvas.blade.php'));
        $this->assertSame(1, preg_match("/@if\\(\\\$gateway->key_name === 'paymera'\\)\\s*<x-k.line :label=\"translate\\('amounts_paymera_is_sent.*?@endif/s", $form, $field));

        foreach (['' => [], '1' => ['whole_amounts_only' => '1']] as $chosen => $recorded) {
            $html = Blade::render($field[0], ['gateway' => (object) ['key_name' => 'paymera', 'live_values' => $recorded]]);
            preg_match_all('/<option\s+value="([^"]*)"\s*(selected)?/', $html, $options);
            $this->assertSame([['', '1'], (string) $chosen], [$options[1], array_combine($options[2], $options[1])['selected'] ?? '']);
        }
    }

    private function theShopSendsWholeAmountsAlone(?string $switch): void
    {
        $values = ['terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't', 'terminal_currency' => 'SYP'] + ($switch === null ? [] : ['whole_amounts_only' => $switch]);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'paymera', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode($values), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function aPaymentOf(string $amount, string $platform, ?string $hook): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: 1, amount: (float) $amount, currency: 'SYP');
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0, 'payment_method' => 'paymera', 'payment_platform' => $platform, 'additional_data' => json_encode(['paymera_payment_id' => 'PM-1']),
            'success_hook' => $hook, 'failure_hook' => null,
        ]);

        return $payment->refresh();
    }
}
