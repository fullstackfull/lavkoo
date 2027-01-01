<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** A shop of Iraq on the engine itself, for FastPay and for FIB. Beside {@see BuildsPaymentEngineWorld}. */
trait PaysInIraq
{
    use OpensLocalAccounts;

    protected PaymentGatewayAccount $account;

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    protected function keepWhatIsTold(): void
    {
        Schema::dropIfExists('payment_notices');
        (require database_path('migrations/' . self::NOTICES))->up();
    }

    protected function anIraqiPayment(string $gateway, float $amount = 25000, ?int $order = null, string $platform = 'web'): PaymentRequest
    {
        $payment = $this->aPaymentFor(currency: 'IQD', amount: $amount, order: $order, gateway: $gateway);
        $payment->payment_platform = $platform;
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+9647501234567']);

        return $payment;
    }

    protected function begins(PaymentRequest $payment, string $market = 'IQ'): Attempt
    {
        $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return app(PaymentAttempts::class)->ofPayment((string) $payment->id);
    }

    protected function opensThePage(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));
    }

    protected function started(Attempt $attempt): Attempt
    {
        $this->opensThePage($attempt);

        return $this->rowOf($attempt)->toAttempt();
    }

    protected function comesBack(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]));
    }

    /** @param array<string, mixed> $notification */
    protected function isTold(array $notification, ?PaymentGatewayAccount $at = null, bool $asAForm = false): TestResponse
    {
        $account = $at ?? $this->account;
        $address = route(NotificationAddress::ROUTE, ['gateway' => $account->gateway, 'account' => $account->webhook_path_token]);

        return $asAForm ? $this->post($address, $notification) : $this->postJson($address, $notification);
    }

    protected function assertStands(PaymentState $state, Attempt $attempt, ?AttemptRaised $raised = null): void
    {
        $row = $this->rowOf($attempt);
        $this->assertSame([$state, $raised], [$row->state, $row->raised]);
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
    }

    protected function assertSettledOnce(Attempt $attempt, string $reference): void
    {
        $row = $this->rowOf($attempt);
        $payment = PaymentRequest::query()->findOrFail($attempt->paymentRequestId);

        $this->assertSame([PaymentState::COLLECTED, null, $reference], [$row->state, $row->raised, $row->provider_reference]);
        $this->assertSame([true, $reference, 1], [(bool) $payment->is_paid, $payment->transaction_id, CountsWhatWasPaidFor::$times[$payment->id] ?? 0]);
    }

    /** The earlier one may still take the money, so this one is not begun. */
    protected function assertIsStillDecided(PaymentRequest $payment): void
    {
        $stored = PaymentAttempt::query()->count();
        try {
            $this->begins($payment);
        } catch (PaymentIsStillDecidedException) {
            $this->assertSame($stored, PaymentAttempt::query()->count());

            return;
        }
        $this->fail('A second one was begun.');
    }

    protected function saidLast(Attempt $attempt): ?string
    {
        return DB::table('payment_attempt_events')->where('attempt_id', $attempt->id)->orderByDesc('id')->value('said');
    }

    protected function giveBack(Attempt $paid, string $amount, string $askedAs = 'one'): PaymentAttemptRefund
    {
        return app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($paid), amount: $amount, askedAs: $askedAs));
    }

    /** Nothing that names the payer or a key stands anywhere in what was stored of a payment. */
    protected function assertNothingPrivateWasKept(string ...$private): void
    {
        $stored = '';
        foreach (['payment_attempts', 'payment_attempt_events', 'payment_attempt_refunds', 'payment_notices'] as $table) {
            $stored .= json_encode(DB::table($table)->get(), JSON_UNESCAPED_SLASHES);
        }
        foreach ($private as $word) {
            $this->assertStringNotContainsString($word, $stored);
        }
    }
}
