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
use App\Services\Identity\PasswordOfAPendingAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\KeepsOrderDebugLogClean;

/** A guest who opens an account while paying online: what waits for the money holds the hash of the password, and the account opens with the password. */
final class ThePasswordOfANewAccountIsNotKeptReadableTest extends ApiAddressTestCase
{
    use AddsTheCustomerColumns;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use KeepsOrderDebugLogClean;

    private const TYPED = 'Riyadh-Rain-"77"';

    private const GUEST = 4100;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class,
            MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildSixStorefrontCheckoutWorld();
        $this->rememberOrderDebugLog();
        $this->addTheCustomerColumns();
        $this->setSetting('currency_model', 'single_currency');
        $this->setSetting('system_default_currency', (string) DB::table('currencies')->where('code', 'SAR')->value('id'));
        $this->setSetting('company_name', 'Lavkoo');
        $this->setSetting('company_web_logo', '{"image_name":"logo.png","storage":"public"}');
        $this->setSetting('billing_input_by_customer', '1');
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_payment_started_in_the_app_keeps_no_readable_password_and_the_account_opens_with_it(): void
    {
        $address = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['email' => 'huda@example.test', 'phone' => '+966559876543']);
        DB::table('carts')->insert([
            'customer_id' => self::GUEST, 'is_guest' => true, 'cart_group_id' => 'guest-' . self::GUEST, 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'guest-' . self::GUEST, 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        $this->withHeader('X-Storefront', 'SA')->postJson('/api/v1/digital-payment', [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'guest_id' => self::GUEST,
            'customer_id' => self::GUEST, 'is_guest' => 1, 'is_check_create_account' => 1, 'password' => self::TYPED, 'address_id' => $address->id,
        ])->assertOk();

        $payment = DB::table('payment_requests')->sole();
        $kept = json_decode($payment->additional_data, true)['new_customer_info'];
        $this->assertSame('+966559876543', $kept['phone']);
        $this->assertNotContains(self::TYPED, $kept);
        $this->assertStringNotContainsString(trim(json_encode(self::TYPED), '"'), $payment->additional_data);

        $this->theMoneyArrives($payment->additional_data);
        $this->assertTrue(Hash::check(self::TYPED, User::query()->where('phone', '+966559876543')->sole()->password));
    }

    public function test_the_address_step_of_the_website_keeps_no_readable_password_in_the_session(): void
    {
        $this->withSession(['guest_id' => self::GUEST])->postJson(route('customer.choose-shipping-address-other'), [
            'physical_product' => 'yes',
            'shipping' => http_build_query([
                'contact_person_name' => 'Huda Alqahtani', 'phone' => '+966559876543', 'email' => 'huda@example.test', 'address_type' => 'home',
                'country' => 'Saudi Arabia', 'city' => 'الرياض', 'zip' => '12211', 'address' => 'King Fahd Rd 12', 'latitude' => '24.7',
                'longitude' => '46.6', 'shipping_method_id' => 0,
            ]),
            'billing' => '', 'billing_addresss_same_shipping' => 'true', 'is_check_create_account' => 1,
            'customer_password' => self::TYPED, 'customer_confirm_password' => self::TYPED,
        ])->assertOk();

        $this->assertNotContains(self::TYPED, session('newCustomerRegister'));
        $this->assertTrue(Hash::check(self::TYPED, PasswordOfAPendingAccount::hashIn(session('newCustomerRegister'))));
    }

    public function test_a_payment_that_was_under_way_still_opens_its_account_before_and_after_the_old_ones_are_cleared(): void
    {
        $recent = $this->anOldPayment(phone: '+966550000001', daysAgo: 1);
        $old = $this->anOldPayment(phone: '+966550000002', daysAgo: 200);
        $other = (string) Str::uuid();
        DB::table('payment_requests')->insert(['id' => $other, 'additional_data' => '{"payment_mode":"web","new_customer_info":null}', 'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table('payment_requests')->where('id', $recent)->value('additional_data');

        foreach ([1, 2] as $run) {
            (require database_path('migrations/2027_03_31_110000_keep_no_password_in_a_payment.php'))->up();
        }

        $this->assertSame(0, DB::table('payment_requests')->where('additional_data', 'like', '%"password":%')->count());
        // MySQL keeps the keys of a json column in an order of its own.
        $this->assertEquals(['name' => 'Huda', 'l_name' => '', 'email' => null, 'phone' => '+966550000002', 'referral_code' => 'R2'], json_decode(DB::table('payment_requests')->where('id', $old)->value('additional_data'), true)['new_customer_info']);
        $this->assertSame('{"payment_mode":"web","new_customer_info":null}', DB::table('payment_requests')->where('id', $other)->value('additional_data'));

        foreach (['before' => $before, 'after' => DB::table('payment_requests')->where('id', $recent)->value('additional_data')] as $when => $additionalData) {
            DB::table('users')->delete();
            $this->theMoneyArrives($additionalData);
            $this->assertTrue(Hash::check(self::TYPED, User::query()->where('phone', '+966550000001')->sole()->password), $when);
        }
    }

    /** The code from before reads `password` of the payment as it stands and stops where there is none. */
    public function test_the_way_back_leaves_the_code_from_before_a_password_nobody_knows_and_the_way_up_again_the_one_that_was_typed(): void
    {
        $payment = $this->anOldPayment(phone: '+966550000001', daysAgo: 1);
        $kept = static fn (): array => json_decode(DB::table('payment_requests')->where('id', $payment)->value('additional_data'), true)['new_customer_info'];
        $migration = require database_path('migrations/2027_03_31_110000_keep_no_password_in_a_payment.php');
        $migration->up();
        $hash = $kept()['password_hash'];

        $migration->down();
        $found = $kept()['password'];
        $migration->down();

        $this->assertSame([40, $found, $hash], [strlen($found), $kept()['password'], $kept()['password_hash']], 'and going back twice changes nothing more');
        $this->assertFalse(Hash::check($found, $hash));
        $this->assertNotSame(self::TYPED, $found);

        $migration->up();
        $this->assertArrayNotHasKey('password', $kept());
        $this->theMoneyArrives(DB::table('payment_requests')->where('id', $payment)->value('additional_data'));
        $this->assertTrue(Hash::check(self::TYPED, User::query()->where('phone', '+966550000001')->sole()->password));
    }

    private function anOldPayment(string $phone, int $daysAgo): string
    {
        $id = (string) Str::uuid();
        $address = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['phone' => $phone]);
        $additionalData = [
            'customer_id' => self::GUEST, 'is_guest' => 1, 'is_guest_in_order' => 1, 'payment_mode' => 'app', 'order_note' => null, 'coupon_code' => null, 'address_id' => $address->id, 'billing_address_id' => $address->id,
            'new_customer_info' => ['name' => 'Huda', 'l_name' => '', 'email' => null, 'phone' => $phone, 'password' => self::TYPED, 'referral_code' => 'R' . substr($phone, -1)],
        ];
        DB::table('payment_requests')->insert(['id' => $id, 'additional_data' => json_encode($additionalData), 'created_at' => now()->subDays($daysAgo), 'updated_at' => now()]);

        return $id;
    }

    private function theMoneyArrives(string $additionalData): void
    {
        digital_payment_success(['is_paid' => 1, 'payment_method' => 'hyper_pay', 'transaction_id' => 'TXN-' . Str::random(6), 'additional_data' => $additionalData]);
    }
}
