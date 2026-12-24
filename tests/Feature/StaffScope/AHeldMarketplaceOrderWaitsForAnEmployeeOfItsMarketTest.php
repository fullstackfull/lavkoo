<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\ChannelAttentionReview;
use App\Models\ExternalOrderMapping;
use App\Services\SalesChannels\Dispatch\DispatchGate;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontDecisionTables;
use Tests\Support\CreatesChannelRecords;

/**
 * A marketplace order whose buyer ordered after its market had stopped waits for a person OF THAT MARKET (I2-09, GCC-14c): an employee restricted
 * to some countries is shown, and lets through, the orders of the accounts that sell there and of no other.
 *
 * The world: two stopped markets, Saudi Arabia paused by a person and Kuwait never opened, and one order of a marketplace account of each. The
 * sign-in check and the check of the module stay on, so every request is refused or served where a real one is.
 */
class AHeldMarketplaceOrderWaitsForAnEmployeeOfItsMarketTest extends AdminPagesTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontDecisionTables;
    use CreatesChannelRecords;

    private const KUWAIT_HAND = 41;

    private const UNRESTRICTED_HAND = 42;

    private const SAUDI_HAND = 43;

    private ExternalOrderMapping $saudiOrder;

    private ExternalOrderMapping $kuwaitiOrder;

    protected function middlewareToDisable(): array
    {
        return [
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: StorefrontLifecycle::settingName(country: ''));
        // The scopes are enforced only where a product can name its market.
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.default_country' => 'SA',
            'gcc.storefronts.countries' => [
                'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
            ],
            OrderPlacedAfterTheStop::SETTING => OrderPlacedAfterTheStop::HELD_FOR_A_PERSON,
            'sales_channels.managed_dispatch_enabled' => true,
            'sales_channels.buyer_data_transfer_enabled' => true,
        ]);
        app(StorefrontLifecycle::class)
            ->pause(country: 'SA', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the operations team', reason: 'Decision of the meeting');

        $this->saudiOrder = $this->anOrderOfAnAccountIn(country: 'SA', number: 'BOUGHT-IN-RIYADH');
        $this->kuwaitiOrder = $this->anOrderOfAnAccountIn(country: 'KW', number: 'BOUGHT-IN-KUWAIT');

        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Sales channels', 'module_access' => json_encode(['sales_channels']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::KUWAIT_HAND, 'name' => 'Kuwait hand', 'email' => 'fortyone@example.test', 'admin_role_id' => 40],
            ['id' => self::UNRESTRICTED_HAND, 'name' => 'Every market', 'email' => 'fortytwo@example.test', 'admin_role_id' => 40],
            ['id' => self::SAUDI_HAND, 'name' => 'Saudi hand', 'email' => 'fortythree@example.test', 'admin_role_id' => 40],
        ]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::KUWAIT_HAND, countries: ['KW']);
        $this->giveCountries(adminId: self::SAUDI_HAND, countries: ['SA']);
    }

    public function test_an_employee_is_shown_the_held_orders_of_their_own_market_alone(): void
    {
        $this->assertSame(['BOUGHT-IN-KUWAIT'], $this->heldOrdersShownTo(self::KUWAIT_HAND));
        $this->assertSame(['BOUGHT-IN-RIYADH'], $this->heldOrdersShownTo(self::SAUDI_HAND));
        $this->assertSame(['BOUGHT-IN-KUWAIT', 'BOUGHT-IN-RIYADH'], $this->heldOrdersShownTo(self::UNRESTRICTED_HAND), 'without a country, both');
    }

    public function test_an_employee_lets_through_an_order_of_their_own_market_and_none_of_another(): void
    {
        $this->signInAsStaff(self::KUWAIT_HAND)->post($this->release($this->saudiOrder), ['note' => 'The goods are here']);
        $this->assertToastContains(translate('attention_this_order_is_no_longer_held'));
        $this->assertSame(0, ChannelAttentionReview::count());

        $this->forgetToasts();
        $this->signInAsStaff(self::SAUDI_HAND)->post($this->release($this->saudiOrder), ['note' => 'The goods are here']);
        $this->assertToastContains(translate('attention_recorded'));
        $review = ChannelAttentionReview::sole();
        $this->assertSame([self::SAUDI_HAND, $this->saudiOrder->id], [(int) $review->reviewed_by, (int) $review->source_row_id]);
        $this->assertSame('SA', DB::table('audit_logs')->where('action', 'sales_channel.attention_released')->sole()->storefront_country);
    }

    /** The hold is a fact about the order: narrowed like a list, it would let an order go on because of who asked about it. */
    public function test_an_order_is_held_whoever_asks_about_it(): void
    {
        $this->saudiOrder->load('account');
        app(StaffCountryScope::class)->bind(request(), Admin::findOrFail(self::KUWAIT_HAND));

        $this->assertNull(ExternalOrderMapping::find($this->saudiOrder->id), 'this employee is not shown the order');
        $this->assertContains(OrderPlacedAfterTheStop::BLOCKER, app(DispatchGate::class)->evaluate($this->saudiOrder)->blockers);
    }

    private function anOrderOfAnAccountIn(string $country, string $number): ExternalOrderMapping
    {
        $account = $this->trendyolAccount(sellerId: $country . '-SELLER');
        $account->forceFill([
            'settings' => ['storefront_code' => $country, 'shipment_creation' => 'app'] + (array) $account->settings,
            'capability_approvals' => ['buyer_data_transfer' => ['by' => 1, 'reason' => 'owner approved']] + (array) $account->capability_approvals,
        ])->save();

        return $this->channelOrder($account->fresh(), ['external_order_id' => $number, 'purchased_at' => now()->addMinute()]);
    }

    /** @return list<string> */
    private function heldOrdersShownTo(int $adminId): array
    {
        $page = (string) $this->signInAsStaff($adminId)->get(route('admin.sales-channels.attention'))->assertOk()->getContent();

        return array_values(array_filter(['BOUGHT-IN-KUWAIT', 'BOUGHT-IN-RIYADH'], static fn (string $number): bool => str_contains($page, $number)));
    }

    private function release(ExternalOrderMapping $order): string
    {
        $source = OrderPlacedAfterTheStop::ATTENTION_SOURCE;

        return route('admin.sales-channels.attention.act', ['source' => $source, 'id' => $order->id, 'action' => 'release']);
    }
}
