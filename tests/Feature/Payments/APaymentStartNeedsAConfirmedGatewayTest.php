<?php

namespace Tests\Feature\Payments;

use App\Exceptions\GatewayNotConfirmedForMarketException;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Services\Payments\ConfirmedGatewayPolicy;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A payment is not started for a gateway whose support for the market being served nobody has confirmed (D2-05).
 *
 * **THE DEFECT THIS CLOSES IS THAT A DEFAULT-DENY REGISTER NOTHING CONSULTED DENIED NOTHING.**
 * `GatewayCapabilityRegistry` held the one fact the foundation rule insists on -- that a country named in a
 * provider's documentation counts for nothing until somebody has obtained and written down the confirmation for
 * that merchant account -- and exactly one caller asked it: `StorefrontPaymentReadiness`, which answers about a
 * market an operator is ABOUT to open. So the register could report a market as not ready to sell while that same
 * market's checkout went on handing payments to the very gateway it refuses. The register was a report, not a
 * control.
 *
 * It is now the third guard of `Payment::generate_link`, beside the two already there, and the cases below are
 * about the one thing a guard at that point exists to do: no `payment_requests` row is written. A refusal AFTER the
 * row is written is a customer sent to a provider that will not take their money, and a row somebody has to
 * reconcile.
 *
 * **Nothing here calls the policy to prove the guard.** Every case either posts to the route a phone and a browser
 * really post to, or starts the payment through `Payment::generate_link` itself -- which is the single door every
 * payment of this platform goes through. The lesson this repository has already paid for twice is that a test of a
 * helper is not a test of the caller: the sibling currency guard on this same path was shipped broken for exactly
 * that reason. The two cases that DO ask the policy directly are the two that are about the policy's own answer
 * rather than about the start -- its `confirms()` reader, and the shape of the refusal an app and a browser are
 * handed.
 *
 * **THE DORMANCY IS THE FIRST THREE CASES AND IT IS DOUBLE.** The register's mode ships `off`, and no market is
 * being served while storefronts are off, so today's Saudi platform satisfies both and this changes no answer it
 * gives. Each half is driven on its own, because a dormancy claim that rests on two switches and tests one of them
 * has proved nothing about the other.
 */
class APaymentStartNeedsAConfirmedGatewayTest extends PaymentCurrencyTestCase
{
    /** The payment start, as the phone posts it. */
    private const APP_PAYMENT = '/api/v1/digital-payment';

    /** The payment start, as the website posts it. */
    private const WEB_PAYMENT = '/customer/web-payment-request';

    /** In the default gateway list, switched on below, and carrying no readiness check of its own. */
    private const GATEWAY = 'paytabs';

    /** The other switched-on gateway, so a cell confirming one is seen to leave the other refused. */
    private const OTHER_GATEWAY = 'stripe';

    /** The one gateway with two spellings: an alias is not a second gateway and must not need a second cell. */
    private const ALIASED_GATEWAY = 'my_fatoorah';

    private const CANONICAL_OF_THE_ALIAS = 'fatoorah';

    protected function setUp(): void
    {
        parent::setUp();

        $this->theGatewaysThePlatformOffers();
        // Single currency, so no conversion stands between the stored total and the figure a gateway is asked for,
        // and so the SIBLING currency guard is inert: a refusal measured below is this guard's and not its.
        $this->aSingleCurrencyStore();

        config([
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::OFF,
            'gcc.payments.capabilities.gateways' => [],
            'gcc.storefronts.enabled' => false,
            'gcc.storefronts.currency.enabled' => false,
        ]);
    }

