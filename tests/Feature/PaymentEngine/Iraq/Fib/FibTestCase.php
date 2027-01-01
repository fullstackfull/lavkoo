<?php

namespace Tests\Feature\PaymentEngine\Iraq\Fib;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\Fib\FibConnector;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysInIraq;
use Tests\Support\Payments\SimulatedFib;

/** A shop of Iraq that collects through FIB, against the simulator alone. Every name and key is made up. */
abstract class FibTestCase extends PaymentEngineTestCase
{
    use PaysInIraq;

    protected SimulatedFib $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepWhatIsTold();
        $this->connectors(app(FibConnector::class));
        $this->provider = SimulatedFib::open();
        $this->account = $this->aShopWithFib();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        parent::tearDown();
    }

    /** @param array<string, string> $instead fields of the account */
    protected function aShopWithFib(array $instead = [], string $client = 'shop-1', string $market = 'IQ'): PaymentGatewayAccount
    {
        return $this->aLocalShop(market: $market, currency: 'IQD', gateway: FibConnector::KEY, merchant: $client, secrets: [...$this->keysOf($client), ...$instead], methods: [PaymentMethodKind::PROVIDER_APP]);
    }

    /** @return array<string, string> */
    protected function keysOf(string $client): array
    {
        $this->provider->client(id: $client, secret: 'secret-of-' . $client);

        return ['client_id' => $client, 'client_secret' => 'secret-of-' . $client, 'refundable_for' => 'P7D'];
    }

    protected function aPayment(float $amount = 25000, ?int $order = null): PaymentRequest
    {
        return $this->anIraqiPayment(gateway: FibConnector::KEY, amount: $amount, order: $order);
    }

    /** Begun, and its code shown. */
    protected function shown(float $amount = 25000, ?int $order = null, string $market = 'IQ'): Attempt
    {
        return $this->started($this->begins($this->aPayment(amount: $amount, order: $order), market: $market));
    }

    protected function paid(float $amount = 25000): Attempt
    {
        $attempt = $this->shown(amount: $amount);
        $this->provider->pay($attempt->providerReference);
        $this->isTold($this->provider->notification($attempt->providerReference))->assertOk();
        $this->assertSettledOnce($attempt, $attempt->providerReference);

        return $this->rowOf($attempt)->toAttempt();
    }
}
