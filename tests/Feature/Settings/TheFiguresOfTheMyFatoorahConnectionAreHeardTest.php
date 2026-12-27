<?php

namespace Tests\Feature\Settings;

use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\MyFatoorahClient;
use App\Services\MyFatoorah\PaymentInitiationService;
use App\Services\MyFatoorah\ReconciliationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\MyFatoorah\MyFatoorahTestCase;

/** How long MyFatoorah is waited for, where it is asked, and which payments are asked about again: each figure once one way and once the other. A stand-in answers for MyFatoorah. */
class TheFiguresOfTheMyFatoorahConnectionAreHeardTest extends MyFatoorahTestCase
{
    /** @var list<array{url: string, options: array<string, mixed>}> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureGateway();
    }

    #[DataProvider('waits')]
    public function test_myfatoorah_is_waited_for_as_long_as_the_configuration_says(string $setting, string $option): void
    {
        $this->myFatoorahAnswers(status: 200);
        foreach ([7, 21] as $seconds) {
            config(["myfatoorah.http.$setting" => $seconds]);
            app(MyFatoorahClient::class)->get($this->configRepo()->get(), 'payment_methods');
        }

        $this->assertSame([7, 21], array_map(static fn (array $asked): int => (int) $asked['options'][$option], $this->asked));
    }

    public static function waits(): array
    {
        return ['for the line' => ['connect_timeout', 'connect_timeout'], 'for the answer' => ['timeout', 'timeout']];
    }

    #[DataProvider('addresses')]
    public function test_myfatoorah_is_asked_at_the_address_of_the_configuration(string $endpoint, string $method, array $named, string $shipped): void
    {
        $this->myFatoorahAnswers(status: 200);
        $ask = fn (): mixed => $method === 'post'
            ? app(MyFatoorahClient::class)->post($this->configRepo()->get(), $endpoint, [], $named)
            : app(MyFatoorahClient::class)->get($this->configRepo()->get(), $endpoint, $named);

        $ask();
        config(["myfatoorah.endpoints.$endpoint" => '/v9/moved']);
        $ask();

        $this->assertSame([$shipped, '/v9/moved'], array_map(static fn (array $asked): string => (string) parse_url($asked['url'], PHP_URL_PATH), $this->asked));
    }

    public static function addresses(): array
    {
        return [
            'a new payment' => ['create_payment', 'post', [], '/v3/payments'],
            'what became of a payment' => ['payment_details', 'get', ['paymentId' => '77'], '/v3/payments/77'],
            'the ways to pay' => ['payment_methods', 'get', [], '/v3/payment-methods'],
            'an invoice' => ['invoice_details', 'get', ['invoiceId' => '88'], '/v3/invoices/88'],
            'a refund' => ['create_refund', 'post', [], '/v3/refunds'],
        ];
    }

    #[DataProvider('hosts')]
    public function test_each_mode_asks_the_host_the_configuration_names_for_it_when_that_host_is_a_known_one(string $mode, string $shipped, string $other): void
    {
        $this->configureGateway(mode: $mode);
        $this->myFatoorahAnswers(status: 200);
        foreach ([$shipped, $other, 'https://elsewhere.example'] as $host) {
            config(["myfatoorah.hosts.$mode" => $host]);
            $this->configRepo()->forget();
            app(MyFatoorahClient::class)->get($this->configRepo()->get(), 'payment_methods');
        }

        $this->assertSame([$shipped, $other, $shipped], array_map(static fn (array $asked): string => 'https://' . parse_url($asked['url'], PHP_URL_HOST), $this->asked));
    }

    public static function hosts(): array
    {
        return [
            'live' => ['live', 'https://api-sa.myfatoorah.com', 'https://apitest.myfatoorah.com'],
            'test' => ['test', 'https://apitest.myfatoorah.com', 'https://api-sa.myfatoorah.com'],
        ];
    }

    public function test_a_failed_question_is_asked_again_as_often_as_the_configuration_says(): void
    {
        $this->myFatoorahAnswers(status: 503);
        foreach ([0 => 1, 3 => 4] as $again => $times) {
            $this->asked = [];
            config(['myfatoorah.http.max_retries' => $again]);
            app(MyFatoorahClient::class)->get($this->configRepo()->get(), 'payment_methods');
            $this->assertCount($times, $this->asked, "$again retries");
        }
    }

    public function test_the_pause_before_asking_again_is_the_one_of_the_configuration(): void
    {
        $this->myFatoorahAnswers(status: 503);
        config(['myfatoorah.http.max_retries' => 1]);
        $took = function (int $milliseconds): float {
            config(['myfatoorah.http.retry_base_ms' => $milliseconds]);
            $began = hrtime(true);
            app(MyFatoorahClient::class)->get($this->configRepo()->get(), 'payment_methods');

            return (hrtime(true) - $began) / 1e6;
        };

        $short = min($took(50), $took(50));
        $long = $took(900);
        $this->assertGreaterThanOrEqual(900, $long);
        $this->assertLessThan($long, $short);
    }

    public function test_the_page_to_pay_on_lives_as_many_minutes_as_the_configuration_says(): void
    {
        $this->freezeSecond();
        Http::fake(['*/v3/payments' => Http::response(['IsSuccess' => true, 'Data' => ['InvoiceId' => 'INV-1', 'PaymentId' => null, 'PaymentURL' => 'https://sa.myfatoorah.com/KSA/ie/1']], 201)]);

