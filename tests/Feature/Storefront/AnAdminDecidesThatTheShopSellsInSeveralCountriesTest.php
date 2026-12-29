<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\MultiCountryMode;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Whether a shop sells in several countries is decided in the panel, is off as the shop ships, and can be taken back.
 *
 * It took several environment values and a deploy, so a shop of one country could not try it and could not leave it.
 */
class AnAdminDecidesThatTheShopSellsInSeveralCountriesTest extends AdminStorefrontScreenTestCase
{
    private const REASON = 'We open in a second country next month';

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('business_settings')->where('type', MultiCountryMode::SETTING)->delete();
        clearWebConfigCacheKeys();
        $this->asTheServerLeavesIt();
    }

    public function test_a_shop_ships_with_it_off(): void
    {
        app(MultiCountryMode::class)->applyToConfig();

        $this->assertFalse(app(MultiCountryMode::class)->isOn());
        $this->assertSame([], config('gcc.multi_country.turned_on'));
        foreach (config('gcc.multi_country.turns_on') as $switch) {
            $this->assertFalse(config($switch), "{$switch} is a switch of the configuration, and it is off");
        }
    }

    public function test_an_admin_turns_it_on_and_the_next_process_starts_with_it(): void
    {
        $this->signInAs(self::DEFAULT_MOVER);
        $this->post(route('admin.storefronts.several-countries.on'), ['reason' => self::REASON])->assertRedirect();
        $this->assertToastContains(translate('the_shop_now_sells_in_several_countries'));

        $this->asTheServerLeavesIt();
        app(MultiCountryMode::class)->applyToConfig();

        foreach (config('gcc.multi_country.turns_on') as $switch) {
            $this->assertTrue(config($switch), $switch);
        }
        $lines = $this->auditLines('storefront.multi_country.turned_on');
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('Default mover', (string) $lines[0]->after . json_encode($lines[0]));
        $this->assertSame(self::REASON, app(MultiCountryMode::class)->lastDecision()['reason']);
    }

    /** A worker runs for days, and begins each job under the decision as it stands then. A job done within a request stands under that request's. */
    public function test_a_worker_hears_of_it_before_its_next_job(): void
    {
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);

        foreach (['sync' => false, 'database' => true] as $queue => $hears) {
            $this->asTheServerLeavesIt();
            Event::dispatch(new JobProcessing($queue, Mockery::mock(Job::class)->shouldIgnoreMissing()));

            $this->assertSame($hears, app(MultiCountryMode::class)->isOn(), $queue);
        }
    }

    public function test_it_opens_no_country(): void
    {
        config(['gcc.storefronts.countries.KW.active' => false]);
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);

        $open = array_keys(array_filter(config('gcc.storefronts.countries'), static fn (array $entry): bool => $entry['active']));

        $this->assertSame([HomeCountry::code()], $open);
    }

    public function test_it_is_turned_off_again_even_where_the_configuration_was_cached_while_it_was_on(): void
    {
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);
        $cachedWhileItWasOn = config('gcc');

        $this->post(route('admin.storefronts.several-countries.off'), ['reason' => 'It was a trial'])->assertRedirect();
        $this->assertToastContains(translate('the_shop_now_sells_in_its_own_country_only'));

        config(['gcc' => $cachedWhileItWasOn]);
        app(MultiCountryMode::class)->applyToConfig();

        $this->assertFalse(app(MultiCountryMode::class)->isOn());
        $this->assertCount(1, $this->auditLines('storefront.multi_country.turned_off'));
    }

    /** What was cached for Kuwait before the mode was off would otherwise be served again, with the prices of that day. */
    public function test_nothing_cached_before_a_move_is_served_after_it(): void
    {
        foreach (['turnOn', 'turnOff'] as $move) {
            Cache::put('storefront:KW:the_products_of_the_home_page', 'as they were');
            app(MultiCountryMode::class)->{$move}(by: 'Owner', reason: self::REASON);

            $this->assertNull(Cache::get('storefront:KW:the_products_of_the_home_page'), $move);
        }
    }

    public function test_it_is_not_turned_off_while_another_country_holds_an_order_or_a_product(): void
    {
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);
        $this->aTableThatHoldsARowOf(country: 'KW');

        $this->post(route('admin.storefronts.several-countries.off'), ['reason' => 'It was a trial']);

        $this->assertToastContains('KW');
        $this->assertTrue(app(MultiCountryMode::class)->isOn());
        $this->assertSame([], $this->auditLines('storefront.multi_country.turned_off'));
    }

    /** With the switch off a way of sending of Kuwait stood at the checkout of the shop's own country, its 1.500 dinars asked for as 1.50 of the shop's own money. */
    public function test_it_is_not_turned_off_while_another_country_still_offers_a_way_of_sending_or_a_coupon(): void
    {
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);
        $this->tablesOfOffers();
        DB::table('shipping_methods')->insert(['title' => 'Kuwait courier', 'cost' => 1.5, 'status' => 1, 'storefront_country' => 'KW']);
        DB::table('coupons')->insert(['code' => 'EID', 'status' => 1, 'storefront_country' => 'AE']);

        $this->post(route('admin.storefronts.several-countries.off'), ['reason' => 'It was a trial']);

        $this->assertToastContains(translate('this_is_still_offered_for_another_country_so_turn_it_off_first'));
        $this->assertToastContains(translate('shipping_methods') . ' (KW)');
        $this->assertToastContains(translate('coupons') . ' (AE)');
        $this->assertTrue(app(MultiCountryMode::class)->isOn());
    }

    public function test_what_is_switched_off_or_is_of_the_shops_own_country_does_not_keep_it_on(): void
    {
        app(MultiCountryMode::class)->turnOn(by: 'Owner', reason: self::REASON);
        $this->tablesOfOffers();
        DB::table('shipping_methods')->insert([
            ['title' => 'Kuwait courier', 'cost' => 1.5, 'status' => 0, 'storefront_country' => 'KW'],
            ['title' => 'Our own courier', 'cost' => 9, 'status' => 1, 'storefront_country' => HomeCountry::code()],
            ['title' => 'The courier from before', 'cost' => 9, 'status' => 1, 'storefront_country' => null],
        ]);

        app(MultiCountryMode::class)->turnOff(by: 'Owner', reason: 'It was a trial');

        $this->assertFalse(app(MultiCountryMode::class)->isOn());
    }

    public function test_it_is_refused_where_the_shops_own_country_would_stop_selling(): void
    {
        config(['gcc.storefronts.legal.grandfathered' => []]);

        $this->post(route('admin.storefronts.several-countries.on'), ['reason' => self::REASON]);

        $this->assertToastContains(translate('the_shops_own_country_would_stop_selling_because_it_still_needs'));
        $this->assertFalse(app(MultiCountryMode::class)->isOn(), 'a refusal leaves every switch as it was');
        $this->assertNull(app(MultiCountryMode::class)->lastDecision());
    }

    public function test_what_the_server_turned_on_the_panel_does_not_turn_off(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        app(MultiCountryMode::class)->applyToConfig();

        $this->assertTrue(app(MultiCountryMode::class)->isSetByTheServer());
        $this->expectException(InvalidArgumentException::class);

        app(MultiCountryMode::class)->turnOff(by: 'Owner', reason: self::REASON);
    }

    /** @return array<string, array{int}> */
    public static function adminsWithoutThePermission(): array
    {
        return ['the lifecycle alone' => [self::LIFECYCLE_ADMIN], 'the legal texts' => [self::LEGAL_WRITER], 'another module' => [self::CATALOG_ADMIN]];
    }

    #[DataProvider('adminsWithoutThePermission')]
    public function test_only_who_may_move_the_first_country_may_turn_it_on(int $admin): void
    {
        $this->signInAs($admin);

        $this->post(route('admin.storefronts.several-countries.on'), ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));

        $this->assertFalse(app(MultiCountryMode::class)->isOn());
        $this->assertNull(app(MultiCountryMode::class)->lastDecision());
    }

    public function test_the_page_says_which_country_the_shop_sells_in_and_offers_the_switch(): void
    {
        $page = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

        $this->assertStringContainsString(route('admin.storefronts.several-countries.on'), $page);
        $this->assertStringContainsString(e(translate('it_is_off_so_the_shop_sells_in_one_country_and_nobody_is_asked_to_choose_one')), $page);

        $this->signInAs(self::LIFECYCLE_ADMIN);
        $this->assertStringNotContainsString(route('admin.storefronts.several-countries.on'), $this->get(route('admin.storefronts.index'))->assertOk()->getContent());
    }

    private function asTheServerLeavesIt(): void
    {
        config([...array_fill_keys(config('gcc.multi_country.turns_on'), false), 'gcc.multi_country.turned_on' => []]);
        app()->forgetInstance(MultiCountryMode::class);
    }

    private function tablesOfOffers(): void
    {
        foreach (['shipping_methods', 'coupons'] as $table) {
            Schema::dropIfExists($table);
            $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists($table));
        }
        Schema::create('shipping_methods', static function ($table): void {
            $table->id();
            $table->string('title', 100)->nullable();
            $table->decimal('cost', 40, 20)->default(0);
            $table->boolean('status')->default(true);
            $table->char('storefront_country', 2)->nullable();
        });
        Schema::create('coupons', static function ($table): void {
            $table->id();
            $table->string('code', 15)->nullable();
            $table->boolean('status')->default(true);
            $table->char('storefront_country', 2)->nullable();
        });
    }

    private function aTableThatHoldsARowOf(string $country): void
    {
        Schema::dropIfExists('products');
        Schema::create('products', static function ($table): void {
            $table->id();
            $table->string('storefront_country', 2)->default('SA');
        });
        DB::table('products')->insert(['storefront_country' => $country]);
        $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('products'));
    }
}
