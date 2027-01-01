<?php

namespace Tests\Feature\PaymentEngine\Iraq\AsiaPay;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayConnector;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayReference;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\PaysOnAPageInIraq;
use Tests\Support\Payments\SimulatedAsiaPay;

abstract class AsiaPayTestCase extends PaymentEngineTestCase
{
    use PaysOnAPageInIraq;

    protected SimulatedAsiaPay $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theEngineKnows(app(AsiaPayConnector::class), new FakeConnector());
        $this->provider = SimulatedAsiaPay::open();
        $this->account = $this->aShopOnAPage(gateway: AsiaPayConnector::KEY, merchant: 'MC-1', secrets: $this->keysOf(merchant: 'MC-1'));
    }

    protected function tearDown(): void
    {
        $this->forgetsTheNotices();
        parent::tearDown();
    }

    /** What a merchant is given, and the provider knows it too. @return array<string, string> */
    protected function keysOf(string $merchant): array
    {
        $this->provider->merchant(code: $merchant, app: 'app-' . $merchant, key: 'key-' . $merchant, secret: 'secret-' . $merchant, signs: 'signs-' . $merchant);

        return ['merchant_code' => $merchant, 'app_id' => 'app-' . $merchant, 'app_key' => 'key-' . $merchant, 'app_secret' => 'secret-' . $merchant, 'private_key' => 'signs-' . $merchant];
    }

    protected function aPayment(float $amount = 25000, ?int $order = null, string $market = 'IQ'): Attempt
    {
        return $this->anAttempt(market: $market, currency: 'IQD', amount: $amount, order: $order, gateway: AsiaPayConnector::KEY);
    }

    protected function paid(float $amount = 25000): Attempt
    {
        $attempt = $this->started($this->aPayment(amount: $amount));
        $reference = $this->provider->pay($this->numberOf($attempt));
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();
        $this->assertSettledOnce($attempt, $reference);

        return $this->rowOf($attempt)->toAttempt();
    }

    protected function numberOf(Attempt $attempt): string
    {
        return AsiaPayReference::of(id: $attempt->id);
    }

    protected function isTold(string $notification, ?PaymentGatewayAccount $at = null): TestResponse
    {
        return $this->tells(at: $at ?? $this->account, body: $notification);
    }
}
