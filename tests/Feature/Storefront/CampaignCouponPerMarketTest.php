<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\ExperienceCampaign;
use App\Models\User;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Commerce\CampaignMarkets;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponEligibleItems;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsCampaignCoupons;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * Each market a campaign runs in has its own coupon amounts, currency, limits, eligible products and budget (i:357).
 *
 * One campaign of Saudi Arabia and Kuwait names a coupon of each. They are linked on the admin screen and redeemed through the apply route and
 * the checkout of the customer API, from the storefront of each market: a cart of 100 riyals and a cart of 30 dinars.
 */
class CampaignCouponPerMarketTest extends ApiAddressTestCase
{
    use BuildsAdminEmployees;
    use BuildsAuditLogTable;
    use BuildsCampaignCoupons;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;

    private const APPLY = '/api/v1/coupon/apply';

    private const PRODUCTS = ['SA' => 1, 'KW' => 3, 'AE' => 2];

    /** What each market's coupon is: no figure of one is a figure of the other. */
    private const COUPONS = [
        'SA' => ['code' => 'RIYALS', 'discount' => 10, 'min_purchase' => 50, 'limit' => 2, 'budget' => 100, 'eligible_items' => null],
        'KW' => ['code' => 'DINARS', 'discount' => 1.505, 'min_purchase' => 10.505, 'limit' => 1, 'budget' => 1.505, 'eligible_items' => '{"products":[3]}'],
    ];

    /** @var array<string, int> the coupon of each market, by market */
    private array $couponIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting(type: 'minimum_order_amount_status', value: '0');
        $this->buildTheCouponsOfTheCheckout();
        (require database_path('migrations/2027_01_08_100000_create_coupon_redemptions_table.php'))->up();
        (require database_path('migrations/2027_01_08_100100_add_cap_and_budget_to_coupons_table.php'))->up();
        (require database_path('migrations/2027_01_21_100001_add_eligible_items_to_coupons_table.php'))->up();
        $this->buildTheCampaignTables();
        if (!Schema::hasTable(StorefrontVisibility::TABLE)) {
            (require database_path('migrations/2026_12_08_100000_create_storefront_entity_visibility_table.php'))->up();
        }
        $this->buildThePanel();
        $this->forgetWhatWasLearnt();
        config([
            'gcc.coupons.limits.enabled' => true, 'gcc.coupons.eligible_items.enabled' => true, 'commerce.enabled' => true, 'app.mode' => 'live',
        ]);

