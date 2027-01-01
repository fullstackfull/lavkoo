<?php

namespace Tests\Feature\PaymentEngine\Iraq\Wayl;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Iraq\Wayl\WaylConnector;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\PaysOnAPageInIraq;
use Tests\Support\Payments\SimulatedWayl;

abstract class WaylTestCase extends PaymentEngineTestCase
{
    use PaysOnAPageInIraq;

    protected SimulatedWayl $provider;

    /** A gateway of its own beside Wayl, as a direct account of a bank is. */
    protected FakeConnector $another;

    protected function setUp(): void
    {
        parent::setUp();
        $this->another = new FakeConnector();
        $this->theEngineKnows(app(WaylConnector::class), $this->another);
        $this->provider = SimulatedWayl::open();
        $this->account = $this->aShopOnAPage(gateway: WaylConnector::KEY, merchant: 'W-1', secrets: $this->keysOf(merchant: 'W-1'));
    }

    protected function tearDown(): void
    {
        $this->forgetsTheNotices();
        parent::tearDown();
    }

    /** What an account holds, and the provider knows its key too. @return array<string, string> */
    protected function keysOf(string $merchant, string $env = 'test'): array
    {
        $this->provider->merchant(key: 'key-' . $merchant, signs: 'signs-with-' . $merchant, env: $env);

        return ['api_key' => 'key-' . $merchant, 'webhook_secret' => 'signs-with-' . $merchant];
    }

    protected function aPayment(float $amount = 25000, ?int $order = null, string $market = 'IQ'): Attempt
    {
        return $this->anAttempt(market: $market, currency: 'IQD', amount: $amount, order: $order, gateway: WaylConnector::KEY);
    }

    protected function paid(float $amount = 25000, string $with = 'Card'): Attempt
    {
        $attempt = $this->started($this->aPayment(amount: $amount));
        $reference = $this->provider->pay($attempt->id, with: $with);
        $this->isTold($this->provider->notification($attempt->id))->assertOk();
        $this->assertSettledOnce($attempt, $reference);

        return $this->rowOf($attempt)->toAttempt();
    }

    /** @param array{0: string, 1: string} $notification */
    protected function isTold(array $notification, ?PaymentGatewayAccount $at = null): TestResponse
    {
        return $this->tells(at: $at ?? $this->account, body: $notification[0], headers: ['HTTP_X_WAYL_SIGNATURE_256' => $notification[1]]);
    }

    /** Another gateway is offered beside it for the same shop. */
    protected function alsoOffersAnother(string $gateway = FakeConnector::KEY): PaymentGatewayAccount
    {
        $company = $this->account->legal_entity_id;
        $account = $this->aMerchant(company: $company, country: 'IQ', gateway: $gateway);
        $this->anAssignment(account: $account, market: 'IQ', company: $company, currency: 'IQD');
        $this->isOffered(market: 'IQ', gateway: $gateway);

        return $account;
    }
}
