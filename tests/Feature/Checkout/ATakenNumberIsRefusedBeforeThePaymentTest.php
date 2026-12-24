<?php

namespace Tests\Feature\Checkout;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\User;
use App\Rules\OneAccountPerPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * A guest who ticks "create an account" at a checkout is told that their number is registered BEFORE they pay (A2-06).
 *
 * An account asked for at a checkout that is paid online is opened when the money has arrived, and by then nobody can be asked for another
 * number: the settlement files the order with the account that holds it ({@see \Tests\Feature\Payments\APaidOrderIsFiledWithTheHolderOfItsNumberTest}).
 * So the question is asked where it can still be answered -- at the address step of the website, and before the app is handed the address of
 * the gateway -- whichever way the number is spelled. No payment is started and nothing is kept for one.
 */
final class ATakenNumberIsRefusedBeforeThePaymentTest extends ApiAddressTestCase
{
    use AddsTheCustomerColumns;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    private const AS_IT_IS_STORED = '055 123-4567';

    private const SPELLINGS = ['+966551234567', '00966551234567', '0551234567', '551234567', '966551234567', '055-123 4567', '٠٥٥١٢٣٤٥٦٧'];

    private const A_NUMBER_NOBODY_HAS = '+966559876543';

    private const GUEST = 4100;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class,
            MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildSixStorefrontCheckoutWorld();
        $this->addTheCustomerColumns();
        $this->setSetting('currency_model', 'single_currency');
        $this->setSetting('system_default_currency', (string) DB::table('currencies')->where('code', 'SAR')->value('id'));
        $theShop = ['company_name' => 'Lavkoo', 'company_web_logo' => '{"image_name":"logo.png","storage":"public"}', 'billing_input_by_customer' => '1'];
        foreach ($theShop as $type => $value) {
            $this->setSetting($type, $value);
        }
        config(['gcc.identity.canonical_phone.checked' => true]);

        User::query()->forceCreate([
            'id' => 71, 'f_name' => 'Dana', 'l_name' => 'Khalil', 'name' => 'Dana Khalil', 'email' => 'dana@example.test',
            'phone' => self::AS_IT_IS_STORED, 'password' => bcrypt('irrelevant'), 'is_active' => 1,
        ]);
    }

    /** @return array<string, array{string, array<int, string>}> the checkout, and the spellings its form lets through at all */
    public static function everyCheckoutThatIsPaidOnline(): array
    {
        return [
            // The website's form asks for at least four digits and counts the Latin ones alone, so it takes no number in Arabic digits.
            'the website: the address step' => ['takeTheAddressStepOnTheWebsite', preg_grep('/[0-9]/', self::SPELLINGS)],
            'the app: a delivery to an address' => ['startAPaymentInTheApp', self::SPELLINGS],
            'the app: an order with a billing address alone' => ['startAPaymentInTheAppForABillingAddress', self::SPELLINGS],
        ];
    }

    /** @param array<int, string> $spellings */
    #[DataProvider('everyCheckoutThatIsPaidOnline')]
    public function test_a_guest_is_told_before_they_pay_that_the_number_is_registered(string $checkout, array $spellings): void
    {
        foreach ($spellings as $typed) {
            $answer = $this->{$checkout}($typed)->assertStatus(403);

            $this->assertContains(OneAccountPerPhone::alreadyRegistered(), [$answer->json('errors'), $answer->json('message')], $typed);
            $this->assertStringNotContainsString('Dana', (string) $answer->getContent(), 'a visitor is not told whose the number is');
            $this->assertNull($this->theNumberThatWaitsForThePayment(), "{$typed} was kept for an account to be opened with");
        }

        $this->{$checkout}(self::A_NUMBER_NOBODY_HAS)->assertOk();

        $this->assertSame(self::A_NUMBER_NOBODY_HAS, $this->theNumberThatWaitsForThePayment(), 'and a number nobody has goes on to the payment');
        $this->assertSame(1, DB::table('users')->count(), 'no account is opened before the money has arrived');
    }

    #[DataProvider('everyCheckoutThatIsPaidOnline')]
    public function test_with_the_switch_off_another_spelling_goes_on_to_the_payment_as_it_does_today(string $checkout): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);

        $this->{$checkout}('+966551234567')->assertOk();

        $this->assertSame('+966551234567', $this->theNumberThatWaitsForThePayment());
    }

    // ---- what the website and the app send ----

    private function takeTheAddressStepOnTheWebsite(string $phone): TestResponse
    {
        $this->flushSession();

        return $this->withSession(['guest_id' => self::GUEST])->postJson(route('customer.choose-shipping-address-other'), [
            'physical_product' => 'yes',
            'shipping' => http_build_query([
                'contact_person_name' => 'Huda Alqahtani', 'phone' => $phone, 'email' => 'huda@example.test', 'address_type' => 'home',
                'country' => 'Saudi Arabia', 'city' => 'الرياض', 'zip' => '12211', 'address' => 'King Fahd Rd 12', 'latitude' => '24.7',
                'longitude' => '46.6', 'shipping_method_id' => 0,
            ]),
            'billing' => '',
            'billing_addresss_same_shipping' => 'true',
            'is_check_create_account' => 1,
            'customer_password' => 'a-long-enough-password',
            'customer_confirm_password' => 'a-long-enough-password',
        ]);
    }

    private function startAPaymentInTheApp(string $phone): TestResponse
    {
        return $this->startAPaymentFor(['address_id' => $this->anAddressOfTheGuest($phone)]);
    }

    private function startAPaymentInTheAppForABillingAddress(string $phone): TestResponse
    {
        return $this->startAPaymentFor(['billing_address_id' => $this->anAddressOfTheGuest($phone)]);
    }

    private function anAddressOfTheGuest(string $phone): int
    {
        return (int) $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['email' => 'huda@example.test', 'phone' => $phone])->id;
    }

    /** @param array<string, int> $address */
    private function startAPaymentFor(array $address): TestResponse
    {
        DB::table('carts')->delete();
        DB::table('cart_shippings')->delete();
        DB::table('carts')->insert([
            'customer_id' => self::GUEST, 'is_guest' => true, 'cart_group_id' => 'guest-' . self::GUEST, 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'guest-' . self::GUEST, 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        return $this->withHeader('X-Storefront', 'SA')->postJson('/api/v1/digital-payment', $address + [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'guest_id' => self::GUEST,
            'customer_id' => self::GUEST, 'is_guest' => 1, 'is_check_create_account' => 1, 'password' => 'a-long-enough-password',
        ]);
    }

    // ---- what is read back ----

    /** The phone of the account that will be opened when the money arrives: the website keeps it in the session, the app beside the payment. */
    private function theNumberThatWaitsForThePayment(): ?string
    {
        $besideThePayment = json_decode((string) DB::table('payment_requests')->value('additional_data'), true);

        return session('newCustomerRegister')['phone'] ?? $besideThePayment['new_customer_info']['phone'] ?? null;
    }
}
