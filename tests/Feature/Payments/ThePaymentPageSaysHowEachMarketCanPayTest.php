<?php

namespace Tests\Feature\Payments;

use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Marketplace\ThreadsOfPayment;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\WaysToPayInEachMarket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/**
 * The head of the payment page says with what a customer of each open market can pay today, and it is what the checkout of that market would offer.
 * PayTabs takes the dinar and the riyal, Stripe takes the riyal and not the dinar.
 */
class ThePaymentPageSaysHowEachMarketCanPayTest extends PaymentCurrencyTestCase
{
    use BuildsStorefrontCatalog;
    use DrivesTheWebsitesPaymentPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aMultiCurrencyStore(activeCodes: ['SAR', 'KWD']);
        $this->buildTheWebPaymentPageWorld(gateways: ['paytabs', 'stripe']);
        $this->runStorefrontCountryMigration();
        Schema::dropIfExists('offline_payment_methods');
        Schema::create('offline_payment_methods', function ($table): void {
            $table->id();
            $table->string('method_name');
            $table->text('method_fields');
            $table->text('method_informations');
            $table->boolean('status')->default(1);
            $table->string('storefront_country', 2)->nullable();
            $table->timestamps();
        });
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => false,
            'gcc.storefronts.countries.QA.active' => false,
            'gcc.storefronts.countries.BH.active' => false,
            'gcc.storefronts.countries.OM.active' => false,
            'gcc.storefronts.currency.verified_three_decimal_gateways' => ['paytabs'],
            CurrencyMinorUnit::SWITCH => true,
        ]);
        $this->theGatewayIs(gateway: 'paytabs', isOn: false);
        $this->theGatewayIs(gateway: 'stripe', isOn: false);
        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment'] as $door) {
            $this->setSetting(type: $door, value: ['status' => 1]);
        }
        $this->setSetting(type: 'wallet_status', value: 0);
    }

    public function test_a_card_works_only_where_a_gateway_takes_the_money_of_the_market(): void
    {
        $this->theGatewayIs(gateway: 'stripe', isOn: true);

        $this->assertSame(['works', 'empty'], [$this->wayIn('SA', 'card'), $this->wayIn('KW', 'card')]);
        $this->assertSame([['stripe'], []], [$this->market('SA')['gateways'], $this->market('KW')['gateways']]);
    }

    public function test_a_gateway_in_its_test_mode_only_rehearses_and_beside_a_live_one_it_changes_nothing(): void
    {
        $this->theGatewayIs(gateway: 'paytabs', isOn: true, mode: 'test');
        $this->assertSame(['rehearses', 'rehearses'], [$this->wayIn('SA', 'card'), $this->wayIn('KW', 'card')]);

        $this->theGatewayIs(gateway: 'stripe', isOn: true);
        $this->assertSame(['works', 'rehearses'], [$this->wayIn('SA', 'card'), $this->wayIn('KW', 'card')]);
    }

    public function test_a_gateway_without_its_key_is_no_way_to_pay(): void
    {
        $this->theGatewayIs(gateway: 'stripe', isOn: true, key: '');

        $this->assertSame('empty', $this->wayIn('SA', 'card'));
    }

    public function test_a_transfer_works_in_the_market_of_its_account_and_only_while_the_account_is_on(): void
    {
        DB::table('offline_payment_methods')->insert([
            ['method_name' => 'Test account of Kuwait', 'method_fields' => '[]', 'method_informations' => '[]', 'status' => 1, 'storefront_country' => 'KW'],
            ['method_name' => 'Test account that is off', 'method_fields' => '[]', 'method_informations' => '[]', 'status' => 0, 'storefront_country' => null],
        ]);

        $this->assertSame(['empty', 'works'], [$this->wayIn('SA', 'transfer'), $this->wayIn('KW', 'transfer')]);
        $this->assertSame(['Test account of Kuwait'], $this->market('KW')['transfers']);
    }

    public function test_where_every_door_is_shut_nobody_can_pay_and_a_wallet_does_not_change_that(): void
    {
        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment'] as $door) {
            $this->setSetting(type: $door, value: ['status' => 0]);
        }
        $this->setSetting(type: 'wallet_status', value: 1);

        $this->assertSame(['cash' => 'shut', 'card' => 'shut', 'transfer' => 'shut', 'wallet' => 'works'], $this->market('SA')['ways']);
        $this->assertFalse($this->market('SA')['can_pay']);
    }

    public function test_only_open_markets_are_named_each_in_its_own_currency(): void
    {
        $this->assertSame(['SA' => 'SAR', 'KW' => 'KWD'], array_column($this->markets(), 'currency', 'market'));
    }

    /** The page of the routing rules draws the same answer as threads, and what a rule does to a thread. */
    public function test_a_thread_runs_where_the_company_takes_the_money_and_a_rule_cuts_it_or_puts_it_first(): void
    {
        $this->theGatewayIs(gateway: 'paytabs', isOn: true);
        $this->theGatewayIs(gateway: 'stripe', isOn: true);
        $rules = [
            ['name' => 'first', 'gateway_code' => 'stripe', 'action' => 'prefer', 'storefront' => 'SA', 'min_amount' => null],
            ['name' => 'small sums', 'gateway_code' => 'paytabs', 'action' => 'hide', 'storefront' => 'SA', 'min_amount' => 10],
            ['name' => 'not in Kuwait', 'gateway_code' => 'paytabs', 'action' => 'hide', 'storefront' => 'KW', 'min_amount' => null],
            ['name' => 'resting', 'gateway_code' => 'stripe', 'action' => 'hide', 'storefront' => 'SA', 'min_amount' => null, 'status' => 'inactive'],
        ];
        foreach ($rules as $rule) {
            DB::table('payment_routing_rules')->insert($rule + ['status' => 'active', 'priority' => 1]);
        }

        $drawn = app(ThreadsOfPayment::class)->seenBy(admin: null, gateways: ['paytabs', 'stripe'], rules: app(PaymentRoutingService::class)->rules());

        $this->assertSame(
            ['SA' => ['paytabs' => 'depends', 'stripe' => 'first'], 'KW' => ['paytabs' => 'cut']],
            array_column($drawn, 'threads', 'market'),
        );
    }

    private function theGatewayIs(string $gateway, bool $isOn, string $mode = 'live', string $key = 'a-test-key'): void
    {
        $values = json_encode(['gateway' => $gateway, 'mode' => $mode, 'status' => (int) $isOn, 'server_key' => $key]);
        DB::table('addon_settings')->where('key_name', $gateway)->update(['is_active' => (int) $isOn, 'mode' => $mode, 'live_values' => $values, 'test_values' => $values]);
    }

    private function wayIn(string $market, string $way): string
    {
        return $this->market($market)['ways'][$way];
    }

    private function market(string $market): array
    {
        return array_column($this->markets(), null, 'market')[$market];
    }

    private function markets(): array
    {
        return app(WaysToPayInEachMarket::class)->seenBy(admin: null);
    }
}
