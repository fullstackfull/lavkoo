<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Kashier\KashierConnector;
use App\Services\Payments\Kashier\PaysFrom;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** A shop that collects through Kashier on the engine itself, against the simulator alone. Beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait PaysThroughKashier
{
    use OpensLocalAccounts;

    protected SimulatedKashier $provider;

    protected KashierWithAChosenWay $connector;

    protected PaymentGatewayAccount $account;

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    /** @param array<string, string> $instead fields of the account */
    protected function aShopWithKashier(array $instead = [], string $merchant = 'MID-1-1', string $market = 'EG'): PaymentGatewayAccount
    {
        if (!isset($this->provider)) {
            $this->connector = new KashierWithAChosenWay(app(KashierConnector::class));
            $this->connectors($this->connector);
            $this->provider = SimulatedKashier::open();
            Schema::dropIfExists('payment_notices');
            (require database_path('migrations/' . self::NOTICES))->up();
        }
        $keys = $this->keysOfKashier(merchant: $merchant);
        $this->provider->merchant(id: $merchant, secret: $keys['secret_key'], payment: $keys['payment_api_key']);

        return $this->aLocalShop(market: $market, currency: 'EGP', gateway: KashierConnector::KEY, merchant: $merchant, secrets: [...$keys, ...$instead], methods: app(KashierConnector::class)->describe()->methods);
    }

    /** @return array<string, string> */
    protected function keysOfKashier(string $merchant): array
    {
        return [
            'merchant_id' => $merchant, 'secret_key' => 'ksk_test_' . $merchant, 'payment_api_key' => 'payment-key-of-' . $merchant,
            'instapay_validity' => '30', 'instapay_qr_at' => SimulatedKashier::QR_AT,
        ];
    }

    /** @param array<string, string> $from what the customer pays from */
    protected function aKashierAttempt(ChosenWay|PaymentMethodKind|null $way, array $from = [], float $amount = 125.50, ?int $order = null, string $market = 'EG'): Attempt
    {
        $payment = $this->aPaymentFor(currency: 'EGP', amount: $amount, order: $order, gateway: KashierConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567', PaysFrom::KEPT_AS => $from]);
        $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
        $attempt = PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();

        if ($way !== null) {
            $this->connector->ways[$attempt->id] = $way instanceof PaymentMethodKind ? new ChosenWay(kind: $way) : $way;
        }

        return $attempt;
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

    /** @param array{0: string, 1: string} $notification */
    protected function isTold(array $notification, ?PaymentGatewayAccount $at = null): TestResponse
    {
        $address = route(NotificationAddress::ROUTE, ['gateway' => KashierConnector::KEY, 'account' => ($at ?? $this->account)->webhook_path_token]);

        return $this->call('POST', $address, server: ['HTTP_X_KASHIER_SIGNATURE' => $notification[1], 'CONTENT_TYPE' => 'application/json'], content: $notification[0]);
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

    protected function saidLast(Attempt $attempt): ?string
    {
        return DB::table('payment_attempt_events')->where('attempt_id', $attempt->id)->orderByDesc('id')->value('said');
    }
}
