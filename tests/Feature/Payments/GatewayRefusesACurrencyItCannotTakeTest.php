<?php

namespace Tests\Feature\Payments;

use App\Enums\GlobalConstant;
use App\Models\User;
use App\Services\Payments\GatewayCurrencyDecision;
use App\Services\Payments\GatewayCurrencySupport;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\WhatAPaymentIsWorth;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A payment is charged in the customer's own currency, or in the market's, or not at all (D2-V1, axis-d:811: "No payment path falls back to USD or to
 * the first active currency").
 *
 * Three places start a payment through a gateway, and all three used to resolve a currency the gateway would accept and to CONVERT the amount into
 * it: a customer who owed 375 riyals and chose SSLCommerz, which takes Bangladeshi taka and nothing else, was handed over for 11,000 taka, for 100
 * dollars where the taka was switched off, and for 100 dollars again with Paystack, which takes six currencies and no riyal. The owner decided on
 * 2026-12-24 that the market's currency and the currencies the gateway's account takes are what a payment may be charged in.
 *
 * Every case is driven through the route the website or the phone really posts to, with the request the middleware leaves: the routing guard on this
 * same controller was shipped broken precisely because its tests called the service instead of the route.
 */
class GatewayRefusesACurrencyItCannotTakeTest extends PaymentCurrencyTestCase
{
    /** The payment start, as the phone posts it. */
    private const APP_PAYMENT = '/api/v1/digital-payment';

    /** The payment start, as the website posts it. */
    private const WEB_PAYMENT = '/customer/web-payment-request';

    private const ADD_FUND = '/customer/customer-add-fund-request';

    private const EDIT_DUE_APP = '/api/v1/edit-order/due-payment-by-digital-payment';

    private const EDIT_DUE_WEB = '/customer/customer-order-edit-pay-amount';

    /** Takes Bangladeshi Taka and nothing else: cannot take a Riyal, and has exactly one declared currency. */
    private const ONE_CURRENCY_GATEWAY = 'ssl_commerz';

    /** Takes six currencies, and neither a Riyal nor a dollar. */
    private const MANY_CURRENCY_GATEWAY = 'paystack';

    /** Takes the Kuwaiti Dinar and the Saudi Riyal, which this store prices in, and not the dollar. */
    private const GATEWAY_THAT_TAKES_RIYAL = 'fatoorah';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderEditTables();
    }

    // ---------------------------------------------------------------- the payment start

    /** @return \Illuminate\Testing\TestResponse */
    private function startsAppPayment(string $gateway, string $browsing, array $headers = [])
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->withHeaders($headers)->postJson(self::APP_PAYMENT, [
            'payment_method' => $gateway, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id,
            'current_currency_code' => $browsing,
        ]);
    }

    public function test_the_payment_start_refuses_the_phone_and_names_the_currency_it_cannot_take(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $response = $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR');

        $response->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'payment-currency')
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');

        $this->assertNothingWasWritten();
        $this->assertSame(
            GatewayCurrencyDecision::NOT_DECLARED,
            app(GatewayCurrencySupport::class)->decide(gateway: self::ONE_CURRENCY_GATEWAY, currencyCode: 'SAR')->reason,
            'the refusal is recorded under the wrong reason'
        );
    }

    public function test_the_payment_start_refuses_the_website_with_a_message_and_the_payment_page(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        $response = $this->actingAs($customer, 'customer')->post(self::WEB_PAYMENT, [
            'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'web',
            'address_id' => $address->id, 'current_currency_code' => 'SAR',
        ]);

        $response->assertRedirect(route('checkout-payment'));
        $this->assertTheCustomerWasTold();
        $this->assertNothingWasWritten();
    }

    /**
     * The `lang` header is what decides, and that is what is measured.
     *
     * The first round set the store's default language to Arabic AND sent `lang: sa`, so the Arabic answer
     * it asserted was produced by the default alone and the test would have passed with the header
     * ignored entirely (found by Reviewer B, who measured exactly that). Here the store's default is
     * ENGLISH and Arabic is merely an enabled language, so only the header can produce Arabic -- and the
     * same request without the header must come back in English, or nothing has been shown.
     */
    public function test_the_refusal_reaches_the_phone_in_the_language_it_asked_for(): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('language', [
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'default' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'default' => 0, 'status' => 1],
        ]);
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR', headers: ['lang' => 'sa'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'وسيلة الدفع هذه لا تقبل الدفع بعملتك (SAR)');
    }

    /**
     * The control for the test above, in a method of its own because the application's locale is set for
     * the process once a request has asked for one -- two requests in one test method cannot show this.
     * The same store, the same gateway, no `lang` header: English, so the header above is what did it.
     */
    public function test_the_same_refusal_without_the_header_comes_back_in_the_stores_own_language(): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('language', [
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'default' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'default' => 0, 'status' => 1],
        ]);
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR')
            ->assertStatus(403)
            ->assertJsonPath('message', 'This payment method cannot take payments in your currency (SAR)');
    }

    /**
     * Every locale directory the repository tracks has the refusal's text, so no installation shows a
     * customer a humanised key -- and, just as important, no installation's first refusal makes
     * translate() REWRITE a tracked language file on the server to put the placeholder in (found by
     * Reviewer B, who measured 530 rewritten lines in resources/lang/bd/new-messages.php).
     */
    public function test_the_refusal_has_a_text_in_every_locale_the_repository_ships(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $sentences = [
            'this_payment_method_cannot_take_payments_in_your_currency',
            'this_store_cannot_tell_which_currency_to_charge_this_payment_in',
        ];

        foreach (['ae', 'bd', 'en', 'es', 'in', 'ks', 'sa'] as $locale) {
            $messages = require base_path("resources/lang/{$locale}/new-messages.php");

            foreach ($sentences as $sentence) {
                $this->assertArrayHasKey(
                    $sentence,
                    $messages,
                    "{$locale} has no text for the refusal, so translate() will write one into the tracked file"
                );
            }
        }

        $before = file_get_contents(base_path('resources/lang/bd/new-messages.php'));
        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR', headers: ['lang' => 'bd'])->assertStatus(403);
        $this->assertSame($before, file_get_contents(base_path('resources/lang/bd/new-messages.php')), 'a refusal rewrote a tracked language file');
    }

    public function test_a_gateway_that_can_take_the_customers_currency_goes_through_and_the_amount_is_the_amount(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, 'SAR')->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge());
    }

    public function test_a_gateway_with_several_declared_currencies_and_none_of_them_the_customers_is_refused_too(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::MANY_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);

        $this->assertNothingWasWritten();
    }

    // ---------------------------------------------------------------- the wallet top-up

    /** @return \Illuminate\Testing\TestResponse */
    private function topsUpTheWallet(string $gateway, string $browsing, ?User $customer = null)
    {
        $this->walletTopUpIsOpen();
        $customer ??= $this->makeCustomer();

        return $this->asCustomer($customer)->postJson(self::ADD_FUND, [
            'amount' => 100, 'payment_method' => $gateway, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => $browsing,
        ]);
    }

    public function test_the_wallet_top_up_refuses_a_gateway_that_cannot_take_the_customers_currency(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();

        $this->topsUpTheWallet(self::ONE_CURRENCY_GATEWAY, 'SAR', customer: $customer)
            ->assertStatus(403)
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');

        $this->assertNothingWasWritten();
        $this->assertSame(0.0, (float) $customer->fresh()->wallet_balance, 'the refused top-up moved the wallet');
    }

    public function test_the_websites_wallet_top_up_is_refused_with_a_message_and_the_page_it_came_from(): void
    {
        $this->aMultiCurrencyStore();
        $this->walletTopUpIsOpen();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();

        $response = $this->actingAs($customer, 'customer')->from('/')->post(self::ADD_FUND, [
            'amount' => 100, 'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'web',
            'current_currency_code' => 'SAR',
        ]);

        $response->assertRedirect('/');
        $this->assertTheCustomerWasTold();
        $this->assertNothingWasWritten();
        $this->assertSame(0.0, (float) $customer->fresh()->wallet_balance);
    }

    /**
     * The gateway that CAN take riyals, with the stored unit of a payment settled. This case is about the currency
     * guard letting a usable gateway through, and under `multi_currency` a top-up cannot start at all while that unit
     * is undecided (E-V2): the figure the start would hand the gateway is one of the two readings of
     * `WhatAPaymentIsWorth` and they disagree by the rate of the default currency.
     *
     * The figure below moved with that setting, and the move is the defect rather than this test. Today's reading
     * charges the card **375 SAR for a 100 SAR top-up**, which is what
     * {@see test_a_wallet_top_up_is_refused_rather_than_charging_the_card_the_rate_of_the_default_currency} now pins as
     * refused. With the unit settled the card is charged the 100 the customer asked for.
     */
    public function test_the_wallet_top_up_still_goes_through_for_a_gateway_that_can(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $this->theStoredUnitOfAPaymentIsSettled();

        $this->topsUpTheWallet(self::GATEWAY_THAT_TAKES_RIYAL, 'SAR')->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(['currency' => 'SAR', 'amount' => 100.0], $this->theCharge());
    }

    /**
     * E-V2, and the worse half of the defect E-V1 recorded: on the START of a top-up the undecided conversion does not
     * misread an account, it **overcharges the card**. A customer who asks to add 100 riyals is charged
     * `default_rate` times that -- 375 riyals on a Saudi store -- because the amount is converted into the default
     * currency and then handed to `usdToAnotherCurrencyConverter`, which converts it again.
     *
     * So the start refuses while the reading is undecided, and the 375 stays on the record here as the figure that is
     * refused rather than as a figure that is charged.
     */
    public function test_a_wallet_top_up_is_refused_rather_than_charging_the_card_the_rate_of_the_default_currency(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $this->theOldReadingOfAPaymentIsPutBack();
        $customer = $this->makeCustomer();

        $this->topsUpTheWallet(self::GATEWAY_THAT_TAKES_RIYAL, 'SAR', customer: $customer)
            ->assertStatus(422)
            ->assertJsonPath('code', 'payment_conversion_not_settled');

        $this->assertNothingWasWritten();
        $this->assertSame(0.0, (float) $customer->fresh()->wallet_balance);
    }

    // ---------------------------------------------------------------- an order edit's due amount

    /** @return \Illuminate\Testing\TestResponse */
    private function paysTheDueAmount(string $gateway, string $browsing)
    {
        $customer = $this->makeCustomer();
        $order = $this->anOrderWithADueAmount($customer->id);

        return $this->asCustomer($customer)->postJson(self::EDIT_DUE_APP, [
            'order_id' => $order->id, 'payment_method' => $gateway, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => $browsing,
        ]);
    }

    public function test_an_order_edits_due_payment_refuses_a_gateway_that_cannot_take_the_customers_currency(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        // 403, NOT the 401 this route gives a dead session: the customer app clears the login token on any
        // 401, so the first round's refusal signed the customer out mid-payment (found by both reviewers).
        $this->paysTheDueAmount(self::ONE_CURRENCY_GATEWAY, 'SAR')
            ->assertStatus(403)
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');

        $this->assertNothingWasWritten(ordersTheTestMade: 1);
        $this->assertNull(
            DB::table('order_edit_histories')->value('order_due_payment_method'),
            'the refused due payment was written onto the edit history anyway'
        );
    }

    public function test_an_order_edits_due_payment_still_goes_through_for_a_gateway_that_can(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $this->paysTheDueAmount(self::GATEWAY_THAT_TAKES_RIYAL, 'SAR')->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(['currency' => 'SAR', 'amount' => 150.0], $this->theCharge());
    }

    /**
     * The website's own due-payment form. Its answer is a message and the page the customer came from --
     * no exception, no error page -- and that is what is checked: the controller reads `redirect_link`
     * off the answer without guarding it, so a refusal that left the key out would end in a 500.
     */
    public function test_the_websites_due_payment_form_is_refused_without_an_error_page(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();
        $order = $this->anOrderWithADueAmount($customer->id);

        $response = $this->actingAs($customer, 'customer')->from('/')->post(self::EDIT_DUE_WEB, [
            'order_id' => $order->id, 'payment_method' => self::ONE_CURRENCY_GATEWAY,
            'payment_platform' => 'web', 'current_currency_code' => 'SAR',
        ]);

        $response->assertRedirect('/');
        $this->assertTheCustomerWasTold();
        $this->assertNothingWasWritten(ordersTheTestMade: 1);
    }

    // ---------------------------------------------------------------- as it ships: the market's own currency, or a refusal

    /**
     * A customer who shops in dollars, and a gateway that takes riyals and no dollars. Each figure can be worked out by hand: the cart holds 100 of the
     * stored unit, the edited order still owes 40 of it, and the 100 dollars typed for the wallet are 375 riyals.
     */
    public function test_as_shipped_the_markets_own_currency_is_charged_where_the_customers_is_not_taken(): void
    {
        $this->aMultiCurrencyStore();
        $this->assertFalse(app(GatewayCurrencySupport::class)->enabled(), 'the stricter switch is not off in the shipped state');

        $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, 'USD')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), 'the payment start');

        DB::table('payment_requests')->delete();
        $this->topsUpTheWallet(self::GATEWAY_THAT_TAKES_RIYAL, 'USD')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), 'the wallet top-up');

        DB::table('payment_requests')->delete();
        $this->paysTheDueAmount(self::GATEWAY_THAT_TAKES_RIYAL, 'USD')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 150.0], $this->theCharge(), "an order edit's due payment");
    }

    /**
     * The three figures this class was written about, none of which is charged any more: 11,000 taka from the gateway that takes only those, and 100
     * dollars from the one that takes six currencies and from the first one with the taka switched off.
     */
    public function test_as_shipped_no_other_currency_stands_in_where_the_gateway_takes_neither(): void
    {
        $this->aMultiCurrencyStore();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR')
            ->assertStatus(403)
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');
        $this->topsUpTheWallet(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);
        $this->paysTheDueAmount(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);
        $this->assertSame(0, $this->paymentRequests(), 'a payment was charged in the only currency the gateway takes');

        $this->startsAppPayment(self::MANY_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);
        $this->startsAppPayment(self::MANY_CURRENCY_GATEWAY, 'USD')->assertStatus(403);

        $this->aMultiCurrencyStore(activeCodes: ['SAR', 'USD']);
        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);

        $this->assertSame(0, $this->paymentRequests(), 'a payment nobody can take was charged in dollars');
    }

    public function test_the_switch_is_off_until_an_operator_sets_it_and_the_migration_leaves_it_off(): void
    {
        $this->aMultiCurrencyStore();
        $support = app(GatewayCurrencySupport::class);

        DB::table('business_settings')->where('type', GatewayCurrencySupport::SETTING)->delete();
        $this->setSetting('unrelated_setting', 1);
        $this->assertFalse($support->enabled(), 'with no row at all the refusal is on');

        (require database_path('migrations/2026_12_02_110000_register_gateway_currency_refusal_setting.php'))->up();
        $this->setSetting('unrelated_setting', 2);
        $this->assertSame('0', (string) DB::table('business_settings')->where('type', GatewayCurrencySupport::SETTING)->value('value'));
        $this->assertFalse($support->enabled(), 'the migration switched the refusal on');

        $this->switchTheRefusalOn();
        $this->assertTrue($support->enabled());
    }

    /**
     * A settings row holding something that is not a flag at all. Every other setting on this table is
     * read as a string or an array depending on what somebody saved, so a switch that cast whatever it
     * found would take the payment start down with a type error on every request rather than stay off.
     */
    public function test_a_switch_whose_value_is_not_a_flag_leaves_the_refusal_off(): void
    {
        $this->aMultiCurrencyStore();

        foreach ([['on' => true], '', 'yes', 0, null, [1]] as $nonsense) {
            $this->setSetting(GatewayCurrencySupport::SETTING, $nonsense);
            $this->assertFalse(app(GatewayCurrencySupport::class)->enabled(), 'a value that is not the flag switched the refusal on');
        }

        $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, 'USD')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge());
    }

    public function test_the_migration_never_overwrites_a_switch_an_operator_has_already_set(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        (require database_path('migrations/2026_12_02_110000_register_gateway_currency_refusal_setting.php'))->up();
        $this->setSetting('unrelated_setting', 3);

        $this->assertTrue(app(GatewayCurrencySupport::class)->enabled(), 'the migration turned an operator\'s switch back off');
        $this->assertSame(1, DB::table('business_settings')->where('type', GatewayCurrencySupport::SETTING)->count());
    }

    // ---------------------------------------------------------------- a single-currency installation

    /**
     * A store that prices in one currency converts nothing, so there is no substitution to refuse. With
     * the switch ON it must still charge the system default currency, at the amount it charges today.
     */
    public function test_a_single_currency_installation_is_untouched_even_with_the_switch_on(): void
    {
        $this->aSingleCurrencyStore();
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 100.0], $this->theCharge());

        DB::table('payment_requests')->delete();
        $this->topsUpTheWallet(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 100.0], $this->theCharge());

        DB::table('payment_requests')->delete();
        $this->paysTheDueAmount(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 40.0], $this->theCharge());
    }

    // ---------------------------------------------------------------- a currency the store has switched off

    /**
     * A currency the gateway takes and the store has switched off has no rate anybody may charge at, so it is not charged, whoever named it. Here the
     * one switched off is the customer's and the market's at once, and the dollar, which the store does price in, does not take its place.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_currency_the_gateway_takes_but_the_store_has_retired_is_refused(bool $isOn): void
    {
        $this->aMultiCurrencyStore(activeCodes: ['USD']);
        $this->theSwitchIs($isOn);

        $decision = app(GatewayCurrencySupport::class)->decide(gateway: self::GATEWAY_THAT_TAKES_RIYAL, currencyCode: 'SAR');

        $this->assertTrue($decision->refused());
        $this->assertSame(GatewayCurrencyDecision::CURRENCY_INACTIVE, $decision->reason);

        $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, 'SAR')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    /** @return array<string, array{bool}> */
    public static function bothStatesOfTheSwitch(): array
    {
        return ['as it ships' => [false], 'with the refusal on' => [true]];
    }

    private function theSwitchIs(bool $isOn): void
    {
        $isOn ? $this->switchTheRefusalOn() : $this->assertFalse(app(GatewayCurrencySupport::class)->enabled());
    }

    // ---------------------------------------------------------------- one question, one answer

    /**
     * The whole rule over every gateway of the default list, every currency of the store and a customer who names none, in a store that prices in riyals
     * and in one that prices in taka: the customer's own currency where it is taken, the market's own where it is not and the switch is off, and a
     * refusal otherwise. A third currency is never an answer, which is the criterion's sentence; taken means that the gateway names the currency and
     * the store has it switched on.
     */
    public function test_no_gateway_is_ever_charged_in_a_currency_that_is_neither_the_customers_nor_the_markets(): void
    {
        $active = ['SAR', 'USD', 'BDT'];
        $catalog = app(PaymentGatewayCatalog::class);
        $answers = ['the customer\'s' => 0, 'the market\'s' => 0, 'refused' => 0];

        foreach (['SAR' => 2, 'BDT' => 3] as $market => $currencyId) {
            foreach ([false, true] as $isOn) {
                $this->aMultiCurrencyStore(activeCodes: $active);
                $this->setSetting('system_default_currency', $currencyId);
                $this->setSetting(GatewayCurrencySupport::SETTING, $isOn ? '1' : '0');

                foreach (GlobalConstant::DEFAULT_PAYMENT_GATEWAYS as $gateway) {
                    $isTaken = static fn (string $code): bool => in_array($code, $active, true) && $catalog->declaresCurrency(gateway: $gateway, currencyCode: $code);

                    foreach (['SAR', 'USD', 'BDT', 'KWD', ''] as $named) {
                        $customers = $named === '' ? $market : $named;
                        $expected = match (true) {
                            $isTaken($customers) => $customers,
                            !$isOn && $isTaken($market) => $market,
                            default => null,
                        };

                        $decision = app(GatewayCurrencySupport::class)->decide(gateway: $gateway, currencyCode: $named);

                        $case = "{$gateway}, a customer in '{$named}', a store in {$market}, the switch " . ($isOn ? 'on' : 'off');
                        $this->assertSame($expected, $decision->refused() ? null : $decision->chargedIn(), $case);
                        $answers[$expected === null ? 'refused' : ($expected === $customers ? 'the customer\'s' : 'the market\'s')]++;
                    }
                }
            }
        }

        $this->assertSame(count(GlobalConstant::DEFAULT_PAYMENT_GATEWAYS) * 5 * 4, array_sum($answers), 'the sweep stopped covering the offered gateways');
        $this->assertNotContains(0, $answers, 'one of the three answers was never given, so this proves less than it says');
    }

    /** Naming no currency is shopping in the market's own: the shipped customer app names none at its checkout, and neither does a first visit. */
    public function test_a_customer_who_names_no_currency_shops_in_the_markets_own(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $support = app(GatewayCurrencySupport::class);

        foreach ([null, '', '  '] as $nothing) {
            $this->assertSame('SAR', $support->decide(gateway: self::GATEWAY_THAT_TAKES_RIYAL, currencyCode: $nothing)->chargedIn());
            $this->assertTrue($support->decide(gateway: self::ONE_CURRENCY_GATEWAY, currencyCode: $nothing)->refused());
        }
        $this->assertFalse($support->decide(gateway: '', currencyCode: 'SAR')->refused(), 'a request naming no gateway was judged');

        // A posted field can be an array, and that must never be what turns a payment start into an error page.
        $this->assertFalse($support->decideForRequest(['payment_method' => ['x'], 'current_currency_code' => 'SAR'])->refused());

        // The store prices in TAKA here, and the unusable field holds 'SAR', so only the store's own currency can produce the answer.
        $this->setSetting('system_default_currency', 3);
        $this->assertSame('BDT', $support->customersCurrencyCode(['payment_method' => self::ONE_CURRENCY_GATEWAY, 'current_currency_code' => ['SAR']]));
        $this->assertSame('BDT', $support->customersCurrencyCode(['payment_method' => self::ONE_CURRENCY_GATEWAY]));
    }

    /** What is charged can only be read off a payment that was not refused, so a caller that forgets to ask charges nothing. */
    public function test_a_refused_payment_has_no_currency_to_be_charged_in(): void
    {
        $this->aMultiCurrencyStore();
        $decision = app(GatewayCurrencySupport::class)->decide(gateway: self::ONE_CURRENCY_GATEWAY, currencyCode: 'SAR');

        $this->assertSame([true, 'SAR'], [$decision->refused(), $decision->currencyCode]);
        $this->expectException(LogicException::class);

        $decision->chargedIn();
    }

    public function test_the_currency_is_read_off_the_request_in_one_place_and_a_lower_case_code_is_the_same_code(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $support = app(GatewayCurrencySupport::class);

        $this->assertTrue($support->decideForRequest(['payment_method' => self::ONE_CURRENCY_GATEWAY, 'current_currency_code' => 'sar'])->refused());
        $this->assertFalse($support->decideForRequest(['payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'current_currency_code' => ' sar '])->refused());
    }

    // ------------------------------------------- the currency the request does not name (Reviewer A, F1)

    /**
     * THE SHIPPED APP'S OWN CHECKOUT, with the payload the Flutter repository really sends.
     *
     * lavkooapp's digitalPaymentPlaceOrder (lib/features/checkout/domain/repositories/checkout_repository.dart)
     * posts order_note, customer_id, address_id, billing_address_id, coupon_code, coupon_discount,
     * payment_platform, payment_method, callback, payment_request_from, guest_id, is_guest,
     * is_check_create_account and password -- and NO current_currency_code. There is no interceptor that
     * adds one, and an API request has no session either. Such a cart, worth SAR 375, once went out as
     * BDT 11,000. The customer who names no currency shops in the market's own, so this one is refused.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_the_apps_own_checkout_names_no_currency_and_is_refused_all_the_same(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->theSwitchIs($isOn);
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        $response = $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'order_note' => null, 'customer_id' => (string) $customer->id, 'address_id' => (string) $address->id,
            'billing_address_id' => null, 'coupon_code' => null, 'coupon_discount' => null,
            'payment_platform' => 'app', 'payment_method' => self::ONE_CURRENCY_GATEWAY, 'callback' => null,
            'payment_request_from' => 'app', 'guest_id' => null, 'is_guest' => false,
            'is_check_create_account' => '0', 'password' => null,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'payment-currency')
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');

        $this->assertNothingWasWritten();
    }

    /** The same request with an EMPTY code: the global middleware nulls it, and it is judged the same way. */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_currency_field_that_arrives_empty_is_judged_and_not_waved_through(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->theSwitchIs($isOn);

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, '')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    /** The other side of it: a gateway that CAN take the store's default currency still goes through. */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_request_that_names_no_currency_still_pays_a_gateway_that_can_take_the_stores_own(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->theSwitchIs($isOn);

        $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, '')->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge());
    }

    /**
     * Nobody has named a currency here: the request names none, and the store has none to put in its place, because `system_default_currency` points at no
     * row. A gateway with one currency the store has switched on used to be asked for that one, whatever the cart was priced in, and a gateway with
     * several for the first active row in whatever order the engine returned them. A store that cannot say what it prices in cannot price this cart
     * either, so the payment is refused.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_store_with_no_default_currency_row_refuses_rather_than_charging_the_first_active_currency(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('system_default_currency', 999);
        $this->theSwitchIs($isOn);

        $this->assertSame(
            '',
            app(GatewayCurrencySupport::class)->customersCurrencyCode(['payment_method' => self::ONE_CURRENCY_GATEWAY]),
            'a store with no default currency row answered with a code anyway'
        );

        $decision = app(GatewayCurrencySupport::class)->decideForRequest(['payment_method' => self::ONE_CURRENCY_GATEWAY]);
        $this->assertTrue($decision->refused(), 'a payment was allowed at a figure nobody had decided');
        $this->assertSame(GatewayCurrencyDecision::NO_CURRENCY_TO_CHARGE_IN, $decision->reason);
        $this->assertNull($decision->currencyCode, 'a currency was named for a store that has none');

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, '')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    /** The same store, and a gateway whose declared currencies run to six rather than one. */
    public function test_the_same_store_refuses_a_gateway_with_several_declared_currencies_too(): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('system_default_currency', 999);
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::MANY_CURRENCY_GATEWAY, '')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    /**
     * And a gateway that declares NOTHING is refused here as well.
     *
     * A hole in the catalogue is not a claim about a customer's money, so a gateway that declares nothing is allowed in
     * every currency ({@see self::test_a_gateway_that_declares_no_currency_at_all_is_not_refused}) -- but that is an answer
     * about the GATEWAY, and what is missing here is the currency. There is no figure to charge whatever the gateway would
     * have taken, so the question the catalogue cannot answer never arises.
     */
    public function test_a_gateway_that_declares_nothing_is_refused_when_no_currency_can_be_named_either(): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('system_default_currency', 999);
        $this->switchTheRefusalOn();

        $decision = app(GatewayCurrencySupport::class)->decideForRequest(['payment_method' => 'mercadopago_pix']);
        $this->assertTrue($decision->refused(), 'a gateway that declares nothing was charged a currency nobody had named');
        $this->assertSame(GatewayCurrencyDecision::NO_CURRENCY_TO_CHARGE_IN, $decision->reason);
    }

    /**
     * What the customer is TOLD is about the shop, not about the method they chose.
     *
     * The other refusals name the payment method and the currency it cannot take, because that is what is wrong with them.
     * Here nothing is wrong with the method -- no method could take a payment the shop cannot price -- and there is no
     * currency to name, so the sentence about the method would be untrue on both halves.
     */
    public function test_the_refusal_says_the_shop_cannot_name_the_currency_rather_than_blaming_the_method(): void
    {
        $this->aMultiCurrencyStore();
        $this->setSetting('system_default_currency', 999);
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, '')
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'payment-currency')
            ->assertJsonPath('message', translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in'));
    }

    /**
     * And when the default currency row EXISTS but the store has retired it, there IS a code to judge --
     * so it is judged, and refused for the same reason any retired currency is: no rate anybody may
     * charge against. Measured at 403 with nothing written.
     */
    public function test_a_store_whose_default_currency_has_been_retired_refuses_rather_than_substituting(): void
    {
        // KWD is the one inactive row in this fixture.
        $this->aMultiCurrencyStore();
        $this->setSetting('system_default_currency', 4);
        $this->switchTheRefusalOn();

        $decision = app(GatewayCurrencySupport::class)->decideForRequest(['payment_method' => self::ONE_CURRENCY_GATEWAY]);
        $this->assertTrue($decision->refused());

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, '')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    // ------------------------------- the code judged is the code charged (Reviewer A, F2)

    /**
     * A lower-case currency code, driven through the real route and MEASURED AT THE CHARGE.
     *
     * The code once was judged in capitals and charged as it was posted, and the resolver of the charge looked it up as it stood: it missed its first
     * branch and charged KWD 31 for a cart worth SAR 375. One code is read, normalised, and handed both to the question and to the conversion.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_lower_case_currency_code_is_charged_in_that_currency_and_not_another(bool $isOn): void
    {
        $this->aStoreWhereKuwaitSortsFirst();
        $this->theSwitchIs($isOn);

        foreach (['sar' => 'a lower-case code', ' sar ' => 'a padded code', 'SAR' => 'the control case'] as $posted => $what) {
            DB::table('payment_requests')->delete();
            $this->startsAppPayment(self::GATEWAY_THAT_TAKES_RIYAL, $posted)->assertOk();
            $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), "{$what} was charged in another currency");
        }

        // And the dinar's row sorting first decides nothing for a customer whose own currency the gateway does not take.
        $this->assertSame($isOn ? null : 'SAR', $this->chargedOrRefused(gateway: self::GATEWAY_THAT_TAKES_RIYAL, named: 'USD'));
    }

    private function chargedOrRefused(string $gateway, string $named): ?string
    {
        $decision = app(GatewayCurrencySupport::class)->decide(gateway: $gateway, currencyCode: $named);

        return $decision->refused() ? null : $decision->chargedIn();
    }

    /** Four active currencies with Kuwait's row FIRST, so an answer that goes by the order of the rows shows itself. */
    private function aStoreWhereKuwaitSortsFirst(): void
    {
        $this->aMultiCurrencyStore();
        DB::table('currencies')->truncate();
        $id = 0;
        foreach ([['KWD', 'Kuwaiti Dinar', 0.31], ['SAR', 'Saudi Riyal', 3.75], ['USD', 'United States Dollar', 1], ['BDT', 'Bangladeshi Taka', 110]] as [$code, $name, $rate]) {
            DB::table('currencies')->insert([
                'id' => ++$id, 'name' => $name, 'code' => $code, 'symbol' => $code, 'exchange_rate' => $rate, 'status' => 1,
            ]);
        }

        // Riyal is still what the store prices in by default; only the row order changed.
        $this->setSetting('system_default_currency', 2);
    }

    // ------------------- a gateway that declares nothing is not judged (both reviewers)

    /**
     * `mercadopago_pix` has a start route and NO entry in the declared-currency map. A gateway that declares nothing makes no claim that could be
     * contradicted, so refusing it every currency there is would stop a gateway an operator configured from taking money. It is charged in the currency
     * the customer shops in. It used to be charged in dollars, USD 100 on a cart worth SAR 375, although nothing says it takes any.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_gateway_that_declares_no_currency_at_all_is_charged_in_the_customers(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->theSwitchIs($isOn);
        $catalog = app(PaymentGatewayCatalog::class);

        $declarationless = array_values(array_diff(
            array_keys(PaymentGatewayCatalog::canonicalStartRoutes()),
            array_keys($catalog->declaredCurrencies())
        ));
        $this->assertSame(['mercadopago_pix'], $declarationless, 'the set of gateways that declare no currency has changed');
        $this->assertTrue($catalog->declaresNoCurrency(gateway: 'mercadopago_pix'));

        $this->startsAppPayment('mercadopago_pix', 'SAR')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), 'the dollar is back, on a cart priced in riyals');
    }

    /** Shopping in a currency the store has switched off: the market's own stands in, and with the switch on nothing does. */
    public function test_a_gateway_that_declares_nothing_charges_the_stores_own_currency_when_the_customers_is_switched_off(): void
    {
        $this->aMultiCurrencyStore(activeCodes: ['SAR', 'USD', 'BDT']);

        $this->startsAppPayment('mercadopago_pix', 'KWD')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), 'an inactive currency was charged, or the dollar was');

        DB::table('payment_requests')->delete();
        $this->switchTheRefusalOn();
        $this->startsAppPayment('mercadopago_pix', 'KWD')->assertStatus(403);
        $this->assertSame(0, $this->paymentRequests(), 'a currency the customer did not choose was charged with the refusal on');
    }

    /** With neither the customer's currency nor the store's own switched on there is no rate to charge at, and the dollar that is on is not a reason. */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_store_that_prices_in_nothing_active_refuses_rather_than_falling_to_the_dollar(bool $isOn): void
    {
        $this->aMultiCurrencyStore(activeCodes: ['USD']);
        $this->theSwitchIs($isOn);

        $decision = app(GatewayCurrencySupport::class)->decide(gateway: 'mercadopago_pix', currencyCode: 'KWD');
        $this->assertTrue($decision->refused(), 'the dollar was charged on a store that prices in nothing active');
        $this->assertSame(GatewayCurrencyDecision::CURRENCY_INACTIVE, $decision->reason);

        $this->startsAppPayment('mercadopago_pix', 'KWD')->assertStatus(403);
        $this->assertNothingWasWritten();
    }

    /**
     * An older spelling of a gateway is judged as the gateway it is -- AND charged as it. `my_fatoorah` once was judged as `fatoorah`, which takes riyals,
     * and charged as a name nobody lists, in dollars. The payment row still records the method the customer posted, because an older payment link
     * names that spelling.
     */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_an_older_spelling_of_a_gateway_is_judged_and_charged_as_the_gateway_it_is(bool $isOn): void
    {
        $this->aMultiCurrencyStore();
        $this->theSwitchIs($isOn);
        $catalog = app(PaymentGatewayCatalog::class);

        $this->assertArrayHasKey('my_fatoorah', PaymentGatewayCatalog::ALIASES);
        $this->assertFalse($catalog->declaresNoCurrency(gateway: 'my_fatoorah'), 'an alias looks like a gateway that declares nothing');
        $this->assertSame($isOn ? null : 'SAR', $this->chargedOrRefused(gateway: 'my_fatoorah', named: 'BDT'));

        $this->startsAppPayment('my_fatoorah', 'SAR')->assertOk();
        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge(), 'an older spelling was charged in a currency nobody chose');
        $this->assertSame('my_fatoorah', DB::table('payment_requests')->value('payment_method'), 'the payment row stopped recording the spelling the customer posted');
    }

    // --------------------------- the refusal must not sign the customer out (both reviewers)

    /**
     * The order-edit route answers 401 for a dead session, and lavkooapp clears the login token on ANY
     * 401: api_error_handler.dart `case 401` calls AuthController::clearSharedData(), which removes
     * userLoginToken and guestId from shared preferences -- the same call the logout sheet makes. The
     * `case 403` arm reads the same message fields and touches nothing. So an ordinary, operator-expected
     * refusal answered 401 showed the message and signed the customer out mid-payment.
     *
     * This refusal is answered 403. The cases that already used 401 keep it, which is asserted here too,
     * because changing a status an existing client already parses is not what this lane is for.
     */
    public function test_the_order_edits_refusal_does_not_sign_the_customer_out_and_the_old_401s_remain(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $this->paysTheDueAmount(self::ONE_CURRENCY_GATEWAY, 'SAR')->assertStatus(403);

        // An order that does not exist: still 401, the status this route has always answered.
        $customer = $this->makeCustomer();
        $this->asCustomer($customer)->postJson(self::EDIT_DUE_APP, [
            'order_id' => 999999, 'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'current_currency_code' => 'SAR',
        ])->assertStatus(401)->assertJsonPath('message', translate('Order_not_found'));
    }

    /**
     * A failure that comes out of the SAME method by the other route keeps its 401: a due amount of zero
     * makes generate_link throw, and that return carries no refusal name. Without this the mapping could
     * answer 403 for every failure and nothing would notice.
     *
     * Its own test method, not an extra request in the one above: `orders.id` is not auto-increment in
     * the real-engine test schema, so a second order in one method collides on MariaDB with
     * "Duplicate entry '0' for key 'PRIMARY'" (measured -- SQLite tolerated it and MariaDB did not).
     */
    public function test_a_due_payment_that_fails_for_another_reason_keeps_the_401_it_always_had(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();
        $order = $this->anOrderWithADueAmount($customer->id, due: 0);

        $this->asCustomer($customer)->postJson(self::EDIT_DUE_APP, [
            'order_id' => $order->id, 'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'current_currency_code' => 'SAR',
        ])->assertStatus(401);

        $this->assertSame(0, $this->paymentRequests());
    }

    // ------------------------------------- the session half of the one read (mutation S1)

    /**
     * The WEB routes judge the session whenever the form does not carry the field, and nothing pinned
     * that: deleting the session half of the one read left the whole suite green (Reviewer A's surviving
     * mutation S1). Laravel's ConvertEmptyStringsToNull makes an empty posted field null, and `??` on a
     * Request tests the fetched value, so the session really is what decides here.
     */
    public function test_the_websites_payment_start_is_refused_on_the_currency_in_the_session(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        // TAKA in the session, RIYAL as the store's default, and a gateway that declares the Riyal and
        // not the Taka. So only the session can produce this refusal: judged against the store default
        // instead, this very request would be ALLOWED. The first attempt at this test put the same code
        // in both places and the mutation that deletes the session read still passed.
        $response = $this->actingAs($customer, 'customer')->withSession(['currency_code' => 'BDT'])
            ->post(self::WEB_PAYMENT, [
                'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'payment_platform' => 'web', 'address_id' => $address->id,
            ]);

        $response->assertRedirect(route('checkout-payment'));
        $this->assertTheCustomerWasTold(currency: 'BDT');
        $this->assertNothingWasWritten();
    }

    /** And the session is what the conversion is given too, so an allowed one is charged in it. */
    public function test_the_websites_payment_start_is_charged_in_the_currency_in_the_session(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        $this->actingAs($customer, 'customer')->withSession(['currency_code' => 'SAR'])
            ->post(self::WEB_PAYMENT, [
                'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'payment_platform' => 'web', 'address_id' => $address->id,
            ])->assertRedirectContains('payment/myfatoorah/pay');

        $this->assertSame(['currency' => 'SAR', 'amount' => 375.0], $this->theCharge());
    }

    // ------------------------------- where in the path the guard sits (mutation S2)

    /**
     * The guard's POSITION, which nothing pinned: it is hoisted to the entry point, above the cart read,
     * the stock check and the minimum-order check, and only the last step of that was measured -- moving
     * it one statement further was red, moving it four was green (Reviewer A's surviving mutation S2).
     *
     * The gate chosen for it is the app-only shipping-method check inside the same method, below the cart
     * read: with `shipping_type` = order_wise, a physical product and NO cart_shippings row, the route
     * answers `errors.code = shipping-method`. That gate is reached only once the cart has been read, so
     * a guard still above it answers the CURRENCY message on exactly the same request -- and the test
     * below this one sends the same cart to a gateway that takes the currency and sees the shipping gate
     * answer, so the discriminator is proved live rather than assumed.
     *
     * (Two gates that look like they would serve do NOT, measured: an out-of-stock cart and a cart under
     * the minimum order amount are both answered by OrderManager::checkValidationForCheckoutPages, which
     * runs ABOVE the guard, so neither refusal says anything about where the guard sits.)
     */
    public function test_the_refusal_comes_before_the_cart_is_read(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();
        $this->aStoreThatChecksShippingAfterTheGuard();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id, false);

        $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id, 'current_currency_code' => 'SAR',
        ])
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'payment-currency');

        $this->assertSame(0, $this->paymentRequests());
    }

    /** The same cart, sent to a gateway that takes its currency: the gate below the guard really does answer. */
    public function test_the_gate_below_the_guard_is_live_on_the_same_cart(): void
    {
        $this->aMultiCurrencyStore();
        $this->aStoreThatChecksShippingAfterTheGuard();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id, false);

        $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id, 'current_currency_code' => 'SAR',
        ])
            ->assertStatus(403)
            ->assertJsonPath('errors.code', 'shipping-method');

        $this->assertSame(0, $this->paymentRequests());
    }

    private function aStoreThatChecksShippingAfterTheGuard(): void
    {
        $this->setSetting('shipping_method', 'inhouse_shipping');
        $this->setSetting('shipping_type', 'order_wise');
    }

    // ------------------------------- the app's own wallet route (Reviewer B)

    /**
     * POST /api/v1/add-to-fund, which is what lavkooapp's wallet screen calls
     * (lib/features/wallet/domain/repositories/wallet_repository.dart, AppConstants.addFundUri). The
     * first round drove the WEB top-up route with payment_request_from=app and called that the app's
     * route; this is the one the phone really posts to (found by Reviewer B).
     */
    public function test_the_apps_own_wallet_route_is_refused_and_still_pays_a_gateway_that_can(): void
    {
        $this->aMultiCurrencyStore();
        $this->walletTopUpIsOpen();
        $this->switchTheRefusalOn();
        $customer = $this->makeCustomer();

        $this->asCustomer($customer)->postJson('/api/v1/add-to-fund', [
            'amount' => 100, 'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => 'SAR',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');

        $this->assertNothingWasWritten();
        $this->assertSame(0.0, (float) $customer->fresh()->wallet_balance);

        // Settled for the same reason as the case above: under `multi_currency` a top-up start cannot hand a gateway a
        // figure the two readings of WhatAPaymentIsWorth disagree about, and today's reading charges 375 for 100 (E-V2).
        $this->theStoredUnitOfAPaymentIsSettled();

        $this->asCustomer($customer)->postJson('/api/v1/add-to-fund', [
            'amount' => 100, 'payment_method' => self::GATEWAY_THAT_TAKES_RIYAL, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => 'SAR',
        ])->assertOk();

        $this->assertSame(['currency' => 'SAR', 'amount' => 100.0], $this->theCharge());
    }

    // ------------------------------- which refusal answers first (Reviewer B, F9)

    /**
     * A gateway that is BOTH hidden by a D2-06 routing rule and unable to take the currency. The currency
     * guard sits at the entry point and the routing guard deep inside getCustomerPaymentRequest, so the
     * currency answers first. Deliberate -- the currency refusal is the one that runs before anything is
     * read -- and recorded here rather than left to be discovered (found by Reviewer B).
     */
    public function test_an_unusable_currency_answers_before_a_routing_rule_hides_the_method(): void
    {
        $this->aMultiCurrencyStore();
        $this->switchTheRefusalOn();

        $this->startsAppPayment(self::ONE_CURRENCY_GATEWAY, 'SAR')
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'payment-currency');

        // And on the wallet top-up it answers before the minimum/maximum band.
        $this->walletTopUpIsOpen();
        $this->setSetting('minimum_add_fund_amount', 5000);
        $customer = $this->makeCustomer();

        $this->asCustomer($customer)->postJson(self::ADD_FUND, [
            'amount' => 1, 'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => 'SAR',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (SAR)');
    }

    /**
     * The owner's decision of open financial decision 4 taken, for a case whose subject is not that decision.
     *
     * A top-up START under `multi_currency` hands a gateway one of the two readings of `WhatAPaymentIsWorth`, and while
     * they disagree the start is refused rather than charging a figure nobody decided (E-V2). A case about the currency
     * guard, or about what the other callers convert, has to say which reading its figures are in.
     */
    private function theStoredUnitOfAPaymentIsSettled(): void
    {
        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID]);
    }

    /**
     * The reading the platform ran on until 2026-12-20, put back on purpose.
     *
     * The owner settled open financial decision 4 on that date and the correction became the shipped default, so a case that is
     * about the refusal behind the OLD reading has to select it. The refusal did not go away with the decision: it is what a
     * store put back to the old reading still meets instead of storing `default_rate` times what was paid.
     */
    private function theOldReadingOfAPaymentIsPutBack(): void
    {
        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::AS_TODAY]);
    }

    // ---------------------------------------------------------------- nothing half-written

    /**
     * The website's refusals say why. A redirect on its own is indistinguishable from a page reload, so
     * the flashed message is read out of the session the request left behind.
     */
    private function assertTheCustomerWasTold(string $currency = 'SAR'): void
    {
        $told = array_column(session('toastr::messages') ?? [], 'message');

        $this->assertContains(
            translate('this_payment_method_cannot_take_payments_in_your_currency') . ' (' . $currency . ')',
            $told,
            'the customer was sent back without being told why'
        );
    }

    /**
     * No payment row, no new order, no order line, no money movement, no stock move and no account.
     *
     * `$ordersTheTestMade` is the orders the fixture itself created -- an order edit's due payment needs
     * one to be due on -- so a refused payment adding an order of its own is still caught.
     *
     * WHICH OF THESE ACTUALLY DISCRIMINATE, measured rather than assumed (found by Reviewer B): at a
     * payment START only `payment_requests` moves on the allowed path. The order, its lines, the
     * transaction, the stock move and the history row are all written on the gateway's callback, so those
     * assertions are equally true of the unguarded code and are a trap for a future change rather than
     * evidence about this guard. `payment_requests` and `users` are the two that bite here, and the
     * position of the guard is pinned separately, by the test that refuses before the cart is read.
     */
    private function assertNothingWasWritten(int $ordersTheTestMade = 0, int $usersTheTestMade = 1): void
    {
        $this->assertSame(0, $this->paymentRequests(), 'a payment row was written for a refused payment');
        $this->assertSame($usersTheTestMade, DB::table('users')->count(), 'an account was created for a refused payment');
        $this->assertSame($ordersTheTestMade, DB::table('orders')->count(), 'an order was written for a refused payment');
        $this->assertSame(0, DB::table('order_details')->count(), 'an order line was written for a refused payment');
        $this->assertSame(0, DB::table('order_transactions')->count(), 'a money movement was recorded for a refused payment');

        // Every product these tests create starts at ten, so anything else is a stock move.
        $this->assertSame([], DB::table('products')->where('current_stock', '<>', 10)->pluck('id')->all(), 'the stock moved for a refused payment');

        $this->assertSame(0.0, (float) DB::table('users')->sum('wallet_balance'), 'a wallet moved for a refused payment');
        $this->assertSame(0, DB::table('order_status_histories')->count());
    }
}
