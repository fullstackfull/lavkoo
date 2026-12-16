<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\CustomerPasswordResetTestCase;
use Tests\Support\BuildsTrackOrderPage;

/**
 * The shop's own pages, on an installation that has not saved a payment setting.
 *
 * `getWebConfig()` answers null for a setting with no row, and indexing null raises E_WARNING, which Laravel's error handler turns into
 * an ErrorException: a 500. `track_order_result` read `getWebConfig(name: 'digital_payment')['status']` with nothing in front of it, so
 * the page a customer reaches WITHOUT signing in -- the one they open from the e-mail that confirmed their order -- answered 500 to
 * everybody while that row was absent.
 *
 * The same line stood twice more in `account_order_details`, and once in the storefront partial that offers the ways to pay. They are
 * guarded now and held to it by {@see \Tests\Unit\Architecture\EveryPaymentStartReadsItsBrandingThroughAHelperTest}, which reads every
 * such index in the application. This class drives the one of the four that a test can reach: the other three need a signed-in customer
 * and the whole order-details world, and the source census is what covers them until something builds it.
 */
class PagesAnswerWithoutTheirPaymentSettingsTest extends CustomerPasswordResetTestCase
{
    use BuildsTrackOrderPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTrackOrderPage();
    }

    /** @return array<string, array{0: string}> */
    public static function everyPaymentSettingTheTrackingPageReads(): array
    {
        return [
            'the digital-payment switch, which it indexes for one key' => ['digital_payment'],
            'the cash-on-delivery switch' => ['cash_on_delivery'],
            'the offline-payment switch' => ['offline_payment'],
        ];
    }

    #[DataProvider('everyPaymentSettingTheTrackingPageReads')]
    public function test_the_tracking_page_opens_when_a_payment_setting_has_no_row(string $setting): void
    {
        $this->orderToTrack(orderId: 900, phone: '+966551234567');
        DB::table('business_settings')->where('type', $setting)->delete();
        Cache::flush();

        $this->track(orderId: 900, phone: '+966551234567')
            ->assertOk()
            ->assertSee('TRACKING PAGE OF ORDER 900');
    }

    private function orderToTrack(int $orderId, string $phone): void
    {
        $customerId = $this->customer(phone: $phone, email: "tracker{$orderId}@example.test");
        DB::table('orders')->insert([
            'id' => $orderId, 'customer_id' => $customerId, 'is_guest' => 0, 'order_type' => 'default_type', 'order_status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_details')->insert(['order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function track(int $orderId, string $phone): TestResponse
    {
        return $this->get(route('track-order.result', ['order_id' => $orderId, 'phone_number' => $phone]));
    }
}
