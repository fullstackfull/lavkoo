<?php

namespace Tests\Feature\Concurrency;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\BuildsATerminalOfMtn;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\WalksALocalPayment;

/**
 * Two at once, in processes of their own and through the real engine. Needs a real MySQL or MariaDB: what is measured is a row that waits for another,
 * and SQLite in memory is private to one process.
 */
class LocalGatewaysConcurrencyTest extends PaymentEngineTestCase
{
    use BuildsATerminalOfMtn;
    use OpensLocalAccounts;
    use WalksALocalPayment;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        Http::preventStrayRequests();
    }

    public function test_four_presses_of_one_button_ask_paymob_once(): void
    {
        $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->aPaymobAttempt('EG', 'EGP', 125.50);

        $results = $this->together('local_gateways.press', array_fill(0, 4, ['attempt' => $attempt->id, 'shops' => $this->paymobShops()]));

        $this->assertSame(['/v1/intention/'], array_merge(...array_column($results, 'asked')));
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_four_presses_of_one_button_make_one_invoice_at_mtn(): void
    {
        $this->anMtnTerminal();
        $attempt = $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY);

        $results = $this->together('local_gateways.press_mtn', array_fill(0, 4, ['attempt' => $attempt->id, 'key' => $this->mtnKey]));

        $this->assertSame(1, array_sum(array_column($results, 'made')));
    }

    public function test_four_presses_on_the_page_that_stands_today_make_one_invoice(): void
    {
        $this->buildATerminalOfMtn();
        $settings = json_encode(['terminal_id' => 'TERM-1', 'api_url' => 'https://gateway.example.test/mtn']);
        DB::table('addon_settings')->where('key_name', 'mtn_cash')->delete();
        DB::table('addon_settings')->insert(['id' => (string) Str::uuid(), 'key_name' => 'mtn_cash', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1, 'live_values' => $settings, 'test_values' => $settings]);
        $payment = (string) Str::uuid();
        DB::table('payment_requests')->insert(['id' => $payment, 'payment_amount' => 1500, 'currency_code' => 'SYP', 'payment_method' => 'mtn_cash', 'is_paid' => 0]);

        $results = $this->together('local_gateways.press_old_mtn', array_fill(0, 4, ['payment' => $payment]));

        $this->assertSame(1, DB::table('mtn_cash_transactions')->where('payment_id', $payment)->count());
        $this->assertCount(1, array_merge(...array_column($results, 'made')));
    }

    public function test_notices_and_the_customer_who_comes_back_at_one_moment_settle_once_in_each_country(): void
    {
        $this->paymobInEgyptAndSaudiArabia();
        $egypt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $saudi = $this->started($this->aPaymobAttempt('SA', 'SAR', 80));
        $news = fn (Attempt $attempt, string $merchant, int $integration, bool $comesBack): array => [
            'attempt' => $attempt->id, 'shops' => $this->paymobShops(), 'comes_back' => $comesBack, 'units' => $attempt->route->units, 'currency' => $attempt->route->currency,
            'integration' => $integration, 'merchant' => $merchant, 'order' => (int) $attempt->kept['paymob_order'],
        ];

        $results = $this->together('local_gateways.hear', [
            $news($egypt, '501', 11, false), $news($saudi, '601', 31, false), $news($egypt, '501', 11, true), $news($saudi, '601', 31, true), $news($egypt, '501', 11, false), $news($saudi, '601', 31, false),
        ]);

        foreach ([[$egypt, [0, 2, 4], 'https://accept.paymob.com'], [$saudi, [1, 3, 5], 'https://ksa.paymob.com']] as [$attempt, $processes, $host]) {
            $own = array_intersect_key($results, array_flip($processes));
            $this->assertSame(1, array_sum(array_column($own, 'carried_out')), 'What was paid for is carried out by one process.');
            $this->assertSame([$host], array_values(array_unique(array_merge(...array_column($own, 'hosts')))));
            $this->assertSame([PaymentState::COLLECTED, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
            $this->assertTrue((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        }
    }

    /**
     * @param list<array<string, mixed>> $arguments
     * @return list<array<string, mixed>>
     */
    private function together(string $operation, array $arguments): array
    {
        $reports = ConcurrentRunner::run($operation, $arguments);
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} failed: " . ($report['message'] ?? ''));
        }

        return array_column($reports, 'result');
    }
}
