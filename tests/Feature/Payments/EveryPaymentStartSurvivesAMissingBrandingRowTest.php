<?php

namespace Tests\Feature\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * A shop that has never uploaded a web logo, or never typed a company name, can still take a payment.
 *
 * The three payment starts each put the shop's name and logo into the `additional_data` a gateway is handed, and until now
 * they read them THREE different ways. The digital-payment start asks `getStorageImages()`, which answers a placeholder for
 * a shop with no logo. The wallet top-up indexed the setting directly -- `getWebConfig('company_web_logo')['path']` -- and
 * read the name with `BusinessSetting::where(...)->first()->value`, and the order-edit due payment indexed the setting too.
 * `getWebConfig()` answers null for a setting with no row and `->first()` answers null for a missing one, so on a shop that
 * never set its branding the wallet top-up and the due payment were a 500 at the moment the customer pressed pay, while the
 * same customer's checkout went through.
 *
 * NOT A HYPOTHETICAL ROW. `company_web_logo` and `company_name` are written by the admin panel's website-setup screen and
 * are absent from a fresh install until somebody opens it: there is no migration and no seeder that writes either. The one
 * reason no test had ever seen this is that every harness that drives a payment start seeds both rows first --
 * {@see PaymentCurrencyTestCase::aStoreWithBranding()} says so in as many words, and
 * `StorefrontPaymentMethodCheckoutTest::setUp()` seeds them again -- so the fixtures were standing in for a screen nobody
 * had opened.
 *
 * WHAT IS ASSERTED, and why it is the payment and not the logo: a missing logo is a placeholder image on a gateway's page,
 * which nobody would file a bug about. What this pins is that the PAYMENT STARTS -- a `payment_requests` row is written and
 * a redirect link comes back -- because the alternative is a customer who cannot pay at all. The last two tests are the
 * other half: for a shop that HAS its branding the three starts now agree, and where the logo file is really on the disk
 * the value is the one the old read produced, byte for byte.
 *
 * THE THREE CASES, since the change is only worth its risk if it is confined to the broken ones. `storageLink()` answers
 * `['key', 'path', 'status']` with status 200 when the file is on the disk and 404 with a NULL path when it is not, and
 * `getWebConfig()` answers null when there is no row at all. So: file present, `getStorageImages()` returns that same
 * `path` and nothing changes; row present and file gone, the old read handed the gateway a null and the new one hands it a
 * placeholder; no row, the old read raised. Two cases changed and both were broken.
 */
class EveryPaymentStartSurvivesAMissingBrandingRowTest extends PaymentCurrencyTestCase
{
    private const ADD_FUND = '/customer/customer-add-fund-request';

    private const EDIT_DUE_APP = '/api/v1/edit-order/due-payment-by-digital-payment';

    private const APP_PAYMENT = '/api/v1/digital-payment';

