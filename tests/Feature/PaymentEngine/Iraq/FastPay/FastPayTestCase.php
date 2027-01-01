<?php

namespace Tests\Feature\PaymentEngine\Iraq\FastPay;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\FastPay\FastPayConnector;
use App\Services\Payments\Iraq\FastPay\FastPayOrder;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysInIraq;
use Tests\Support\Payments\SimulatedFastPay;

/** A shop of Iraq that collects through FastPay, against the simulator alone. Every name and key is made up. */
abstract class FastPayTestCase extends PaymentEngineTestCase
{
    use PaysInIraq;

    protected SimulatedFastPay $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepWhatIsTold();
        $this->connectors(app(FastPayConnector::class));
        $this->provider = SimulatedFastPay::open();
        $this->account = $this->aShopWithFastPay();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        parent::tearDown();
    }

    /** @param array<string, string> $instead fields of the account */
    protected function aShopWithFastPay(array $instead = [], string $store = 'STORE-1', string $market = 'IQ'): PaymentGatewayAccount
    {
        return $this->aLocalShop(market: $market, currency: 'IQD', gateway: FastPayConnector::KEY, merchant: $store, secrets: [...$this->keysOf($store), ...$instead], methods: [PaymentMethodKind::HOSTED_PAGE]);
    }

    /** @return array<string, string> */
    protected function keysOf(string $store): array
    {
        $this->provider->store(id: $store, password: 'password-of-' . $store, refund: 'refund-secret-of-' . $store);

        return ['store_id' => $store, 'store_password' => 'password-of-' . $store, 'refund_secret_key' => 'refund-secret-of-' . $store, 'api_url' => SimulatedFastPay::ADDRESS];
    }

    protected function aPayment(float $amount = 25000, ?int $order = null): PaymentRequest
    {
        return $this->anIraqiPayment(gateway: FastPayConnector::KEY, amount: $amount, order: $order);
    }

    /** Begun, and its page opened. */
    protected function onThePage(float $amount = 25000, ?int $order = null, string $market = 'IQ'): Attempt
    {
        return $this->started($this->begins($this->aPayment(amount: $amount, order: $order), market: $market));
    }

    protected function numberOf(Attempt $attempt): string
    {
        return FastPayOrder::of(attemptId: $attempt->id);
    }

    protected function paid(float $amount = 25000): Attempt
    {
        $attempt = $this->onThePage(amount: $amount);
        $this->assertSettledOnce($attempt, $this->paysAndComesBack($attempt));

        return $this->rowOf($attempt)->toAttempt();
    }

    private function paysAndComesBack(Attempt $attempt): string
    {
        $transaction = $this->provider->pay($this->numberOf($attempt));
        $this->comesBack($attempt);

        return $transaction;
    }
}
