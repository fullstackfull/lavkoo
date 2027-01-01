<?php

namespace Tests\Feature\Settings;

use App\Models\Admin;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Coupon\CouponEligibleItems;
use App\Services\Coupon\CouponSwitches;
use App\Services\Features\Feature;
use App\Services\Features\FeatureRegistry;
use App\Services\Features\FeatureState;
use App\Services\Features\FeatureStates;
use App\Services\Features\FeatureSwitch;
use App\Services\Features\FeatureTurn;
use App\Services\Features\ShippedFeatures;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Profiles\ProfilesOfTheWholeShopTestCase;
use Tests\Support\PublicAnswers\WholeShop;

/** The page of the features says what is true, changes nothing by being read, and what it switches off stops on the website and in the answer both apps read. */
class OnePageSaysHowEveryFeatureStandsTest extends ProfilesOfTheWholeShopTestCase
{
    private const PAGE = '/admin/settings/features';

    protected function setUp(): void
    {
        parent::setUp();
        $this->startSession();
    }

    // ---- nothing moves

    public function test_reading_the_page_and_the_answer_of_the_apps_changes_no_value(): void
    {
        $settings = $this->settings();
        $switches = $this->switches();
        $states = array_map(static fn (Feature $feature): array => $feature->switch->stands(), FeatureRegistry::all());

        $this->asTheOwner()->get(self::PAGE)->assertOk();
        $this->getJson('/api/v1/config')->assertOk();

        $this->assertSame($settings, $this->settings());
        $this->assertSame($switches, $this->switches());
        $this->assertSame($states, array_map(static fn (Feature $feature): array => $feature->switch->stands(), FeatureRegistry::all()));
        $this->assertDatabaseMissing('audit_logs', ['action' => FeatureTurn::RECORDED_AS]);
    }

    /** The first day: nobody decided anything in the panel, so each coupon switch is what the server's file says, either way. */
    public function test_until_the_owner_decides_the_server_has_the_last_word_on_the_coupons(): void
    {
        $this->giveTheCouponsTheirTables();

        foreach ([false, true] as $onTheServer) {
            config([CouponEligibleItems::SETTING => $onTheServer, CampaignCoupons::SETTING => $onTheServer]);

            $this->assertSame($onTheServer, CouponEligibleItems::isOn());
            $this->assertSame($onTheServer, CampaignCoupons::isOn());
            $this->assertSame($onTheServer ? FeatureSwitch::ON_ON_THE_SERVER : FeatureSwitch::OFF_ON_THE_SERVER, $this->why('campaign_coupons')[0]);
        }
    }

    // ---- what the page says

    public function test_every_feature_stands_on_the_page_with_its_name_its_reason_and_where_it_reaches(): void
    {
        $page = $this->asTheOwner()->get(self::PAGE)->assertOk();

        foreach (FeatureRegistry::all() as $key => $feature) {
            $state = app(FeatureStates::class)->of($feature);
            $page->assertSee("id=\"feature-$key\"", false);
            $page->assertSee($feature->name());
            $this->assertNotContains(FeatureStates::COULD_NOT_BE_READ, array_column($state->why, 'key'), "$key could not be read");
            $this->assertNotSame([], $feature->reach, $key);
            $this->assertNotSame([], $state->reasons(), $key);
        }
    }

    public function test_the_page_says_that_a_key_is_there_and_never_what_it_is(): void
    {
        $answer = $this->asTheOwner()->get(self::PAGE)->assertOk()->getContent();
        $features = str($answer)->betweenFirst('k-features"', 'id="k-settings-empty"')->toString();

        $this->assertStringContainsString('id="feature-push_messages"', $features);
        $this->assertSame([], $this->shop->marks->in($features));
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: Closure}> */
    public static function eachKindOfReason(): array
    {
        $setting = static fn (string $type, mixed $value): Closure => static function () use ($type, $value): void {
            $value === null ? DB::table('business_settings')->where('type', $type)->delete() : DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
            cache()->flush();
        };

        return [
            'switched on in the panel' => ['wallet', FeatureState::ON, FeatureSwitch::ON_IN_THE_PANEL, $setting('wallet_status', '1')],
            'switched off in the panel' => ['wallet', FeatureState::OFF, FeatureSwitch::OFF_IN_THE_PANEL, $setting('wallet_status', '0')],
            'never touched' => ['wallet', FeatureState::OFF, FeatureSwitch::NEVER_SWITCHED_ON, $setting('wallet_status', null)],
            'on in the file of the server' => ['password_again', FeatureState::ON, FeatureSwitch::ON_ON_THE_SERVER, static fn () => config(['gcc.staff.step_up.enabled' => true])],
            'off in the file of the server' => ['password_again', FeatureState::OFF, FeatureSwitch::OFF_ON_THE_SERVER, static fn () => config(['gcc.staff.step_up.enabled' => false])],
            'the add-on is missing' => ['auctions', FeatureState::NOT_YET, 'the_add_on_is_not_installed', static fn () => null],
            'the key is missing' => ['delivery_syria', FeatureState::NOT_YET, 'needs_a_key_of_the_shipping_company', $setting('delivery_syria', json_encode(['status' => 1]))],
            'nobody gave a payment company' => ['online_payment', FeatureState::NOT_YET, 'needs_a_payment_company_that_is_ready', static fn () => DB::table('addon_settings')->where('settings_type', 'payment_config')->update(['is_active' => 0])],
            'the feature it works through is off' => ['wallet_topup', FeatureState::OFF, FeatureStates::WORKS_THROUGH_ANOTHER, $setting('wallet_status', '0')],
        ];
    }

