<?php

namespace Tests\Feature\PaymentEngine\Iraq\QiCard;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\QiCard\QiCardConnector;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysInDinars;
use Tests\Support\Payments\SimulatedQiCard;

abstract class QiCardTestCase extends PaymentEngineTestCase
{
    use PaysInDinars;

    protected SimulatedQiCard $qi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->qi = SimulatedQiCard::open();
        $this->account = $this->aTerminal('T-1');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        parent::tearDown();
    }

    protected function aTerminal(string $id, string $market = 'IQ'): PaymentGatewayAccount
    {
        return $this->aShopInDinars(connector: app(QiCardConnector::class), merchant: $id, secrets: $this->qi->terminal($id), market: $market);
    }

    protected function paid(?int $order = null): Attempt
    {
        $attempt = $this->started(order: $order);
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->qi->notification($number))->assertOk();
        $this->assertSettledOnce($attempt, $number);

        return $this->rowOf($attempt)->toAttempt();
    }
}
