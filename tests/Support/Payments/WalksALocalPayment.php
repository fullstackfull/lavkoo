<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** The steps of a customer through a payment of the engine, beside {@see BuildsPaymentEngineWorld} and {@see OpensLocalAccounts}. */
trait WalksALocalPayment
{
    protected function aPaymobAttempt(string $market, string $currency, float $amount, ?int $order = null): Attempt
    {
        $payment = $this->aPaymentFor(currency: $currency, amount: $amount, order: $order, gateway: PaymobConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();
    }

    protected function started(Attempt $attempt): Attempt
    {
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));

        return $this->rowOf($attempt)->toAttempt();
    }

    protected function comesBack(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]));
    }

    /** What the door for notifications does with one: the account it names has to vouch for it before it is heard. */
    protected function isHeard(Request $notification, int $accountId): bool
    {
        $account = PaymentGatewayAccount::query()->findOrFail($accountId);
        $connector = app(PaymobConnector::class);

        return $connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $notification)
            && app(AsksTheProvider::class)->hearANotice(account: $account, notice: $connector->noticeOf(notification: $notification)) !== null;
    }

    protected function assertLeftToAPerson(Attempt $attempt): void
    {
        $row = $this->rowOf($attempt);

        $this->assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], [$row->state, $row->raised]);
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
        $this->assertSame(1, DB::table('payment_follow_ups')->count(), 'It is on the list of payments to look at.');
    }

    protected function assertSettledOnce(Attempt $attempt, string $reference): void
    {
        $row = $this->rowOf($attempt);
        $payment = PaymentRequest::query()->findOrFail($attempt->paymentRequestId);

        $this->assertSame([PaymentState::COLLECTED, null, $reference], [$row->state, $row->raised, $row->provider_reference]);
        $this->assertSame([true, $reference, 1], [(bool) $payment->is_paid, $payment->transaction_id, CountsWhatWasPaidFor::$times[$payment->id] ?? 0]);
    }
}
