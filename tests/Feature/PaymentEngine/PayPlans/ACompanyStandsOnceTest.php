<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Models\PayPlanMark;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsAPayLaterCheckout;

/** The app is told of one company once, whether it has a row among the gateways, an account for paying later or both, and with the logo its provider gave. */
class ACompanyStandsOnceTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use BuildsApiConfigWorld;

    private const CONFIG = '/api/v1/config';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        $this->addWhatTheConfigAnswerReads();
        $this->theThreeWaysToPayTheAnswerReports();
        $this->switchAGatewayOn('paytabs');
        $this->switchAGatewayOn('tabby');
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        config([ThreeDecimalGateways::SETTING => ['tabby', 'paytabs'], CurrencyMinorUnit::SWITCH => true]);
        clearWebConfigCacheKeys();
        $this->serveAsHttpRequest(self::CONFIG);
    }

    /** @return array<string, mixed> */
    private function told(): array
    {
        // With the add-on of the gateways every row of the settings is a gateway, and that is where a company can stand twice.
        config(['get_payment_publish_status' => 1]);

        return json_decode($this->getJson(self::CONFIG, ['X-Storefront' => 'KW'])->assertOk()->getContent(), true);
    }

    public function test_a_company_with_both_stands_among_the_ways_to_pay_later_alone(): void
    {
        $told = $this->told();

        $this->assertSame(['paytabs'], array_column($told['storefront_payment_methods'], 'key_name'));
        $this->assertSame(['tabby'], array_column($told['storefront_pay_later_methods'], 'key_name'));
    }

    public function test_the_list_an_older_app_reads_is_what_it_was(): void
    {
        $now = $this->told();
        config(['gcc.payments.bnpl.mode' => 'off']);
        $off = $this->told();

        $this->assertEqualsCanonicalizing(['paytabs', 'tabby'], array_column($off['payment_methods'], 'key_name'));
        $this->assertSame($off['payment_methods'], $now['payment_methods']);
        $this->assertArrayNotHasKey('storefront_pay_later_methods', $off);
    }

    public function test_the_app_finds_the_logo_by_the_name_of_its_file(): void
    {
        $picture = fn (): string => $this->told()['storefront_pay_later_methods'][0]['additional_datas']['gateway_image'];
        $this->assertSame('', $picture(), 'an installed app is told what it was told before');

        (require database_path('migrations/2027_08_10_100000_create_pay_plan_tables.php'))->up();
        $this->assertSame('', $picture(), 'no logo is made up');

        PayPlanMark::create(['gateway' => 'tabby', 'light' => 'trial-light.webp', 'dark' => null, 'source' => 'a trial file']);
        $this->assertSame('trial-light.webp', $picture());
    }
}
