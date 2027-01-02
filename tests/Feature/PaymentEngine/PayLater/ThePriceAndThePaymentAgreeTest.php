<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Models\LegalEntity;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\Payments\BuildsAPayLaterShop;
use Tests\Support\Payments\ShowsPayPlans;
use Tests\Support\Payments\SimulatedInstalments;

/**
 * What the app shows under the sum of a basket and where the same basket is paid: one account, one amount and one currency. Each account here has names of
 * its own, so a plan drawn for another one is seen.
 */
class ThePriceAndThePaymentAgreeTest extends ApiAddressTestCase
{
    use BuildsAPayLaterShop;
    use BuildsAuditLogTable;
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use ShowsPayPlans;

    private const CURRENCIES = ['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD', 'BH' => 'BHD', 'OM' => 'OMR'];

    private const EVERYBODY = ['tabby', 'tamara', 'deema', 'madfu', 'taly'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePayLaterShop();
        $this->installTheTablesOfThePlans();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function contracts(): array
    {
        return [
            'Tabby in Saudi Arabia' => ['SA', 'tabby'],
            'Tamara in Saudi Arabia' => ['SA', 'tamara'],
            'Tabby in the Emirates' => ['AE', 'tabby'],
            'Tamara in the Emirates' => ['AE', 'tamara'],
            'deema in Kuwait' => ['KW', 'deema'],
            'Taly in Kuwait' => ['KW', 'taly'],
        ];
    }

    #[DataProvider('contracts')]
    public function test_the_plan_is_drawn_for_the_account_that_is_paid(string $market, string $gateway): void
    {
        $company = $this->aCompanyIn($market);
        $ofSmallOrders = $this->anAccountOf($gateway, $market, $company, name: 'small');
        $ofLargeOrders = $this->anAccountOf($gateway, $market, $company, name: 'large');
        $this->takes($ofSmallOrders, $market, $company, self::CURRENCIES[$market], ['max_amount' => '20', 'priority' => 1]);
        $this->takes($ofLargeOrders, $market, $company, self::CURRENCIES[$market], ['min_amount' => '20.01', 'priority' => 2]);
        $this->marketShows($market, array_fill_keys(self::EVERYBODY, ['product' => true, 'cart' => true]));
        $customer = $this->makeCustomer();

        $this->asksToPayLater(gateway: $gateway, market: $market, customer: $customer)->assertOk();
        $route = PaymentAttempt::query()->sole()->toAttempt()->route;
        $shown = $this->underTheBasketOf($customer, $market);

        $this->assertSame($ofLargeOrders->id, $route->accountId);
        $this->assertSame([$gateway], $shown['order'], 'nobody without a contract');
        $this->assertSame([$route->currency, $route->market], [$shown['currency'], $shown['market']]);
        $this->assertEqualsWithDelta((float) $route->amount, (float) $shown['amount']['value'], 0.0001);
        $drawn = json_encode($shown['providers'][0]['widget']);
        $this->assertStringContainsString($this->markOf($gateway, 'large'), $drawn);
        $this->assertStringNotContainsString($this->markOf($gateway, 'small'), $drawn);
    }

    public function test_two_companies_of_one_market_are_both_shown_and_both_can_be_paid(): void
    {
        foreach (['SA' => ['tabby', 'tamara'], 'KW' => ['deema', 'taly']] as $market => $gateways) {
            $company = $this->aCompanyIn($market);
            foreach ($gateways as $gateway) {
                $this->takes($this->anAccountOf($gateway, $market, $company, name: 'large'), $market, $company, self::CURRENCIES[$market]);
            }
            $this->marketShows($market, array_fill_keys(self::EVERYBODY, ['product' => true, 'cart' => true]));
            $customer = $this->makeCustomer();

            $this->asksToPayLater(gateway: $gateways[0], market: $market, customer: $customer)->assertOk();

            $this->assertEqualsCanonicalizing($gateways, $this->underTheBasketOf($customer, $market)['order']);
        }
    }

    /** @return array<string, array{string}> */
    public static function markets(): array
    {
        return ['Saudi Arabia' => ['SA'], 'the Emirates' => ['AE'], 'Kuwait' => ['KW'], 'Bahrain' => ['BH'], 'Oman' => ['OM']];
    }

    #[DataProvider('markets')]
    public function test_switched_on_without_a_contract_nothing_is_shown_and_nothing_is_started(string $market): void
    {
        $this->aCompanyIn($market);
        foreach (self::EVERYBODY as $gateway) {
            PaymentGatewayOffer::query()->create(['gateway' => $gateway, 'market' => $market, 'is_on' => true, 'environment' => 'test']);
        }
        array_map(fn (string $gateway) => $this->isGoverned(gateway: $gateway, market: $market), ['tabby', 'tamara']);
        $this->marketShows($market, array_fill_keys(self::EVERYBODY, ['product' => true, 'cart' => true]));
        $customer = $this->makeCustomer();

        $this->asksToPayLater(gateway: 'tabby', market: $market, customer: $customer)->assertForbidden();

        $shown = $this->underTheBasketOf($customer, $market);
        $this->assertSame([[], [], []], [$shown['order'], $shown['waiting'], $shown['providers']]);
        $this->assertSame(0, PaymentAttempt::query()->count());
    }

    private function anAccountOf(string $gateway, string $market, LegalEntity $company, string $name): PaymentGatewayAccount
    {
        $keys = [
            'tabby' => ['secret_key' => "sk_test_{$name}", 'public_key' => $this->markOf('tabby', $name), 'merchant_id' => "shop-{$name}"],
            'tamara' => ['api_key' => "token-{$name}", 'public_key' => $this->markOf('tamara', $name)],
            'deema' => [...SimulatedInstalments::DEEMA, 'public_key' => $this->markOf('deema', $name)],
            'taly' => [...SimulatedInstalments::TALY, 'number_of_payments' => $name === 'large' ? '4' : '3'],
        ];

        return $this->aMerchant(company: $company, country: $market, gateway: $gateway, merchant: "{$gateway}-{$name}", secrets: [
            'webhook_secret' => self::SAID_BETWEEN_US, ...$keys[$gateway],
        ], facts: ['merchant_country' => $market, ...($gateway === 'tabby' ? ['region' => strtolower($market)] : [])]);
    }

    /** What is seen of an account in what is drawn for it. Taly's widget names no merchant, so its two accounts have contracts of three and of four. */
    private function markOf(string $gateway, string $name): string
    {
        return $gateway === 'taly' ? '"installmenttype":"' . ($name === 'large' ? 4 : 3) . '"' : "pk_test_of_{$name}";
    }

    /** @return array<string, mixed> */
    private function underTheBasketOf(User $customer, string $market): array
    {
        return $this->asTheApp(customer: $customer, country: $market)->postJson('/api/v1/pay-plans/basket', ['customer_id' => $customer->id, 'is_guest' => 0])->assertOk()->json();
    }
}
