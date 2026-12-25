<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Models\PaymentRoutingRule;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsAPayLaterCheckout;

/**
 * GET /api/v1/config tells the customer app how an order of its storefront may be paid later (D2-09), as the website's payment page is told of one
 * order. The app draws its ways of paying from this answer, which it reads before there is an order; so what it is told is every method the market may
 * use and the orders each is for, and {@see AnOrderIsOfferedPayLaterOnlyWhereItCanBePaidLaterTest} holds what happens to the one it then starts.
 *
 * It is a list of its own. The two lists beside it are what a wallet is topped up with as well, and a wallet topped up on credit would be a loan.
 */
class TheAppIsToldTheWaysToPayLaterTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use BuildsApiConfigWorld;

    private const CONFIG = '/api/v1/config';

    private const WAYS_TO_PAY_LATER = 'storefront_pay_later_methods';

    private const THE_SHOPS_GATEWAY = 'paytabs';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        $this->addWhatTheConfigAnswerReads();
        $this->theThreeWaysToPayTheAnswerReports();
        $this->switchAGatewayOn(self::THE_SHOPS_GATEWAY);
        // Delivery is charged once per order, so the Kuwaiti basket comes to 55.000.
        $this->setSetting('shipping_method', 'inhouse_shipping');
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        config([ThreeDecimalGateways::SETTING => ['tabby', self::THE_SHOPS_GATEWAY], CurrencyMinorUnit::SWITCH => true]);
        clearWebConfigCacheKeys();
        $this->serveAsHttpRequest(self::CONFIG);
    }

    /** @return array<string, mixed> the whole answer, as the app of this storefront reads it */
    private function whatTheAppIsTold(string $country = 'KW'): array
    {
        return json_decode($this->getJson(self::CONFIG, ['X-Storefront' => $country])->assertOk()->getContent(), true);
    }

    public function test_the_app_is_told_the_method_and_the_orders_it_is_for(): void
    {
        $this->assertSame([[
            'key_name' => 'tabby',
            'additional_datas' => ['gateway_title' => 'Tabby', 'gateway_image' => ''],
            'currency' => 'KWD',
            'minimum' => '10.000',
            'maximum' => '500.000',
        ]], $this->whatTheAppIsTold()[self::WAYS_TO_PAY_LATER]);
    }

    /** What a wallet is topped up with, and what an older app draws, goes on being the shop's own gateways. */
    public function test_neither_list_beside_it_names_the_method(): void
    {
        $told = $this->whatTheAppIsTold();

        foreach (['payment_methods', 'storefront_payment_methods'] as $list) {
            $this->assertSame([self::THE_SHOPS_GATEWAY], array_column($told[$list], 'key_name'), $list);
        }
    }

    /** The smallest and the largest it is told are the smallest and the largest a start takes, to the last thousandth of a dinar. */
    public function test_an_order_of_exactly_what_the_app_is_told_is_started(): void
    {
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '55.000', maximum: '55.000');
        $told = $this->whatTheAppIsTold()[self::WAYS_TO_PAY_LATER][0];
        $customer = $this->aCustomerWithAKuwaitiBasket();

        $payment = $this->thePaymentOf($this->startInTheApp($customer)->assertOk());

        $this->assertSame([$told['key_name'], $told['currency']], [$payment->payment_method, $payment->currency_code]);
        $this->assertSame([$told['minimum'], $told['maximum']], array_fill(0, 2, number_format((float) $payment->payment_amount, 3, '.', '')));
    }

    /** @return array<string, array{string}> */
    public static function whatMayBeMissing(): array
    {
        return array_map(static fn (string $piece): array => [$piece], [
            'the provider confirmed nothing for this market' => 'market',
            'it confirmed the market for another way of paying' => 'method',
            'it confirmed the market in another currency' => 'currency',
            'nobody recorded what it lends' => 'range',
            'the storefront has no account of its own' => 'account',
            'nothing speaks to the provider' => 'adapter',
            'nobody verified what speaks to it for a third decimal' => 'decimals',
            'a routing rule takes it off this market' => 'rule',
        ]);
    }

    #[DataProvider('whatMayBeMissing')]
    public function test_a_market_with_one_piece_missing_is_told_of_no_method(string $piece): void
    {
        $cell = 'gcc.payments.capabilities.gateways.tabby.KW';
        match ($piece) {
            'market' => config([$cell => ['confirmed' => false] + config($cell)]),
            'method' => config([$cell => ['methods' => ['card']] + config($cell)]),
            'currency' => config([$cell => ['currencies' => ['SAR']] + config($cell)]),
            'range' => config(['gcc.payments.bnpl.amount_ranges.tabby.KW.KWD' => null]),
            'account' => $this->dropTheAccountsWithTheProvider(),
            'adapter' => $this->nothingSpeaksToTheProvider(),
            'decimals' => config([ThreeDecimalGateways::SETTING => [self::THE_SHOPS_GATEWAY]]),
            'rule' => PaymentRoutingRule::create([
                'name' => 'not in Kuwait', 'gateway_code' => 'tabby', 'action' => PaymentRoutingRule::ACTION_HIDE, 'country' => 'KW',
                'status' => PaymentRoutingRule::STATUS_ACTIVE, 'priority' => 10,
            ]),
        };

        $this->assertSame([], $this->whatTheAppIsTold()[self::WAYS_TO_PAY_LATER]);
    }

    public function test_the_neighbouring_market_is_not_told_what_this_one_has(): void
    {
        $this->assertSame([], $this->whatTheAppIsTold('SA')[self::WAYS_TO_PAY_LATER]);
    }

    /** Everything an operator supplies is in place, so what keeps the key out of the answer is the switch. */
    public function test_as_it_ships_the_answer_does_not_carry_the_key(): void
    {
        $told = $this->whatTheAppIsTold();
        config(['gcc.payments.bnpl.mode' => (require config_path('gcc.php'))['payments']['bnpl']['mode']]);

        $this->assertSame(array_diff_key($told, [self::WAYS_TO_PAY_LATER => true]), $this->whatTheAppIsTold());
        $this->assertSame([], $this->provider->calls);
    }
}