        foreach ([20, 90] as $minutes) {
            config(['myfatoorah.payment_expiry_minutes' => $minutes]);
            $payment = $this->makePaymentRequest(['attribute_id' => (string) $minutes]);
            app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));
            $this->assertSame($minutes, (int) round(now()->diffInMinutes(MyFatoorahPaymentAttempt::where('payment_request_id', $payment)->firstOrFail()->expires_at)));
        }
    }

    public function test_a_payment_whose_start_was_never_answered_is_shown_after_the_seconds_of_the_configuration(): void
    {
        $this->anAttempt(['status' => 'created', 'payment_url' => null, 'live_slot' => 1, 'created_at' => now()->subSeconds(100)]);

        foreach ([70 => 1, 200 => 0] as $seconds => $shown) {
            config(['myfatoorah.attempt_in_doubt_grace_seconds' => $seconds]);
            $this->assertSame($shown, app(ReconciliationService::class)->needsAttention()['in_doubt'], "$seconds seconds");
        }
    }

    public function test_the_work_on_a_paid_payment_is_somebodys_for_the_minutes_of_the_configuration(): void
    {
        $attempt = $this->anAttempt(['status' => 'paid', 'hook_started_at' => now()->subMinutes(10)]);

        foreach ([15 => true, 5 => false] as $minutes => $taken) {
            config(['myfatoorah.hook_lease_minutes' => $minutes]);
            $this->assertSame($taken, $attempt->hookLeaseIsLive(), "$minutes minutes");
        }
    }

    #[DataProvider('whichPaymentsAreAskedAbout')]
    public function test_a_sweep_asks_about_the_payments_the_configuration_lets_it(string $setting, int $few, int $many, array $payment, int $askedWithFew, int $askedWithMany): void
    {
        $this->myFatoorahAnswers(status: 503);
        foreach ([$few => $askedWithFew, $many => $askedWithMany] as $figure => $asked) {
            MyFatoorahPaymentAttempt::query()->delete();
            foreach (range(1, 3) as $_) {
                $this->anAttempt($payment + ['status' => 'pending', 'invoice_id' => 'INV', 'created_at' => now()->subMinutes(10)]);
            }
            config(["myfatoorah.reconciliation.$setting" => $figure]);
            $this->assertSame($asked, app(ReconciliationService::class)->sweep()['checked'], "$setting $figure");
        }
    }

    public static function whichPaymentsAreAskedAbout(): array
    {
        return [
            'as many at a time' => ['batch_size', 2, 5, [], 2, 3],
            'no older than' => ['max_age_hours', 5, 72, ['created_at' => '-10 hours'], 0, 3],
            'not twice within' => ['min_seconds_between', 60, 900, ['last_verified_at' => '-5 minutes'], 3, 0],
        ];
    }

    public function test_a_sweep_rests_between_two_payments_as_long_as_the_configuration_says(): void
    {
        $this->myFatoorahAnswers(status: 503);
        $this->anAttempt(['status' => 'pending', 'invoice_id' => 'INV', 'created_at' => now()->subMinutes(10)]);
        $took = static function (int $milliseconds): float {
            config(['myfatoorah.reconciliation.sleep_ms_between' => $milliseconds]);
            $began = hrtime(true);
            app(ReconciliationService::class)->sweep();

            return (hrtime(true) - $began) / 1e6;
        };

        $without = min($took(0), $took(0));
        $with = $took(900);
        $this->assertGreaterThanOrEqual(900, $with);
        $this->assertLessThan($with, $without);
    }

    public function test_a_confirmation_is_heard_from_the_addresses_of_the_configuration_alone(): void
    {
        foreach ([['203.0.113.7'], ['127.0.0.1', '203.0.113.7']] as $addresses) {
            config(['myfatoorah.webhook.ip_allowlist' => $addresses]);
            $answers[] = $this->call('POST', '/api/myfatoorah/webhook', server: ['REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'application/json'], content: '[]')->status();
        }

        $this->assertSame([401, 422], $answers);
    }

    private function myFatoorahAnswers(int $status): void
    {
        Http::fake(function (Request $request, array $options) use ($status): mixed {
            $this->asked[] = ['url' => $request->url(), 'options' => $options];

            return Http::response(['IsSuccess' => $status === 200, 'Data' => []], $status);
        });
    }

    private function anAttempt(array $values): MyFatoorahPaymentAttempt
    {
        static $number = 0;
        $number++;
        foreach (['created_at', 'last_verified_at'] as $moment) {
            if (is_string($values[$moment] ?? null)) {
                $values[$moment] = now()->modify($values[$moment]);
            }
        }
        $payment = $this->makePaymentRequest(['attribute_id' => "of-$number"]);

        return tap((new MyFatoorahPaymentAttempt())->forceFill($values + [
            'payment_request_id' => $payment, 'attempt_number' => 1, 'external_identifier' => "pk-$number", 'mode' => 'test',
            'expected_amount' => 150, 'expected_currency' => 'SAR', 'platform' => 'web',
        ]))->save();
    }
}
