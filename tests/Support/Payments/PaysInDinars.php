<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** A shop that collects dinars through Qi Card or ZainCash on the engine itself. Beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait PaysInDinars
{
    use OpensLocalAccounts;

    protected PaymentGatewayAccount $account;

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    protected function aShopInDinars(PaymentConnector $connector, string $merchant, array $secrets, string $market = 'IQ'): PaymentGatewayAccount
    {
        if (!Schema::hasTable('payment_notices')) {
            $this->connectors($connector, $this->fake);
            (require database_path('migrations/' . self::NOTICES))->up();
        }

        return $this->aLocalShop(market: $market, currency: 'IQD', gateway: $connector->describe()->key, merchant: $merchant, secrets: $secrets, methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD, PaymentMethodKind::MOBILE_WALLET]);
    }

    protected function opened(?int $order = null, float $amount = 25000, string $market = 'IQ'): Attempt
    {
        return $this->anAttempt(market: $market, currency: 'IQD', amount: $amount, order: $order, gateway: $this->account->gateway);
    }

    protected function started(?int $order = null, float $amount = 25000, string $market = 'IQ'): Attempt
    {
        $attempt = $this->opened(order: $order, amount: $amount, market: $market);
        $this->opensThePage($attempt);

        return $this->rowOf($attempt)->toAttempt();
    }

    protected function opensThePage(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));
    }

    protected function comesBack(Attempt $attempt, array $saying = []): TestResponse
    {
        return $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]) . ($saying === [] ? '' : '?' . http_build_query($saying)));
    }

    /** @param array{content: string, headers?: array<string, string>} $notification */
    protected function isTold(array $notification, ?PaymentGatewayAccount $at = null): TestResponse
    {
        $account = $at ?? $this->account;

        return $this->call('POST', route(NotificationAddress::ROUTE, ['gateway' => $account->gateway, 'account' => $account->webhook_path_token]), server: [
            'CONTENT_TYPE' => 'application/json', ...$notification['headers'] ?? [],
        ], content: $notification['content']);
    }

    protected function asksAgain(Attempt $attempt): PaymentState
    {
        return app(AsksTheProvider::class)->read(attemptId: $attempt->id)->state;
    }

    protected function giveBack(Attempt $paid, string $amount, string $askedAs): PaymentAttemptRefund
    {
        return app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($paid), amount: $amount, askedAs: $askedAs));
    }

    protected function leftOf(Attempt $paid): string
    {
        return app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid));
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

    /** The earlier one may still take the money, so no second one is begun, through this gateway or another. */
    protected function assertNothingElseOpensFor(int $order): void
    {
        foreach ([$this->account->gateway, FakeConnector::KEY] as $gateway) {
            $stored = PaymentAttempt::query()->count();
            try {
                $this->anAttempt(market: 'IQ', currency: 'IQD', amount: 25000, order: $order, gateway: $gateway);
                $this->fail("A second one was begun through {$gateway}.");
            } catch (PaymentIsStillDecidedException) {
                $this->assertSame($stored, PaymentAttempt::query()->count());
            }
        }
    }

    /** Another gateway in the same market, which would take the money if it were let. */
    protected function anotherGatewayBesideIt(): void
    {
        $other = $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ');
        $this->anAssignment(account: $other, market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD');
        $this->isOffered(market: 'IQ');
    }

    protected function saidLast(Attempt $attempt): ?string
    {
        return DB::table('payment_attempt_events')->where('attempt_id', $attempt->id)->orderByDesc('id')->value('said');
    }
}
