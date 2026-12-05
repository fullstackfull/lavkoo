<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * D2-19, the clause the card held back: a payment that starts on a storefront is charged in THAT storefront's currency, DERIVED from the
 * storefront rather than handed in by the test.
 *
 * ## What was still unproven, in the card's own words
 *
 * `GatewayCurrencyPolicyTest` proves the refusal -- in the Emirati storefront a payment in USD or SAR is refused and leaves no
 * `payment_requests` row -- and its cases have long run green on both engines. But it calls `Payment::generate_link()` itself with
 * `currency_code:` as an argument, so *the currency is a fixture the test passes in*, and the code that DERIVES one from the storefront
 * was never exercised: the `getWebConfig()` hook in `app/Utils/settings.php`, `StorefrontCurrency::override()`, and the controller that
 * reads the answer. A fixture cannot be wrong, so a derivation that broke would not have shown here.
 *
 * ## What this drives
 *
 * The checkout payment start of the customer app, `POST /api/v1/digital-payment`, through its own middleware, with the storefront named
 * the way a phone names it -- in the header -- and with NO currency anywhere in the request. `getCustomerPaymentRequest()`'s
 * single-currency branch IS the derivation under test: `getWebConfig('system_default_currency')`, then `Currency::find($default)->code`,
 * and that code is what the gateway is handed. So the Emirati storefront charges AED although the platform's own default is SAR and
 * nothing in the request said AED.
 *
 * The `storefront` middleware is why this is a route and not a hand-bound context: it rebinds the context for every request, so a test
 * that binds one itself and then posts is measuring the default storefront whatever it asked for.
 *
 * The wallet top-up is NOT the start used, although its single-currency branch is the same code. `add_funds_to_wallet` is one of
 * `StorefrontCurrency::CLOSED_SETTINGS`, so a storefront in force answers it closed and the route refuses with 403 before it reaches any
 * currency at all -- which is the platform's own rule and not a defect. The last test here records that refusal, so the reason this suite
 * drives the checkout is written down and cannot be mistaken for an oversight.
 *
 * ## The controls, because each half could pass for the wrong reason
 *
 * The Saudi storefront is shown still charging SAR, which is the behaviour that must not change. The same Emirati request with
 * `gcc.storefronts.currency` switched off is shown charging SAR, which is the dormancy this ships in. And the derivation is shown to be
 * the storefront's and not one shared default: the two settings the controller reads differ per storefront.
 */
class APaymentStartTakesItsCurrencyFromTheStorefrontItStartsOnTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    private const DIGITAL_PAYMENT = '/api/v1/digital-payment';

    private const TOP_UP = '/api/v1/add-to-fund';

    private const PRODUCT_OF = ['SA' => 1, 'AE' => 2];

    /** A gateway that declares every one of the six markets' currencies, so the gateway is constant and only the storefront varies. */
    private const GATEWAY = 'hyper_pay';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();

        // The platform's own money, which is what every control here compares against: one currency, the Riyal.
        $this->setSetting('currency_model', 'single_currency');
        $this->setSetting('system_default_currency', (string) $this->currencyId('SAR'));
        foreach (['company_name' => 'Lavkoo', 'company_web_logo' => '{"image_name":"logo.png","storage":"public"}'] as $type => $value) {
            $this->setSetting($type, $value);
        }
    }

    private function currencyId(string $code): int
    {
        return (int) DB::table('currencies')->where('code', $code)->value('id');
    }

    /** A checkout payment that names a gateway and NO currency, so whatever the written row carries was derived. */
    private function startsACheckoutPaymentIn(string $storefront): TestResponse
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);

        return $this->asCustomer($customer)->withHeaders($this->storefrontHeader($storefront))->postJson(self::DIGITAL_PAYMENT, [
            'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
    }

    /** @return array{currency: string, amount: float} what the gateway was asked to take. */
    private function theCharge(): array
    {
        $rows = DB::table('payment_requests')->get();
        $this->assertCount(1, $rows, 'the charge was read with ' . $rows->count() . ' payment rows in the table');

        return ['currency' => (string) $rows->first()->currency_code, 'amount' => (float) $rows->first()->payment_amount];
    }

    public function test_a_checkout_payment_started_on_the_emirati_storefront_is_charged_in_aed_and_nothing_handed_it_in(): void
    {
        $this->startsACheckoutPaymentIn('AE')->assertOk();

        $this->assertSame('AED', $this->theCharge()['currency'], 'the start was charged in a currency that is not the one of the storefront it started on');
    }

    /** The control that matters most on this platform: the market that already works is unchanged. */
    public function test_a_checkout_payment_started_on_the_saudi_storefront_is_still_charged_in_riyals(): void
    {
        $this->startsACheckoutPaymentIn('SA')->assertOk();

        $this->assertSame('SAR', $this->theCharge()['currency'], 'the Saudi market stopped charging what it charges today');
    }

    /** The dormancy: with storefront currencies switched off, the Emirati storefront is charged exactly as the platform is. */
    public function test_with_storefront_currencies_switched_off_an_emirati_checkout_is_charged_in_riyals(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->startsACheckoutPaymentIn('AE')->assertOk();

        $this->assertSame('SAR', $this->theCharge()['currency'], 'a switch that ships off changed what a market is charged');
    }

    /**
     * The anti-vacuity control: the two settings the controller reads are read here, per storefront, and they differ. So the charge above
     * is the derivation's answer and not a coincidence of one default both storefronts share.
     */
    public function test_the_two_settings_the_controller_reads_are_themselves_per_storefront(): void
    {
        $emirati = $this->inStorefront('AE', fn () => ['model' => getWebConfig(name: 'currency_model'), 'default' => (int) getWebConfig(name: 'system_default_currency')]);
        $platform = ['model' => getWebConfig(name: 'currency_model'), 'default' => (int) getWebConfig(name: 'system_default_currency')];

        $this->assertSame('single_currency', $emirati['model'], 'a storefront with its own money is not on the single-currency path, so the controller takes the other branch entirely');
        $this->assertSame($this->currencyId('AED'), $emirati['default'], 'the Emirati storefront does not answer its own currency, so the charge above proves nothing');
        $this->assertNotSame($emirati['default'], $platform['default'], 'the storefront and the platform answer the same default currency, so no derivation is being exercised');
    }

    /**
     * Why the wallet top-up is not the start driven above, recorded rather than left to be rediscovered: a storefront in force answers
     * `add_funds_to_wallet` closed, so the route refuses before any currency is derived. The Saudi storefront, whose wallet is open, is
     * the control that says the refusal is the storefront's answer and not a missing setting.
     */
    public function test_a_wallet_top_up_is_refused_in_a_storefront_that_answers_its_wallet_closed(): void
    {
        foreach (['add_funds_to_wallet' => '1', 'minimum_add_fund_amount' => '1', 'maximum_add_fund_amount' => '1000'] as $type => $value) {
            $this->setSetting($type, $value);
        }

        $this->topsUpTheWalletIn('AE')->assertStatus(403)->assertJsonPath('message', 'Add funds to wallet is deactivated');
        $this->topsUpTheWalletIn('SA')->assertOk();

        $this->assertSame('SAR', $this->theCharge()['currency'], 'the one top-up that was taken is the Saudi one, in the platform\'s own money');
    }

    private function topsUpTheWalletIn(string $storefront): TestResponse
    {
        return $this->asCustomer($this->makeCustomer())->withHeaders($this->storefrontHeader($storefront))->postJson(self::TOP_UP, [
            'amount' => 100, 'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
        ]);
    }
}
