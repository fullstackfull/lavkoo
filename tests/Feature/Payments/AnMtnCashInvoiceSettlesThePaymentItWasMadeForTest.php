<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\GatewaysThatCanBeAsked;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsATerminalOfMtn;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

function mtn_cash_test_hook(PaymentRequest $payment): void
{
    AnMtnCashInvoiceSettlesThePaymentItWasMadeForTest::$settled[] = $payment->id;
}

/**
 * MTN Cash is asked by the server about the invoice a payment was asked for with, and what follows from its answer is what follows from every other gateway's:
 * the payment is settled once, by its own invoice, at its own figure, and one transaction of MTN's settles one payment.
 */
class AnMtnCashInvoiceSettlesThePaymentItWasMadeForTest extends TestCase
{
    use BuildsATerminalOfMtn;
    use BuildsWalletTopUpWorld;

    private const PAID = 9;

    private const WAITING = 1;

    /** @var list<string> the payments whose success hook ran, once for each time it did */
    public static array $settled = [];

    /** @var list<array<string, mixed>|null> what MTN answers before it answers as it should, one for each request, and null for a line that is cut */
    private array $first = [];

    /** @var array<int, array<string, mixed>> what MTN has of each invoice, by its number */
    private array $receipts = [];

    /** @var array<string, list<array<string, mixed>>> what MTN was asked, by the name of the request */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$settled = [];
        $this->buildWalletTopUpWorld();
        $this->installTheConfirmationRegister();
        $this->buildATerminalOfMtn();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $settings = json_encode(['terminal_id' => 'TERM-1', 'api_url' => 'https://gateway.example.test/mtn']);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'mtn_cash', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => $settings, 'test_values' => $settings, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $name = $request->header('Request-Name')[0];
            $told = json_decode($request->body(), true);
            $this->asked[$name][] = $told;
            if ($this->first !== []) {
                return Http::response(array_shift($this->first) ?? throw new ConnectionException('cut'));
            }

