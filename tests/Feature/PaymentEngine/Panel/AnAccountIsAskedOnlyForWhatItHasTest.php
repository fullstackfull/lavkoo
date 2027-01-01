<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\CredentialField;
use Illuminate\Testing\TestResponse;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeConnectorWithNumbers;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** A key that only the accounts of one region have, and a way the account holds no number for. */
class AnAccountIsAskedOnlyForWhatItHasTest extends TestCase
{
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    private const OF_ONE_REGION = 'wallet_number';

    private FakeConnectorWithNumbers $connector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connector = new FakeConnectorWithNumbers([
            'regions' => ['uae' => 'https://uae.provider.test', 'egypt' => 'https://egypt.provider.test'],
            'methods' => [PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY, PaymentMethodKind::HOSTED_PAGE],
            'fields' => [
                new CredentialField(name: FakeConnector::SECRET, words: 'api_key'),
                new CredentialField(name: self::OF_ONE_REGION, words: 'number', isSecret: false, regions: ['egypt']),
            ],
        ]);
        $this->connector->numbers = ['AED' => [new ChosenWay(kind: PaymentMethodKind::CARD, integration: '11')]];
        $this->openTheShopOnTheEngine(known: [$this->connector]);
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_a_key_of_one_region_is_asked_for_there_and_refused_elsewhere(): void
    {
        $this->assertStringContainsString('data-k-of-region="egypt"', $this->page('/' . FakeConnector::KEY . '/contract?market=AE'));
        $new = ['gateway' => FakeConnector::KEY, 'label' => 'One', 'market' => 'AE', 'environment' => 'test', 'external_merchant' => 'M-1'];

        $this->send('/accounts', $new + ['region' => 'egypt', 'keys' => [FakeConnector::SECRET => 'made-up']])->assertSessionHasErrors('keys.' . self::OF_ONE_REGION);
        $this->send('/accounts', $new + ['region' => 'uae', 'keys' => [FakeConnector::SECRET => 'made-up', self::OF_ONE_REGION => '7']])->assertSessionHasErrors('keys.' . self::OF_ONE_REGION);
        $this->assertSame(0, PaymentGatewayAccount::query()->count());

        $this->send('/accounts', $new + ['region' => 'uae', 'keys' => [FakeConnector::SECRET => 'made-up', self::OF_ONE_REGION => '']])->assertSessionHasNoErrors();
        $this->assertSame('uae', PaymentGatewayAccount::query()->sole()->region);
        $this->assertStringNotContainsString('keys[' . self::OF_ONE_REGION . ']', $this->page('/' . FakeConnector::KEY . '?section=accounts'));
    }

    public function test_a_market_is_given_only_the_ways_the_account_can_open_and_the_page_says_why_not(): void
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'), facts: ['region' => 'uae']);
        $this->send('/' . FakeConnector::KEY . '/markets', ['rows' => [$account->id => ['', 'AE']]]);

        $page = $this->page('/' . FakeConnector::KEY . '?section=channels');

        $this->assertMatchesRegularExpression('/value="card"\s+checked/', $page);
        $this->assertMatchesRegularExpression('/value="hosted_page"\s+checked/', $page);
        $this->assertMatchesRegularExpression('/value="apple_pay"\s+disabled/', $page);
        $this->assertStringContainsString(translate(FakeConnectorWithNumbers::NO_NUMBER), $page);
    }

    public function test_a_gateway_that_is_one_page_says_who_chooses_the_ways_inside_it(): void
    {
        $this->connectors(new FakeConnector(['methods' => [PaymentMethodKind::HOSTED_PAGE]]));
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $this->send('/' . FakeConnector::KEY . '/markets', ['rows' => [$account->id => ['', 'AE']]]);

        $this->assertStringContainsString(translate('the_provider_chooses_the_ways_to_pay_inside_its_own_page'), $this->page('/' . FakeConnector::KEY . '?section=channels'));
    }

    private function page(string $address): string
    {
        return $this->inside(html: $this->get(self::GATEWAYS . $address)->assertOk()->getContent());
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form): TestResponse
    {
        return $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::GATEWAYS . $address, $form)->assertRedirect();
    }
}