    #[DataProvider('eachKindOfReason')]
    public function test_the_reason_is_the_true_one(string $key, string $is, string $why, Closure $arrange): void
    {
        $arrange();

        $this->assertSame($why, $this->why($key)[0]);
        $this->assertSame($is, $this->state($key)->is);
        $this->asTheOwner()->get(self::PAGE)->assertSee($this->state($key)->reasons()[0]);
    }

    public function test_a_table_that_is_not_there_is_the_database_update_that_has_not_run(): void
    {
        config(['operational_costs.enabled' => true]);
        $this->withoutTheTable('operational_cost_contracts', function (): void {
            $this->assertSame(FeatureState::NOT_YET, $this->state('operational_costs')->is);
            $this->assertSame('the_database_update_has_not_run', $this->why('operational_costs')[0]);
        });
        $this->assertSame(FeatureState::ON, $this->state('operational_costs')->is);
    }

    public function test_the_door_of_a_page_is_shown_only_to_whoever_may_open_it(): void
    {
        $door = route('admin.business-settings.customer-settings');

        $this->asTheOwner()->get(self::PAGE)->assertSee($door, false);
        $this->as($this->employee(['shop_features']))->get(self::PAGE)->assertOk()->assertDontSee("class=\"k-feature__door\" href=\"$door\"", false);
    }

    // ---- what it switches

    /** @return array<string, array{0: string, 1: string, 2: string}> the feature, what the apps read, and the page of the website */
    public static function whatStopsEverywhereTogether(): array
    {
        return [
            'wallet' => ['wallet', 'wallet_status', '/wallet'],
            'points' => ['loyalty_points', 'loyalty_point_status', '/loyalty'],
            'magazine' => ['blog', 'blog_page', '/blog'],
            'registration of sellers' => ['seller_registration', 'seller_registration', '/vendor/auth/registration/index'],
        ];
    }

    #[DataProvider('whatStopsEverywhereTogether')]
    public function test_what_is_switched_off_here_is_off_on_the_website_and_in_the_answer_of_the_apps(string $key, string $flat, string $address): void
    {
        $this->switch($key, 'on')->assertRedirect();
        $this->assertNotEmpty($this->told()[$flat]);
        $this->signIn();
        $open = $this->get($address);
        $this->assertSame(200, $open->status(), "$address is not open while $key is on");

        $this->switch($key, 'off')->assertRedirect();
        $this->assertEmpty($this->told()[$flat]);
        $this->signIn();
        $this->assertNotSame(200, $this->get($address)->status(), "$address is still open");
        $this->assertDatabaseHas('audit_logs', ['action' => FeatureTurn::RECORDED_AS]);
    }

    public function test_buying_without_an_account_and_adding_money_stop_on_the_website_and_in_the_app(): void
    {
        foreach (['guest_checkout' => 'guest_checkout', 'wallet_topup' => 'add_funds_to_wallet'] as $key => $flat) {
            $this->switch($key, 'off');
            $told = $this->told();
            $this->assertEmpty($told[$flat]);
            $this->assertFalse($told['features'][$key]);

            $this->switch($key, 'on');
            $told = $this->told();
            $this->assertNotEmpty($told[$flat]);
            $this->assertTrue($told['features'][$key]);
        }
    }