            return Http::response(['Errno' => 0] + match ($name) {
                'pos_web/invoice/get' => ['Receipt' => $this->receipts[$told['Invoice']] ?? ['Status' => self::WAITING]],
                'pos_web/payment_phone/initiate' => ['OperationNumber' => 77],
                default => [],
            });
        });
    }

    public function test_a_paid_invoice_settles_its_payment_once_however_often_it_is_confirmed(): void
    {
        Log::spy();
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000011, amount: 49.95);
        $this->receipts[26010110000011] = ['Status' => self::PAID, 'Transaction' => 'T-1', 'Invoice' => 26010110000011, 'Amount' => 4995];

        $this->confirm($payment)->assertOk()->assertJsonPath('status', true)->assertJsonPath('redirect_url', fn (string $address): bool => str_contains($address, 'payment-success'));
        $this->confirm($payment)->assertOk()->assertJsonPath('status', true);

        $this->assertSame([$payment], self::$settled);
        $this->assertSame([1, 'T-1'], $this->paidAndBy($payment));
        $this->assertSame([[$payment, 'T-1']], DB::table('gateway_confirmations')->get()->map(static fn (object $held): array => [$held->payment_request_id, $held->reference])->all());
        $this->assertSame(['paid', 'T-1'], $this->transactionOf($payment));
        Log::shouldNotHaveReceived('critical');
    }

    /** What MTN leaves out of its answer is held by the number it was asked about, as it was before. */
    public function test_an_answer_that_states_no_number_and_no_figure_settles_the_payment_it_was_asked_about(): void
    {
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000012, amount: 1000);
        $this->receipts[26010110000012] = ['Status' => self::PAID];

        $this->confirm($payment)->assertOk();

        $this->assertSame([$payment], self::$settled);
        $this->assertSame([1, 'MTN-26010110000012'], $this->paidAndBy($payment));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function answersAboutSomethingElse(): array
    {
        return [
            'less than was asked for' => [['Amount' => 100], 'paid, at another figure'],
            'more than was asked for' => [['Amount' => 500000], 'paid, at another figure'],
            'a figure that is none' => [['Amount' => 'all of it'], 'paid, at another figure'],
            'another invoice' => [['Invoice' => 26010110000099], 'paid, for another invoice'],
        ];
    }

    #[DataProvider('answersAboutSomethingElse')]
    public function test_an_invoice_that_is_not_the_one_asked_for_leaves_the_payment_open_and_is_written_down(array $stated, string $said): void
    {
        Log::spy();
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000013, amount: 49.95);
        $this->receipts[26010110000013] = $stated + ['Status' => self::PAID, 'Transaction' => 'T-3', 'Invoice' => 26010110000013, 'Amount' => 4995];

        $this->confirm($payment)->assertStatus(503)->assertJsonPath('status', false)->assertJsonMissingPath('redirect_url');

        $this->assertSame([], self::$settled);
        $this->assertSame([0, null], $this->paidAndBy($payment));
        $this->assertSame(['verification_pending', 'T-3'], $this->transactionOf($payment), 'what MTN answered is kept for whoever looks into it');
        Log::shouldHaveReceived('critical')->once()->with('gateway.outcome_not_known', [
            'gateway' => 'mtn_cash', 'payment' => $payment, 'reference' => 'T-3', 'said' => $said, 'says_taken' => true,
        ]);
    }

    public function test_one_transaction_of_mtn_settles_one_payment(): void
    {
        $first = $this->aPaymentWithAnInvoice(invoice: 26010110000014, amount: 20);
        $second = $this->aPaymentWithAnInvoice(invoice: 26010110000015, amount: 20);
        $this->receipts[26010110000014] = $this->receipts[26010110000015] = ['Status' => self::PAID, 'Transaction' => 'T-4'];

        $this->confirm($first)->assertOk();
        $this->confirm($second)->assertStatus(503);

        $this->assertSame([$first], self::$settled);
        $this->assertSame([0, null], $this->paidAndBy($second));
    }

    public function test_an_invoice_that_is_not_paid_settles_nothing(): void
    {
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000016, amount: 20);

        $this->confirm($payment)->assertStatus(202)->assertJsonPath('status', false);

        $this->assertSame([], self::$settled);
        $this->assertSame([0, null], $this->paidAndBy($payment));
    }

    /** Two invoices of one number would be one invoice at MTN, and the second payment would be answered by the state of the first. */
    public function test_a_number_that_another_payment_has_is_not_given_again(): void
    {
        $this->travelTo('2027-01-05 04:00:00 UTC');
        $second = now()->format('ymdHis');
        DB::table('mtn_cash_transactions')->insert(array_map(static fn (int $last): array => ['payment_id' => "taken-{$last}", 'invoice' => (int) ($second . $last)], range(10, 98)));
        $payment = $this->aPayment(amount: 49.95);

        $this->post('/payment/mtn-cash/initiate', ['payment_id' => $payment, 'phone' => '0944123456'])->assertOk()->assertJsonPath('status', true);

        $this->assertSame((int) "{$second}99", (int) DB::table('mtn_cash_transactions')->where('payment_id', $payment)->value('invoice'));
        $this->assertSame([['Amount' => 4995, 'Invoice' => (int) "{$second}99", 'TTL' => 15]], $this->asked['pos_web/invoice/create']);
    }

    /** @return array<string, array{list<array<string, mixed>|null>, int, int}> what MTN answers the first press and the look of the second, and how often an invoice is asked for */
    public static function startsThatWentWrong(): array
    {
        $unknown = ['Errno' => 404];
        $there = ['Errno' => 0, 'Receipt' => ['Status' => self::WAITING]];

        return [
            'cut, and nothing was made' => [[null, null, $unknown], 503, 2],
            'cut, and it was made' => [[null, null, $there], 503, 1],
            'refused, and nothing was made' => [[['Errno' => 7], $unknown, $unknown], 422, 2],
        ];
    }

    /** The customer who presses again after a start that went wrong is helped: the invoice is looked for, and made where it is not there. */
    #[DataProvider('startsThatWentWrong')]
    public function test_a_start_that_went_wrong_is_taken_up_by_the_next_press(array $answers, int $refusal, int $asked): void
    {
        $payment = $this->aPayment(amount: 20);
        $this->first = $answers;

        $this->press($payment)->assertStatus($refusal);
        $this->press($payment)->assertOk()->assertJsonPath('status', true);

        $this->assertCount($asked, $this->asked['pos_web/invoice/create']);
        $this->assertCount(1, array_unique(array_column($this->asked['pos_web/invoice/create'], 'Invoice')));
        $this->assertSame('otp_sent', $this->transactionOf($payment)[0]);
    }

    public function test_while_one_press_makes_the_invoice_another_makes_none_and_after_two_minutes_it_is_taken_up(): void
    {
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000018, amount: 20);
        DB::table('mtn_cash_transactions')->update(['status' => 'creating', 'updated_at' => now()]);

        $this->press($payment)->assertStatus(503);
        $this->assertSame([], $this->asked);

        $this->travel(3)->minutes();
        $this->first = [['Errno' => 404]];
        $this->press($payment)->assertOk();
        $this->assertCount(1, $this->asked['pos_web/invoice/create']);
    }

    /** The unit is the terminal's own, and what is asked for in it is compared in it. */
    public function test_a_terminal_that_counts_in_another_unit_is_asked_and_believed_in_that_unit(): void
    {
        DB::table('mtn_cash_terminals')->update(['terminal_settings' => json_encode(['Currency' => ['Fractional' => 1]])]);
        $payment = $this->aPayment(amount: 5000);

        $this->post('/payment/mtn-cash/initiate', ['payment_id' => $payment, 'phone' => '0944123456'])->assertOk();
        $invoice = (int) DB::table('mtn_cash_transactions')->where('payment_id', $payment)->value('invoice');
        $this->receipts[$invoice] = ['Status' => self::PAID, 'Transaction' => 'T-7', 'Amount' => 5000];
        $this->confirm($payment)->assertOk();

        $this->assertSame(5000, $this->asked['pos_web/invoice/create'][0]['Amount']);
        $this->assertSame([$payment], self::$settled);
    }

    /** A row that says neither of the two is read as neither, and never as the real one. */
    public function test_a_gateway_that_is_neither_in_test_nor_live_asks_mtn_for_nothing(): void
    {
        DB::table('addon_settings')->where('key_name', 'mtn_cash')->update(['mode' => 'sandbox']);

        $this->press($this->aPayment(amount: 20))->assertStatus(503);

        $this->assertSame([], $this->asked);
    }

    /** What is not kept cannot be read by somebody else later. */
    public function test_of_an_answer_only_what_the_payment_needs_is_kept(): void
    {
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000020, amount: 20);
        $private = ['Phone' => '963944123456', 'Payer' => ['Name' => 'Somebody'], 'Code' => '123456', 'Error' => 'of 963944123456'];
        $kept = fn (): array => json_decode((string) DB::table('mtn_cash_transactions')->where('payment_id', $payment)->value('mtn_response'), true);

        $this->first = [['Errno' => 0, 'Receipt' => ['Status' => self::WAITING]], ['Errno' => 0, 'OperationNumber' => 77] + $private];
        $this->press($payment)->assertOk();
        $this->assertSame(['Errno' => 0], $kept());

        $this->first = [['Errno' => 12] + $private, ['Errno' => 404] + $private];
        $this->confirm($payment)->assertStatus(422);
        $this->assertSame(['Errno' => 12], $kept());

        $this->receipts[26010110000020] = ['Status' => self::PAID, 'Invoice' => 26010110000020, 'Amount' => 2000, 'Transaction' => 'T-10'] + $private;
        $this->confirm($payment)->assertOk();
        $this->assertSame(['Status' => self::PAID, 'Invoice' => 26010110000020, 'Amount' => 2000, 'Transaction' => 'T-10'], $kept());
    }

    /** @return array<string, array{?array<string, mixed>, float}> */
    public static function figuresNobodyCanAskForExactly(): array
    {
        return [
            'the terminal never said its unit' => [null, 20],
            'a unit that is none' => [['Currency' => ['Fractional' => 0]], 20],
            'a fraction at a terminal of whole pounds' => [['Currency' => ['Fractional' => 1]], 12.75],
        ];
    }

    #[DataProvider('figuresNobodyCanAskForExactly')]
    public function test_no_invoice_is_made_at_a_guessed_or_rounded_figure(?array $settings, float $amount): void
    {
        DB::table('mtn_cash_terminals')->update(['terminal_settings' => $settings === null ? null : json_encode($settings)]);

        $this->press($this->aPayment(amount: $amount))->assertStatus(422)->assertJsonPath('status', false);

        $this->assertSame([], $this->asked);
    }

    /** One that was made before the unit was asked for goes on being read as it was made. */
    public function test_an_older_invoice_of_a_terminal_that_never_said_its_unit_still_settles(): void
    {
        DB::table('mtn_cash_terminals')->update(['terminal_settings' => null]);
        $payment = $this->aPaymentWithAnInvoice(invoice: 26010110000019, amount: 49.95);
        $this->receipts[26010110000019] = ['Status' => self::PAID, 'Transaction' => 'T-9', 'Amount' => 4995];

        $this->confirm($payment)->assertOk();

        $this->assertSame([$payment], self::$settled);
    }

    /** An invoice holds a customer's payment and is read by the server, for the payment it settles, and for nobody who asks by its number. */
    public function test_no_address_of_the_website_reads_an_invoice(): void
    {
        $this->receipts[26010110000017] = ['Status' => self::PAID, 'Transaction' => 'T-5'];

        $this->get('/payment/mtn-cash/check-invoice?invoice=26010110000017')->assertNotFound();

        $this->assertSame([], $this->asked);
    }

    private function press(string $payment): TestResponse
    {
        return $this->post('/payment/mtn-cash/initiate', ['payment_id' => $payment, 'phone' => '0944123456']);
    }

    private function confirm(string $payment): TestResponse
    {
        return $this->post('/payment/mtn-cash/confirm', ['payment_id' => $payment, 'otp' => '123456']);
    }

    public function test_an_invoice_whose_customer_never_came_back_is_asked_about_and_settles_its_payment_once(): void
    {
        $payment = PaymentRequest::findOrFail($this->aPaymentWithAnInvoice(invoice: 26010110000012, amount: 1000));
        $ask = static fn (): bool => app(ConcludesAGatewayReturn::class)->settleWhereItWasPaid(
            gateway: 'mtn_cash',
            payment: $payment,
            state: GatewaysThatCanBeAsked::named('mtn_cash')->whatBecameOf($payment),
        );
        $this->assertFalse($ask(), 'MTN is still waiting for it');

        $this->receipts[26010110000012] = ['Status' => self::PAID, 'Invoice' => 26010110000012, 'Transaction' => 'T-1'];
        $this->assertTrue($ask());
        $this->assertTrue($ask());

        $this->assertSame([$payment->id], self::$settled);
        $this->assertSame([1, 'T-1'], $this->paidAndBy($payment->id));
    }

    private function aPayment(float $amount): string
    {
        $payment = $this->aPaidTopUp(customer: 1, amount: $amount, currency: 'SYP');
        DB::table('payment_requests')->where('id', $payment->id)->update(['is_paid' => 0, 'payment_method' => 'mtn_cash', 'success_hook' => __NAMESPACE__ . '\mtn_cash_test_hook']);

        return $payment->id;
    }

    private function aPaymentWithAnInvoice(int $invoice, float $amount): string
    {
        $payment = $this->aPayment(amount: $amount);
        DB::table('mtn_cash_transactions')->insert(['payment_id' => $payment, 'invoice' => $invoice, 'guid' => 'g', 'phone' => '963944123456', 'operation_number' => '77', 'status' => 'otp_sent']);

        return $payment;
    }

    /** @return array{int, ?string} */
    private function paidAndBy(string $payment): array
    {
        $row = DB::table('payment_requests')->where('id', $payment)->sole();

        return [(int) $row->is_paid, $row->transaction_id];
    }

    /** @return array{?string, ?string} */
    private function transactionOf(string $payment): array
    {
        $row = DB::table('mtn_cash_transactions')->where('payment_id', $payment)->sole();

        return [$row->status, $row->transaction_number];
    }
}
