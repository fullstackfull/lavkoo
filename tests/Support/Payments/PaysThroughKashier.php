<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Kashier\KashierConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** A shop that collects through Kashier on the engine itself, against the simulator alone. Beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait PaysThroughKashier
{
    use OpensLocalAccounts;

    protected SimulatedKashier $provider;

    protected PaymentGatewayAccount $account;

    /** What the account is opened for in its shop. */
    private const WAYS = [
        'card', 'apple_pay', 'hosted_page', 'instapay', 'mobile_wallet', 'pay_code:basata', 'pay_code:fawry', 'bank_instalments', 'pay_later:valu', 'pay_later:forsa', 'pay_later:erada',
    ];

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    /** @param array<string, string> $instead fields of the account */
    protected function aShopWithKashier(array $instead = [], string $merchant = 'MID-1-1', string $market = 'EG'): PaymentGatewayAccount
    {
        if (!isset($this->provider)) {
            $this->connectors(app(KashierConnector::class));
            $this->provider = SimulatedKashier::open();
            Schema::dropIfExists('payment_notices');
            (require database_path('migrations/' . self::NOTICES))->up();
        }
        $keys = $this->keysOfKashier(merchant: $merchant);
        $this->provider->merchant(id: $merchant, secret: $keys['secret_key'], payment: $keys['payment_api_key']);

        $account = $this->aLocalShop(market: $market, currency: 'EGP', gateway: KashierConnector::KEY, merchant: $merchant, secrets: [...$keys, ...$instead], methods: app(KashierConnector::class)->describe()->methods);
        foreach (self::WAYS as $way) {
            [$kind, $programme] = [...explode(':', $way), ''];
            PaymentAccountWay::query()->create([
                'account_id' => $account->id, 'market' => $market, 'company_id' => $account->legal_entity_id, 'currency' => 'EGP', 'kind' => $kind, 'programme' => $programme, 'pays' => true, 'shows' => true,
            ]);
        }

        return $account;
    }

    /** @return array<string, string> */
    protected function keysOfKashier(string $merchant): array
    {
        return [
            'merchant_id' => $merchant, 'secret_key' => 'ksk_test_' . $merchant, 'payment_api_key' => 'payment-key-of-' . $merchant,
            'instapay_validity' => '30', 'instapay_qr_at' => SimulatedKashier::QR_AT,
        ];
    }

    /** @param array{address?: string, agreed?: bool} $from where the customer is asked for the money */
    protected function aKashierAttempt(ChosenWay|PaymentMethodKind $way, array $from = [], ?int $order = null, string $market = 'EG'): Attempt
    {
        $payment = $this->aKashierPayment(way: $way, from: $from, order: $order);
        $this->begins($payment, $market);

        return PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();
    }

    /** @param array{address?: string, agreed?: bool} $from */
    protected function aKashierPayment(ChosenWay|PaymentMethodKind $way, array $from = [], ?int $order = null): PaymentRequest
    {
        $way = $way instanceof PaymentMethodKind ? new ChosenWay(kind: $way) : $way;
        $payment = $this->aPaymentFor(currency: 'EGP', amount: 125.50, order: $order, gateway: KashierConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $payment->additional_data = json_encode([
            ...json_decode($payment->additional_data, true),
            StartsAPayment::WAY => array_filter(['kind' => $way->kind->value, 'programme' => $way->programme, 'plan' => $way->plan]),
            StartsAPayment::PAYS_FROM => $from,
        ]);

        return $payment;
    }

    /** @return string where the customer is sent */
    protected function begins(PaymentRequest $payment, string $market = 'EG'): string
    {
        return $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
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

    /** The earlier one may still take the money, so this one is not begun. */
    protected function assertIsStillDecided(PaymentRequest $payment): void
    {
        $stored = [PaymentRequest::query()->count(), PaymentAttempt::query()->count()];
        try {
            $this->begins($payment);
            $this->fail('A second one was begun.');
        } catch (PaymentIsStillDecidedException) {
            $this->assertSame($stored, [PaymentRequest::query()->count(), PaymentAttempt::query()->count()]);
        }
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