    /**
     * `addon_settings` is in the installed SQL dump rather than in a migration, so every suite that needs it builds
     * it -- the same shape the two sibling payment-start suites build.
     */
    private function theGatewaysThePlatformOffers(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function ($table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        foreach ([self::GATEWAY, self::OTHER_GATEWAY, self::CANONICAL_OF_THE_ALIAS] as $key) {
            DB::table('addon_settings')->insert([
                'id' => (string) Str::uuid(),
                'key_name' => $key,
                'settings_type' => 'payment_config',
                'mode' => 'test',
                'is_active' => 1,
                'live_values' => json_encode(['status' => 1, 'gateway' => $key, 'mode' => 'live']),
                'test_values' => json_encode(['status' => 1, 'gateway' => $key, 'mode' => 'test']),
                'additional_data' => json_encode(['gateway_title' => $key]),
            ]);
        }
    }

    /** Six markets served, with the default one answering a request that names none. */
    private function storefrontsAreOn(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries.SA.active' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);
    }

    private function theRegisterIsEnforced(): void
    {
        config(['gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE]);
    }

    /**
     * A cell as an operator who has actually asked the provider would write it: confirmed strictly true, who
     * confirmed it, when, and in which currencies.
     *
     * @param list<string> $currencies
     */
    private function aConfirmedCell(string $gateway, string $country, array $currencies = ['SAR']): void
    {
        config(['gcc.payments.capabilities.gateways.' . $gateway . '.' . $country => [
            'confirmed' => true,
            'provider' => 'PayTabs',
            'confirmed_on' => '2026-01-15',
            'currencies' => $currencies,
        ]]);
    }

    /** @return \Illuminate\Testing\TestResponse */
    private function startsAppPayment(string $gateway = self::GATEWAY)
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'payment_method' => $gateway, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id,
        ]);
    }