    /** A payment into a wallet that is off would be taken and written down nowhere. */
    public function test_no_money_is_taken_for_a_wallet_that_is_off(): void
    {
        $this->switch('wallet', 'off');

        $this->signIn();
        $this->postJson('/customer/customer-add-fund-request', ['payment_request_from' => 'app'])->assertForbidden()->assertJsonPath('message', 'Add funds to wallet is deactivated');
    }

    public function test_the_owner_decides_over_the_server_about_the_coupons_and_the_apps_hear_it(): void
    {
        $this->giveTheCouponsTheirTables();
        config([CampaignCoupons::SETTING => true, CouponEligibleItems::SETTING => false]);

        $this->switch('campaign_coupons', 'off');
        $this->switch('coupons_for_chosen_items', 'on');

        $this->assertFalse(CampaignCoupons::isOn());
        $this->assertTrue(CouponEligibleItems::isOn());
        $this->assertSame(FeatureSwitch::OFF_IN_THE_PANEL, $this->why('campaign_coupons')[0]);
        $features = $this->told()['features'];
        $this->assertFalse($features['campaign_coupons']);
        $this->assertTrue($features['coupons_for_chosen_items']);
        $this->assertDatabaseHas('business_settings', ['type' => CouponSwitches::OF_CAMPAIGNS, 'value' => '0']);
    }

    public function test_what_lacks_something_cannot_be_switched_on(): void
    {
        $this->giveTheCouponsTheirTables();
        config([CampaignCoupons::SETTING => false]);

        $this->withoutTheTable(CampaignCoupons::TABLE, fn () => $this->switch('campaign_coupons', 'on')->assertRedirect());

        $this->assertDatabaseMissing('business_settings', ['type' => CouponSwitches::OF_CAMPAIGNS]);
    }

    public function test_a_feature_of_another_page_is_not_switched_here(): void
    {
        $before = $this->settings();

        $this->switch('outside_sellers', 'off')->assertRedirect();
        $this->switch('password_again', 'on')->assertRedirect();
        $this->switch('nothing_like_this', 'on')->assertNotFound();

        $this->assertSame($before, $this->settings());
    }

    public function test_an_add_on_that_is_in_the_shop_is_not_called_missing(): void
    {
        foreach (['blog', 'writing_helper'] as $key) {
            $this->assertNotContains('the_add_on_is_not_installed', $this->why($key), $key);
        }
        $this->assertSame(FeatureState::ON, $this->state('blog')->is);
    }

    // ---- who

    public function test_where_the_shop_asks_for_the_password_again_the_page_asks_too(): void
    {
        config(['gcc.staff.step_up.enabled' => true]);
        $before = $this->settings();

        $this->asTheOwner()->get(self::PAGE)->assertSee('id="feature-wallet-password"', false);
        $this->switch('wallet', 'off');

        $this->assertSame($before, $this->settings());
    }

    public function test_whoever_has_the_door_reads_and_the_main_administrator_alone_switches(): void
    {
        $before = $this->settings();

        $this->as($this->employee(['shop_features']))->get(self::PAGE)->assertOk()->assertDontSee('action="' . route('admin.settings.features.turn', 'wallet') . '"', false);
        $this->post(self::PAGE . '/wallet', ['to' => 'off'])->assertForbidden();

        $this->as($this->employee(['system_settings', 'business_settings']))->get(self::PAGE)->assertDontSee('id="feature-wallet"', false);
        $this->post(self::PAGE . '/wallet', ['to' => 'off']);

        $this->assertSame($before, $this->settings());
    }

    /** The apps are told what they can show or hide. How a protection stands is told to nobody. */
    public function test_the_apps_are_told_no_protection_and_the_settings_they_read_stay(): void
    {
        $told = $this->told();

        $this->assertSame(['outside_sellers', 'product_cards'], array_keys(array_filter($told['features'], static fn (bool $isOn, string $key): bool => FeatureRegistry::of($key)->group === 'sellers', ARRAY_FILTER_USE_BOTH)));
        foreach (array_keys($told['features']) as $key) {
            $this->assertNotContains(FeatureRegistry::of($key)->group, ['safety', 'connections', 'papers'], $key);
        }
        foreach (['business_mode', 'wallet_status', 'guest_checkout', 'seller_registration', 'loyalty_point_status'] as $flat) {
            $this->assertArrayHasKey($flat, $told);
        }
    }