        foreach (self::COUPONS as $market => $coupon) {
            $this->couponIds[$market] = $this->giveCoupon(code: $coupon['code'], country: $market === 'SA' ? null : $market, attributes: $coupon);
        }
    }

    protected function tearDown(): void
    {
        $this->dropTheCampaignTables();
        foreach (['coupon_redemptions', StorefrontVisibility::TABLE, StaffCountryScope::TABLE] as $table) {
            Schema::dropIfExists($table);
        }
        $this->forgetWhatWasLearnt();

        parent::tearDown();
    }

    private function forgetWhatWasLearnt(): void
    {
        CouponAllowance::forget();
        CouponEligibleItems::forget();
        CouponCountry::flush();
        StorefrontVisibility::flush();
        StaffCountryScope::forgetTheSchema();
    }

    private function buildThePanel(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        Schema::dropIfExists('admins');
        Schema::dropIfExists('admin_roles');
        Schema::create('admin_roles', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('admins', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::dropIfExists(StaffCountryScope::TABLE);
        Schema::create(StaffCountryScope::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('country', 2);
            $table->timestamps();
        });
        DB::table('admin_roles')->insert(['id' => 1, 'name' => 'Master Admin', 'status' => 1]);
        DB::table('admins')->insert(['id' => 1, 'name' => 'Master', 'email' => 'master@example.test', 'admin_role_id' => 1, 'status' => 1]);
        $this->buildAuditLogTable();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    /** @param list<string> $markets */
    private function campaignOf(array $markets, string $status = ExperienceCampaign::STATUS_ACTIVE): ExperienceCampaign
    {
        $campaign = ExperienceCampaign::query()->create(['name' => 'Ramadan', 'status' => $status, 'page' => 'home', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
        app(CampaignMarkets::class)->apply($campaign, $markets);

        return $campaign;
    }

    /** @param list<int> $couponIds the boxes that are ticked when the form is sent */
    private function linkOnTheScreen(ExperienceCampaign $campaign, array $couponIds, ?Admin $as = null): TestResponse
    {
        app()->forgetInstance(StorefrontContext::class);

        return $this->actingAs($as ?? Admin::query()->findOrFail(1), 'admin')
            ->post(route('admin.commerce.campaigns.coupons.update', ['id' => $campaign->id]), ['coupons' => $couponIds])->assertRedirect();
    }

    /** @return list<string> */
    private function codesOf(ExperienceCampaign $campaign): array
    {
        return DB::table('coupons')->whereIn('id', app(CampaignCoupons::class)->idsOf(campaign: $campaign))->orderBy('code')->pluck('code')->all();
    }

    private function customerOf(string $market): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $market, productId: self::PRODUCTS[$market]);

        return $customer;
    }

    private function applyIn(string $market, User $customer, string $code): TestResponse
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        app()->forgetInstance(StorefrontContext::class);
        session()->flush();
        $this->serveAsHttpRequest(uri: self::APPLY);

        return $this->withoutHeader('X-Storefront')->asCustomer($customer)->getJson(uri: self::APPLY . "?code={$code}", headers: $this->storefrontHeader($market));
    }

    private function buyIn(string $market, User $customer, string $code): object
    {
        $this->asCustomer($customer)->getJson(uri: "/api/v1/customer/order/place?coupon_code={$code}", headers: $this->storefrontHeader($market))->assertOk();

        return DB::table('orders')->where('customer_id', $customer->id)->orderByDesc('id')->first();
    }

    /** @return list<string> the coupons the customer app lists in this market */
    private function listedIn(string $market): array
    {
        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: '/api/v1/coupon/list');
        $coupons = $this->withoutHeader('X-Storefront')->asCustomer($this->makeCustomer())
            ->getJson(uri: '/api/v1/coupon/list?limit=20&offset=1', headers: $this->storefrontHeader($market))->assertOk()->json('coupons');

        return collect($coupons)->pluck('code')->sort()->values()->all();
    }

    private function assertTakesOff(float $discount, TestResponse $response): void
    {
        $response->assertOk();
        $this->assertEqualsWithDelta($discount, $response->json('coupon_discount'), 0.000001);
    }

    private function assertRefused(string $sentence, TestResponse $response): void
    {
        $response->assertStatus(202);
        $this->assertStringStartsWith($sentence, $response->json());
    }

    public function test_one_campaign_gives_each_market_its_own_amount_currency_limit_items_and_budget(): void
    {
        $this->linkOnTheScreen(campaign: $this->campaignOf(markets: ['SA', 'KW']), couponIds: array_values($this->couponIds));
        $saudi = $this->customerOf('SA');
        $kuwaiti = $this->customerOf('KW');

        $this->assertTakesOff(10.0, $this->applyIn('SA', $saudi, 'RIYALS'));
        $this->assertTakesOff(1.505, $this->applyIn('KW', $kuwaiti, 'DINARS'));
        $inRiyals = $this->buyIn('SA', $saudi, 'RIYALS');
        $inDinars = $this->buyIn('KW', $kuwaiti, 'DINARS');

        $this->assertSame(['SAR', 'KWD'], [$inRiyals->currency_code, $inDinars->currency_code]);
        $this->assertEqualsWithDelta(10.0, (float) $inRiyals->discount_amount, 0.000001);
        $this->assertEqualsWithDelta(1.505, (float) $inDinars->discount_amount, 0.000001);

        $this->assertRefused(translate('this_coupons_discount_budget_has_been_used_up'), $this->applyIn('KW', $this->customerOf('KW'), 'DINARS'));
        $this->fillTheCartFrom(customer: $saudi, country: 'SA', productId: self::PRODUCTS['SA']);
        $this->assertTakesOff(10.0, $this->applyIn('SA', $saudi, 'RIYALS'));
        $this->assertTakesOff(10.0, $this->applyIn('SA', $this->customerOf('SA'), 'RIYALS'));
    }

    /** The limit of one use is Kuwait's alone, with money left in the budget; the item it names is one its cart does not hold. */
    public function test_a_limit_and_an_item_of_one_market_are_not_the_others(): void
    {
        DB::table('coupons')->where('id', $this->couponIds['KW'])->update(['budget' => 100]);
        $this->linkOnTheScreen(campaign: $this->campaignOf(markets: ['SA', 'KW']), couponIds: array_values($this->couponIds));
        $kuwaiti = $this->customerOf('KW');
        $this->buyIn('KW', $kuwaiti, 'DINARS');
        $this->fillTheCartFrom(customer: $kuwaiti, country: 'KW', productId: self::PRODUCTS['KW']);

        $this->assertRefused(translate('sorry_this_coupon_is_not_valid_for_this_user'), $this->applyIn('KW', $kuwaiti, 'DINARS'));

        DB::table('coupons')->where('id', $this->couponIds['KW'])->update(['eligible_items' => '{"products":[4]}']);
        $this->assertRefused(translate('minimum_purchase_amount_not_reached_for_this_coupon.'), $this->applyIn('KW', $this->customerOf('KW'), 'DINARS'));
        $this->assertTakesOff(10.0, $this->applyIn('SA', $this->customerOf('SA'), 'RIYALS'));
    }

    public function test_a_market_taken_out_of_the_campaign_closes_its_coupon_and_put_back_opens_it(): void
    {
        $campaign = $this->campaignOf(markets: ['SA', 'KW']);
        $this->linkOnTheScreen(campaign: $campaign, couponIds: array_values($this->couponIds));
        $customer = $this->customerOf('KW');

        app(CampaignMarkets::class)->apply($campaign, ['SA']);
        $this->assertRefused(translate('invalid_coupon'), $this->applyIn('KW', $customer, 'DINARS'));
        $this->assertSame([[], ['RIYALS']], [$this->listedIn('KW'), $this->listedIn('SA')]);

        app(CampaignMarkets::class)->apply($campaign, []);
        $this->assertTakesOff(1.505, $this->applyIn('KW', $customer, 'DINARS'));
        $this->assertSame([['DINARS'], ['RIYALS']], [$this->listedIn('KW'), $this->listedIn('SA')]);
    }

    /** @return array<string, array{array<string, mixed>, bool}> what is written on the campaign, and whether the limits are on */
    public static function campaignsThatAreNotLive(): array
    {
        $states = [
            'ended by its window' => ['ends_at' => '2020-01-02 00:00:00', 'starts_at' => '2020-01-01 00:00:00'],
            'not started' => ['starts_at' => '2037-01-01 00:00:00', 'ends_at' => null, 'status' => ExperienceCampaign::STATUS_SCHEDULED],
            'a draft' => ['status' => ExperienceCampaign::STATUS_DRAFT],
            'paused' => ['status' => ExperienceCampaign::STATUS_PAUSED],
            'ended' => ['status' => ExperienceCampaign::STATUS_ENDED],
        ];
        $cases = [];
        foreach ($states as $name => $state) {
            $cases[$name . ', with the limits on'] = [$state, true];
            $cases[$name . ', with the limits off'] = [$state, false];
        }

        return $cases;
    }

    /** @param array<string, mixed> $state */
    #[DataProvider('campaignsThatAreNotLive')]
    public function test_a_coupon_of_a_campaign_that_is_not_live_is_offered_and_redeemed_nowhere(array $state, bool $limitsAreOn): void
    {
        config(['gcc.coupons.limits.enabled' => $limitsAreOn]);
        $campaign = $this->campaignOf(markets: ['SA']);
        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['SA']]);
        $this->giveCoupon(code: 'ORDINARY', country: null);
        DB::table('experience_campaigns')->where('id', $campaign->id)->update($state);
        $customer = $this->customerOf('SA');

        $this->assertRefused(translate('invalid_coupon'), $this->applyIn('SA', $customer, 'RIYALS'));
        $this->assertTakesOff(5.0, $this->applyIn('SA', $customer, 'ORDINARY'));
        $this->assertSame(['ORDINARY'], $this->listedIn('SA'));
        $this->assertSame(['ORDINARY'], app(SectionDataResolver::class)->coupons(limit: 10)->pluck('code')->all());
        $this->assertSame([false, true], array_map(CampaignCoupons::mayRedeem(...), [$this->couponIds['SA'], (int) DB::table('coupons')->where('code', 'ORDINARY')->value('id')]));
        $this->assertSame('0', (string) $this->buyIn('SA', $customer, 'RIYALS')->coupon_code, 'and the checkout writes the order without it');
    }

    /** Without its row the coupon would redeem outside any campaign, so deleting the campaign keeps it closed until another names it. */
    public function test_deleting_the_campaign_deletes_no_coupon_and_opens_none(): void
    {
        $campaign = $this->campaignOf(markets: ['SA']);
        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['SA']]);
        $customer = $this->customerOf('SA');

        app()->forgetInstance(StorefrontContext::class);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin')->post(route('admin.commerce.campaigns.delete'), ['id' => $campaign->id])->assertRedirect();

        $this->assertSame(0, ExperienceCampaign::query()->count());
        $this->assertSame(2, DB::table('coupons')->count());
        $this->assertRefused(translate('invalid_coupon'), $this->applyIn('SA', $customer, 'RIYALS'));

        $next = $this->campaignOf(markets: ['SA']);
        $this->linkOnTheScreen(campaign: $next, couponIds: [$this->couponIds['SA']]);
        $this->assertTakesOff(10.0, $this->applyIn('SA', $customer, 'RIYALS'));

        $this->linkOnTheScreen(campaign: $next, couponIds: []);
        DB::table('experience_campaigns')->update(['status' => ExperienceCampaign::STATUS_ENDED]);
        $this->assertTakesOff(10.0, $this->applyIn('SA', $customer, 'RIYALS'));
    }

    /** An employee of Kuwait who may do both things sees Kuwait's coupons, links them, and leaves Saudi Arabia's link where it is. */
    public function test_an_employee_of_one_market_changes_that_markets_coupons_alone(): void
    {
        $campaign = $this->campaignOf(markets: ['SA', 'KW']);
        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['SA']]);
        $second = $this->giveCoupon(code: 'RIYALS2', country: null);
        $employee = $this->employeeOfKuwaitHolding(['themes_and_addons', 'marketing']);

        $page = $this->actingAs($employee, 'admin')->get(route('admin.commerce.campaigns.coupons.index', ['id' => $campaign->id]))->assertOk()->getContent();
        $this->assertStringContainsString('DINARS', $page);
        $this->assertStringNotContainsString('RIYALS', $page);

        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['KW'], $second], as: $employee);
        $this->assertSame(['DINARS', 'RIYALS'], $this->codesOf($campaign));
        $this->linkOnTheScreen(campaign: $campaign, couponIds: [], as: $employee);
        $this->assertSame(['RIYALS'], $this->codesOf($campaign));

        $lines = DB::table('audit_logs')->where('action', 'commerce.campaign_coupons_changed')->orderBy('id')->get();
        $this->assertSame([1, $employee->id, $employee->id], $lines->pluck('actor_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }

    /** @return array<string, array{list<string>}> */
    public static function halfOfThePermission(): array
    {
        return ['the campaigns without the coupons' => [['themes_and_addons']], 'the coupons without the campaigns' => [['marketing']]];
    }

    /** @param list<string> $modules */
    #[DataProvider('halfOfThePermission')]
    public function test_linking_needs_the_permission_of_the_campaigns_and_that_of_the_coupons(array $modules): void
    {
        $campaign = $this->campaignOf(markets: ['KW']);
        $employee = $this->employeeOfKuwaitHolding($modules);

        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['KW']], as: $employee)->assertRedirect(route('admin.dashboard.index'));
        $this->actingAs($employee, 'admin')->get(route('admin.commerce.campaigns.coupons.index', ['id' => $campaign->id]))->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame([], $this->codesOf($campaign));
        $this->assertFalse(app(CampaignCoupons::class)->mayLink());
    }

    public function test_the_screen_shows_each_markets_figures_in_its_own_money_and_has_no_field_to_change_one(): void
    {
        $campaign = $this->campaignOf(markets: ['SA', 'KW']);
        $this->giveCoupon(code: 'DIRHAMS', country: 'AE');
        $this->linkOnTheScreen(campaign: $campaign, couponIds: array_values($this->couponIds));
        $this->buyIn('KW', $this->customerOf('KW'), 'DINARS');
        app()->forgetInstance(StorefrontContext::class);

        $page = $this->actingAs(Admin::query()->findOrFail(1), 'admin')->get(route('admin.commerce.campaigns.coupons.index', ['id' => $campaign->id]))->assertOk()->getContent();
        $kuwait = substr($page, strpos($page, 'id="coupons-of-KW"'));

        $this->assertMatchesRegularExpression('/1\.505.*KWD.*10\.505.*budget\D*1\.505 KWD\D*1\.505 KWD/si', preg_replace('/\s+/', ' ', strip_tags($kuwait)));
        $this->assertStringNotContainsString('DIRHAMS', $page, 'the campaign does not run in the Emirates');
        preg_match_all('/<input[^>]*name="([^"]+)"/', $page, $fields);
        $this->assertSame(['_token', 'coupons[]'], array_values(array_unique($fields[1])));
    }

    /** As it ships: a link is neither read nor offered, and the coupon redeems as it did before anybody could link it. */
    public function test_off_no_link_is_read_and_the_screen_is_not_there(): void
    {
        $campaign = $this->campaignOf(markets: ['KW'], status: ExperienceCampaign::STATUS_ENDED);
        $this->linkOnTheScreen(campaign: $campaign, couponIds: [$this->couponIds['KW']]);
        config([CampaignCoupons::SETTING => false]);

        $this->assertTakesOff(1.505, $this->applyIn('KW', $this->customerOf('KW'), 'DINARS'));
        app()->forgetInstance(StorefrontContext::class);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin')->get(route('admin.commerce.campaigns.coupons.index', ['id' => $campaign->id]))->assertNotFound();
        $this->assertFalse(app(CampaignCoupons::class)->mayLink());
    }

    /** @param list<string> $modules */
    private function employeeOfKuwaitHolding(array $modules): Admin
    {
        $employee = $this->employeeHolding(modules: $modules);
        DB::table(StaffCountryScope::TABLE)->insert(['admin_id' => $employee->id, 'country' => 'KW', 'created_at' => now(), 'updated_at' => now()]);
        config(['gcc.staff.country_scopes' => true]);

        return $employee;
    }
}