    /** @return \Illuminate\Testing\TestResponse */
    private function startsWebPayment(string $gateway = self::GATEWAY)
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->actingAs($customer, 'customer')->from('/')->post(self::WEB_PAYMENT, [
            'payment_method' => $gateway, 'payment_platform' => 'web', 'address_id' => $address->id,
        ]);
    }

    private function assertNoPaymentWasStarted(): void
    {
        $this->assertSame(0, $this->paymentRequests(), 'a payment row was written for a gateway nobody confirmed for this market');
    }

    /** Starts a payment the way every payment of this platform is started, inside one market. */
    private function startAPaymentIn(string $country, string $gateway, string $currency = 'SAR'): mixed
    {
        $paymentInfo = new PaymentInfo(
            success_hook: 'digital_payment_success',
            failure_hook: 'digital_payment_fail',
            currency_code: $currency,
            payment_method: $gateway,
            payment_platform: 'web',
            payer_id: '1',
            receiver_id: '100',
            additional_data: [],
            payment_amount: 125.5,
            attribute: 'order',
            attribute_id: '1',
        );

        return StorefrontResolver::fromConfig()->context(explicitChoice: $country)->serve(
            fn (): mixed => Payment::generate_link(
                new Payer('A Customer', 'customer@example.invalid', '', ''),
                $paymentInfo,
                new Receiver('receiver_name', 'example.png'),
            ),
        );
    }

    /** @return GatewayNotConfirmedForMarketException|null the refusal, or null when the payment started */
    private function refusalOfAPaymentIn(string $country, string $gateway, string $currency = 'SAR'): ?GatewayNotConfirmedForMarketException
    {
        try {
            $this->startAPaymentIn(country: $country, gateway: $gateway, currency: $currency);

            return null;
        } catch (GatewayNotConfirmedForMarketException $refusal) {
            return $refusal;
        }
    }

    // ---------------------------------------------------------------- the dormancy, both halves of it

    public function test_with_the_register_off_the_phone_starts_the_payment_exactly_as_before(): void
    {
        $this->storefrontsAreOn();

        $this->startsAppPayment()->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(['currency' => 'SAR', 'amount' => 100.0], $this->theCharge());
    }

    /**
     * The Saudi baseline, and it is the case that matters most here: today's platform serves no storefront at all,
     * so even a register switched on and holding not one confirmed cell refuses nothing. A market has to be being
     * served before there is a market to have a confirmation about.
     */
    public function test_with_storefronts_off_an_enforced_register_refuses_nothing(): void
    {
        $this->theRegisterIsEnforced();

        $this->startsAppPayment()->assertOk();

        $this->assertSame(1, $this->paymentRequests(), 'an enforced register refused a payment on a platform serving no market');
    }

    /** The same, at the single door rather than at one route: a panel, a seller route, a queue and a console serve no market. */
    public function test_a_payment_started_outside_any_market_is_never_refused(): void
    {
        $this->theRegisterIsEnforced();

        $this->assertNull(app(ConfirmedGatewayPolicy::class)->refusalFor(gateway: self::GATEWAY, currencyCode: 'SAR'));
        $this->assertTrue(app(ConfirmedGatewayPolicy::class)->confirms(gateway: self::GATEWAY, currencyCode: 'SAR'));
    }

    // ---------------------------------------------------------------- the refusal, through the real routes

    /**
     * Driven on the DEFAULT market, so what is measured is the Saudi storefront itself: with the register enforced
     * and no cell written for it, the gateway is refused there too. The default market is not exempt -- a
     * confirmation is a fact about a merchant account, and the Saudi account needs one written down like any other.
     */
    public function test_an_enforced_register_with_no_cell_refuses_the_phone_and_writes_no_payment_row(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();

        $this->startsAppPayment()
            ->assertStatus(422)
            ->assertJsonPath('code', 'gateway_not_confirmed_for_this_market')
            ->assertJsonPath('message', translate('payment_method_not_confirmed_for_this_market'));

        $this->assertNoPaymentWasStarted();
    }

    public function test_an_enforced_register_with_no_cell_sends_the_browser_back_with_a_message_and_no_payment_row(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();

        $response = $this->startsWebPayment();

        $response->assertRedirect('/');
        $this->assertSame(translate('payment_method_not_confirmed_for_this_market'), session('error'));
        $this->assertNoPaymentWasStarted();
    }

    public function test_a_confirmed_cell_for_the_market_being_served_starts_the_payment(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();
        $this->aConfirmedCell(gateway: self::GATEWAY, country: 'SA');

        $this->startsAppPayment()->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(1, $this->paymentRequests(), 'a confirmed gateway was refused');
    }

    public function test_a_cell_confirming_one_gateway_leaves_the_other_one_refused(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();
        $this->aConfirmedCell(gateway: self::GATEWAY, country: 'SA');

        $this->startsAppPayment(self::OTHER_GATEWAY)->assertStatus(422);

        $this->assertNoPaymentWasStarted();
    }

    // ---------------------------------------------------------------- which market's cell is read

    /**
     * The market being SERVED, not the one a parcel is delivered to. A gateway confirmation is a fact about the
     * merchant account the money lands in -- whose it is, in which country, under whose licence -- and that is the
     * shop's. The destination is judged by the routing rules, which is a different question and already asked.
     */
    public function test_each_market_is_judged_against_its_own_cell(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();
        $this->aConfirmedCell(gateway: self::GATEWAY, country: 'KW', currencies: ['SAR']);

        $this->assertIsString($this->startAPaymentIn(country: 'KW', gateway: self::GATEWAY));
        $this->assertSame(1, $this->paymentRequests());

        $refusal = $this->refusalOfAPaymentIn(country: 'AE', gateway: self::GATEWAY);

        $this->assertInstanceOf(GatewayNotConfirmedForMarketException::class, $refusal);
        $this->assertSame('AE', $refusal->country);
        $this->assertSame(GatewayCapabilityRegistry::NOT_LISTED, $refusal->refusal);
        $this->assertSame(1, $this->paymentRequests(), 'the refused payment left a row behind');
    }

    /**
     * A currency the cell does not name is not confirmed, even in a market that is. "Confirmed in general" is
     * exactly what the register exists to refuse: a merchant account live in Kuwait for dinars says nothing about
     * dollars.
     */
    public function test_a_currency_the_cell_does_not_name_is_refused_in_a_confirmed_market(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();
        $this->aConfirmedCell(gateway: self::GATEWAY, country: 'KW', currencies: ['KWD']);

        $refusal = $this->refusalOfAPaymentIn(country: 'KW', gateway: self::GATEWAY, currency: 'USD');

        $this->assertInstanceOf(GatewayNotConfirmedForMarketException::class, $refusal);
        $this->assertSame(GatewayCapabilityRegistry::CURRENCY_NOT_CONFIRMED, $refusal->refusal);
        $this->assertNoPaymentWasStarted();
    }

    /**
     * An alias is an older spelling of one gateway, not a second gateway, so a cell written for the canonical key
     * governs a payment that arrives under either name -- a payment link already issued carries one of them.
     */
    public function test_the_older_spelling_of_a_gateway_is_judged_against_the_same_cell(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();

        $this->assertNotNull($this->refusalOfAPaymentIn(country: 'KW', gateway: self::ALIASED_GATEWAY));
        $this->assertNotNull($this->refusalOfAPaymentIn(country: 'KW', gateway: self::CANONICAL_OF_THE_ALIAS));

        $this->aConfirmedCell(gateway: self::CANONICAL_OF_THE_ALIAS, country: 'KW');

        $this->assertIsString($this->startAPaymentIn(country: 'KW', gateway: self::ALIASED_GATEWAY));
        $this->assertIsString($this->startAPaymentIn(country: 'KW', gateway: self::CANONICAL_OF_THE_ALIAS));
        $this->assertSame(2, $this->paymentRequests());
    }

    /** The refusal names the cell's own reason, so a log says which record somebody has to go and obtain. */
    public function test_the_refusal_carries_the_registers_own_words(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();
        config(['gcc.payments.capabilities.gateways.' . self::GATEWAY . '.KW' => [
            'confirmed' => true, 'provider' => '', 'confirmed_on' => '2026-01-15', 'currencies' => ['SAR'],
        ]]);

        $refusal = $this->refusalOfAPaymentIn(country: 'KW', gateway: self::GATEWAY);

        $this->assertInstanceOf(GatewayNotConfirmedForMarketException::class, $refusal);
        $this->assertSame(GatewayCapabilityRegistry::NO_PROVIDER, $refusal->refusal);
        $this->assertSame(self::GATEWAY, $refusal->gateway);
        $this->assertSame('KW', $refusal->country);
        $this->assertSame('SAR', $refusal->currencyCode);
    }

    // ---------------------------------------------------------------- what each surface is handed

    public function test_the_refusal_answers_422_with_its_own_code_to_an_app_and_goes_back_with_a_message_to_a_browser(): void
    {
        $exception = new GatewayNotConfirmedForMarketException(
            gateway: self::GATEWAY,
            country: 'KW',
            currencyCode: 'KWD',
            refusal: GatewayCapabilityRegistry::NOT_LISTED,
        );

        $json = $exception->render(request()->duplicate(server: ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(422, $json->getStatusCode());
        $this->assertSame('gateway_not_confirmed_for_this_market', $json->getData(true)['code']);
        $this->assertSame(translate('payment_method_not_confirmed_for_this_market'), $json->getData(true)['message']);

        $web = $exception->render(request());

        $this->assertInstanceOf(RedirectResponse::class, $web);
        $this->assertSame(translate('payment_method_not_confirmed_for_this_market'), $web->getSession()->get('error'));
    }

    /**
     * The two refusals on this path are told apart, and that is why this one has a code of its own. An operator
     * reading a log has to know which record to go and fix: a gateway's declared currency list, or a provider
     * confirmation that was never obtained.
     */
    public function test_this_refusal_is_not_the_currency_refusal(): void
    {
        $this->storefrontsAreOn();
        $this->theRegisterIsEnforced();

        $refusal = $this->refusalOfAPaymentIn(country: 'KW', gateway: self::GATEWAY);

        $this->assertInstanceOf(GatewayNotConfirmedForMarketException::class, $refusal);
        $this->assertStringContainsString('not confirmed for market [KW]', $refusal->getMessage());
    }
}
