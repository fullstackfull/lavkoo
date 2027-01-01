<?php

namespace Tests\Feature\PaymentEngine\Iraq\ZainCash;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\ZainCash\ZainCashConnector;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysInDinars;
use Tests\Support\Payments\SimulatedZainCash;

abstract class ZainCashTestCase extends PaymentEngineTestCase
{
    use PaysInDinars;

    protected SimulatedZainCash $zain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zain = SimulatedZainCash::open();
        $this->account = $this->aClient('C-1');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        parent::tearDown();
    }

    protected function aClient(string $id, string $market = 'IQ'): PaymentGatewayAccount
    {
        return $this->aShopInDinars(connector: app(ZainCashConnector::class), merchant: $id, secrets: $this->zain->client($id), market: $market);
    }

    protected function paid(?int $order = null): Attempt
    {
        $attempt = $this->started(order: $order);
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);

        return $this->rowOf($attempt)->toAttempt();
    }
}
