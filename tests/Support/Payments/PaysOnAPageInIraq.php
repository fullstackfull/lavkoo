<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** Shops that collect dinars of Iraq on the page of a gateway, on the engine itself. Beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait PaysOnAPageInIraq
{
    use OpensLocalAccounts;

    protected PaymentGatewayAccount $account;

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    protected function theEngineKnows(PaymentConnector ...$connectors): void
    {
        $this->connectors(...$connectors);
        Schema::dropIfExists('payment_notices');
        (require database_path('migrations/' . self::NOTICES))->up();
    }

    /** @param array<string, string> $secrets */
    protected function aShopOnAPage(string $gateway, string $merchant, array $secrets, string $market = 'IQ'): PaymentGatewayAccount
    {
        return $this->aLocalShop(market: $market, currency: 'IQD', gateway: $gateway, merchant: $merchant, secrets: $secrets, methods: [PaymentMethodKind::HOSTED_PAGE]);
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

    /** @param array<string, string> $headers as a server holds them */
    protected function tells(PaymentGatewayAccount $at, string $body, array $headers = []): TestResponse
    {
        $address = route(NotificationAddress::ROUTE, ['gateway' => $at->gateway, 'account' => $at->webhook_path_token]);

        return $this->call('POST', $address, server: ['CONTENT_TYPE' => 'application/json', ...$headers], content: $body);
    }

    protected function giveBack(Attempt $paid, string $amount, string $askedAs): PaymentAttemptRefund
    {
        return app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($paid), amount: $amount, askedAs: $askedAs));
    }

    protected function assertStands(PaymentState $state, Attempt $attempt): void
    {
        $this->assertSame($state, $this->rowOf($attempt)->state);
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

    /** The earlier one may still take the money, so none is begun for this order through this gateway. */
    protected function assertNothingOpensFor(int $order, string $gateway, float $amount): void
    {
        $stored = [PaymentRequest::query()->count(), PaymentAttempt::query()->count()];
        try {
            $this->inStorefront('IQ', fn (): string => app(StartsAPayment::class)->begin(payment: $this->aPaymentFor(currency: 'IQD', amount: $amount, order: $order, gateway: $gateway)));
            $this->fail('A second one was begun.');
        } catch (PaymentIsStillDecidedException) {
            $this->assertSame($stored, [PaymentRequest::query()->count(), PaymentAttempt::query()->count()]);
        }
    }

    protected function saidLast(Attempt $attempt): ?string
    {
        return DB::table('payment_attempt_events')->where('attempt_id', $attempt->id)->orderByDesc('id')->value('said');
    }

    protected function forgetsTheNotices(): void
    {
        Schema::dropIfExists('payment_notices');
    }
}