    /** Off for every shop that says nothing, on for one that came with it, and the owner has the last word. */
    public function test_buying_on_one_page_follows_the_profile_of_the_shop_until_the_owner_decides(): void
    {
        $this->assertFalse($this->told()['features'][ShippedFeatures::ORDER_ON_ONE_PAGE]);

        config(['home.features' => [ShippedFeatures::ORDER_ON_ONE_PAGE]]);
        $this->assertTrue($this->told()['features'][ShippedFeatures::ORDER_ON_ONE_PAGE]);
        $this->assertSame([FeatureSwitch::SHIPS_ON], $this->why(ShippedFeatures::ORDER_ON_ONE_PAGE));

        $this->switch(ShippedFeatures::ORDER_ON_ONE_PAGE, 'off');
        $this->assertFalse($this->told()['features'][ShippedFeatures::ORDER_ON_ONE_PAGE]);

        config(['home.features' => []]);
        $this->switch(ShippedFeatures::ORDER_ON_ONE_PAGE, 'on');
        $this->assertTrue($this->told()['features'][ShippedFeatures::ORDER_ON_ONE_PAGE]);
    }

    public function test_both_apps_have_a_list_of_their_own_in_one_block_with_a_version(): void
    {
        $told = $this->told();
        $block = $told['capabilities'];

        $this->assertSame(FeatureStates::VERSION, $block['version']);
        $this->assertSame($told['features'], $block['customers']);
        foreach (['outside_sellers', 'seller_till', 'seller_registration', 'brands', 'coupon_limits'] as $key) {
            $this->assertIsBool($block['sellers'][$key], $key);
        }
        $this->assertArrayNotHasKey('wallet', $block['sellers']);
        foreach (array_keys($block['sellers']) as $key) {
            $this->assertNotContains(FeatureRegistry::of($key)->group, ['safety', 'connections', 'papers'], $key);
        }

        $this->switch('seller_registration', 'off');
        $this->assertFalse($this->told()['capabilities']['sellers']['seller_registration']);
    }

    public function test_what_has_to_be_ready_first_is_said_while_a_protection_is_off(): void
    {
        config(['gcc.staff.step_up.enabled' => false]);
        $first = translate(FeatureRegistry::of('password_again')->first);
        $this->asTheOwner()->get(self::PAGE)->assertSee($first);

        config(['gcc.staff.step_up.enabled' => true]);
        $this->asTheOwner()->get(self::PAGE)->assertDontSee($first);
    }

    /** @return array<string, mixed> */
    private function told(): array
    {
        return $this->getJson('/api/v1/config')->assertOk()->json();
    }

    private function switch(string $key, string $to): TestResponse
    {
        $answer = $this->asTheOwner()->from(self::PAGE)->post(self::PAGE . "/$key", ['to' => $to]);
        $this->app->forgetScopedInstances();

        return $answer;
    }

    private function state(string $key): FeatureState
    {
        return (new FeatureStates())->of(FeatureRegistry::of($key));
    }

    /** @return list<string> */
    private function why(string $key): array
    {
        return array_column($this->state($key)->why, 'key');
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        return DB::table('business_settings')->orderBy('type')->pluck('value', 'type')->all();
    }

    /** @return array<string, mixed> every switch of the server's file the page names */
    private function switches(): array
    {
        return collect(config()->all())->only(['gcc', 'marketing', 'sales_channels', 'odoo', 'operational_costs', 'fulfillment', 'myfatoorah'])->toArray();
    }

    private function giveTheCouponsTheirTables(): void
    {
        CouponEligibleItems::forget();
        CampaignCoupons::forget();
        $this->assertTrue(Schema::hasColumn('coupons', CouponEligibleItems::COLUMN) && Schema::hasTable(CampaignCoupons::TABLE));
    }

    private function withoutTheTable(string $table, Closure $act): void
    {
        Schema::rename($table, $table . '_away');

        try {
            $act();
        } finally {
            Schema::rename($table . '_away', $table);
        }
    }

    /** @param list<string> $modules */
    private function employee(array $modules): Admin
    {
        $role = 40 + (int) DB::table('admin_roles')->count();
        $this->shop->row('admin_roles', WholeShop::PLATFORM, ['id' => $role, 'name' => "Role $role", 'module_access' => $modules, 'status' => 1]);
        DB::table('admins')->insert(['id' => $role, 'admin_role_id' => $role, 'email' => "employee$role@example.com"] + (array) DB::table('admins')->find(1));

        return Admin::query()->findOrFail($role);
    }

    private function as(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();

        return $this->asTheOwner()->actingAs($admin, 'admin');
    }
}