    /** Declares Saudi Riyal, so the currency guard is never what answers in these tests. */
    private const GATEWAY = 'fatoorah';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderEditTables();
        $this->aSingleCurrencyStore();
    }

    /** The state of a shop whose website-setup screen nobody has opened: the row is not empty, it is absent. */
    private function theShopNeverSet(string ...$settings): void
    {
        DB::table('business_settings')->whereIn('type', $settings)->delete();
        Cache::flush();
        $this->useTaxIncludedPrices();

        foreach ($settings as $setting) {
            $this->assertSame(0, DB::table('business_settings')->where('type', $setting)->count(), "{$setting} is still there, so the test proves nothing");
        }
    }

    private function topsUpTheWallet(): TestResponse
    {
        $this->walletTopUpIsOpen();

        return $this->asCustomer($this->makeCustomer())->postJson(self::ADD_FUND, [
            'amount' => 100, 'payment_method' => self::GATEWAY, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => 'SAR',
        ]);
    }

    private function paysTheDueAmount(): TestResponse
    {
        $customer = $this->makeCustomer();
        $order = $this->anOrderWithADueAmount($customer->id);

        return $this->asCustomer($customer)->postJson(self::EDIT_DUE_APP, [
            'order_id' => $order->id, 'payment_method' => self::GATEWAY, 'payment_platform' => 'app',
            'payment_request_from' => 'app', 'current_currency_code' => 'SAR',
        ]);
    }

    private function startsTheCheckoutPayment(): TestResponse
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id,
            'current_currency_code' => 'SAR',
        ]);
    }

    /** @return array<string, mixed> the branding the one written payment row tells the gateway */
    private function whatTheGatewayWasTold(): array
    {
        $rows = DB::table('payment_requests')->get();
        $this->assertCount(1, $rows, 'the branding was read with ' . $rows->count() . ' payment rows in the table');

        return (array) json_decode((string) $rows->first()->additional_data, true);
    }

    public function test_a_wallet_top_up_starts_for_a_shop_that_never_uploaded_a_web_logo(): void
    {
        $this->theShopNeverSet('company_web_logo');

        $this->topsUpTheWallet()->assertOk()->assertJsonStructure(['redirect_link']);

        $this->assertNotSame('', (string) $this->whatTheGatewayWasTold()['business_logo'], 'the gateway was told no logo at all');
    }

    public function test_a_wallet_top_up_starts_for_a_shop_that_never_typed_a_company_name(): void
    {
        $this->theShopNeverSet('company_name');

        $this->topsUpTheWallet()->assertOk()->assertJsonStructure(['redirect_link']);
    }

    public function test_a_wallet_top_up_starts_for_a_shop_with_neither(): void
    {
        $this->theShopNeverSet('company_name', 'company_web_logo');

        $this->topsUpTheWallet()->assertOk()->assertJsonStructure(['redirect_link']);
    }

    public function test_an_order_edits_due_payment_starts_for_a_shop_with_no_branding(): void
    {
        $this->theShopNeverSet('company_name', 'company_web_logo');

        $this->paysTheDueAmount()->assertOk()->assertJsonStructure(['redirect_link']);
    }

    /**
     * The checkout payment start, which read the logo through `getStorageImages()` all along. It is here as the control that
     * says the other two were the odd ones out and not that this shop cannot pay at all: if this were red too, the finding
     * would be somewhere else entirely.
     */
    public function test_the_checkout_payment_start_already_survived_a_shop_with_no_branding(): void
    {
        $this->theShopNeverSet('company_name', 'company_web_logo');

        $this->startsTheCheckoutPayment()->assertOk()->assertJsonStructure(['redirect_link']);
    }

    /**
     * Where the logo file is really on the disk, the value is the one the old read produced: `getStorageImages()` hands back
     * the `path` of a 200 answer untouched. Asserted on the helper rather than through a faked disk, because what is in
     * question is the helper's treatment of a status-200 answer and not whether `fileCheck()` can find a fixture.
     */
    public function test_a_logo_that_is_really_on_the_disk_is_passed_through_as_it_was(): void
    {
        $answered = ['key' => 'logo.png', 'path' => 'https://shop.test/storage/company/logo.png', 'status' => 200];

        $this->assertSame($answered['path'], getStorageImages(path: $answered, type: 'shop'));
        $this->assertNotSame($answered['path'], getStorageImages(path: ['key' => 'logo.png', 'path' => null, 'status' => 404], type: 'shop'), 'a 404 answer is not passed through, which is the case the old read handed the gateway a null');
    }

    /** The other half: a shop that HAS its branding tells the gateway exactly what it told it before. */
    public function test_a_shop_that_has_its_branding_tells_the_gateway_the_same_name_and_logo_as_the_checkout(): void
    {
        $this->setSetting('company_name', 'Lavkoo');
        $this->setSetting('company_web_logo', ['image_name' => 'logo.png', 'storage' => 'public']);

        $this->topsUpTheWallet()->assertOk();
        $fromTheTopUp = $this->whatTheGatewayWasTold();

        DB::table('payment_requests')->delete();
        $this->startsTheCheckoutPayment()->assertOk();
        $fromTheCheckout = $this->whatTheGatewayWasTold();

        $this->assertSame('Lavkoo', $fromTheTopUp['business_name']);
        $this->assertSame($fromTheCheckout['business_name'], $fromTheTopUp['business_name'], 'two payment starts of one shop name it differently');
        $this->assertSame($fromTheCheckout['business_logo'], $fromTheTopUp['business_logo'], 'two payment starts of one shop show a different logo');
    }
}
