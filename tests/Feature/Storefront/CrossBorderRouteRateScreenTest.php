<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Shipping\CrossBorderRouteRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The operator's screen for cross-border route rates: who may price a route, in whose money, with how many decimals, and what is written
 * down when they do (H1-07, the owner's item 4 of the round-12 direction).
 *
 * The owner's words: "أوافق على تحضير شاشة إدارة أسعار مسار الشحن في بيئة التطوير، خلف مفتاح مغلق، مع الصلاحيات والتدقيق والعملة ودقة
 * الكسور والتحقق من المدخلات. ممنوع تفعيل أسعار أو أسواق حقيقية دون قرار لاحق." Prepare the screen behind a closed switch, with
 * permissions, auditing, currency, decimal precision and input validation; activating real rates or markets needs a later decision.
 *
 * Six things are asserted and each is one of those words.
 *
 * **The closed switch.** `gcc.shipping.cross_border_rates.screen` ships off and every route of the screen answers 404 while it is, for the
 * master admin as much as for anyone -- which is what makes "prepared" different from "available". It is a SECOND switch, separate from
 * `gcc.shipping.cross_border_rates.enabled`: that one decides whether a rate is CHARGED, and a rate saved while it is off changes nothing a
 * basket pays. The screen says so in words, because an operator typing figures is owed the difference between "saved" and "being charged".
 *
 * **The permission**, judged twice: the module the shipping screens sit behind, and the staff country scope. Only staff of the market the
 * goods LEAVE may price what it ships -- the side this platform is answerable for, the money is that market's and the warehouse is in it --
 * and the two actions that name an existing row look that row up and judge its own source rather than trust the id.
 *
 * **The currency is never asked for, and it is the DESTINATION market's.** `DestinationShippingCost` asks the reader for the currency
 * `StorefrontCurrency::currencyCodeInForce()` answers -- the money of the storefront SERVING the basket, which is the customer's own -- so a
 * customer buying Saudi goods for delivery in Kuwait is shopping the Kuwaiti storefront and paying dinars, and a Saudi-to-Kuwait rate is a
 * rate in dinars. The SOURCE market decides the price and the DESTINATION market's money is what it is quoted in. A typed currency would be
 * a way to enter a rate that silently never applies, so it is not asked for -- and a route INTO the default market cannot be priced at all,
 * because that storefront trades in the platform's own money and no row could ever match a basket sold there.
 *
 * **The decimals** are that currency's. Three for the dinar and the rial, and a market whose money has two is refused a third rather than
 * having it rounded away, because a figure nobody can charge is a figure somebody will later read as a charge.
 *
 * The REAL routes are driven rather than the controller, for the reason `CrossBorderPairsScreenTest` gives: the narrowing reads
 * `StaffCountryScope::boundCountries()`, and a test that sets that attribute by hand cannot tell a guard from a route where nothing binds
 * it. Every refusal has its unrestricted twin, because a refusal alone cannot tell a guard from a wrong URL.
 */
class CrossBorderRouteRateScreenTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const MASTER = 1;

    /** A catalog-only employee: the module this screen is NOT behind. */
    private const CATALOG_STAFF = 2;

    /** An employee of the module the shipping screens sit behind, seeded here because the shared world has no such role. */
    private const SETTINGS_STAFF = 80;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class,
            NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->aSettingsEmployee();

        Schema::dropIfExists(CrossBorderRouteRate::TABLE);
        (require database_path('migrations/2027_02_04_100000_create_cross_border_shipping_rates_table.php'))->up();
        app(CrossBorderRouteRate::class)->forget();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.default_country' => 'SA',
            // Set here and never in `config/gcc.php`: which markets are active is the owner's G0 decision and never a test's.
            'gcc.storefronts.countries' => [
                'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
                'AE' => ['path' => 'ae', 'currency' => 'AED', 'active' => true],
            ],
            // The screen open and the charging CLOSED, which is the combination the owner approved: rates can be prepared while every
            // basket is charged exactly what it is charged today.
            'gcc.shipping.cross_border_rates.screen' => true,
            'gcc.shipping.cross_border_rates.enabled' => false,
        ]);

        $this->theMarketsHaveTheirMoney();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(CrossBorderRouteRate::TABLE);
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** An employee whose role holds the module the shipping screens sit behind. */
    private function aSettingsEmployee(): void
    {
        DB::table('admin_roles')->insert([
            'id' => 60, 'name' => 'Business settings', 'module_access' => json_encode(['business_settings']), 'status' => 1,
        ]);
        DB::table('admins')->insert([
            'id' => self::SETTINGS_STAFF, 'name' => 'Settings', 'email' => 'settings@example.test', 'admin_role_id' => 60,
        ]);
    }

    /** The three currencies, active, because a storefront trades only in money this platform has switched on. */
    private function theMarketsHaveTheirMoney(): void
    {
        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('symbol')->nullable();
                $table->string('code', 10);
                $table->string('exchange_rate')->default(1);
                $table->boolean('status')->default(1);
                $table->timestamps();
            });
        }

        foreach ([['SAR', 3.75], ['KWD', 0.307], ['AED', 3.67]] as [$code, $rate]) {
            DB::table('currencies')->updateOrInsert(['code' => $code], ['name' => $code, 'symbol' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
    }

    /** @param array<string, string|int|null> $figures */
    private function priceTheRoute(array $figures = [], string $source = 'SA', string $destination = 'KW'): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.shipping.route-rates.record'), $figures + [
            'source' => $source,
            'destination' => $destination,
            'min_weight' => '0',
            'min_order_value' => '0',
            'base_cost' => '2.000',
            'per_kg_cost' => '0.250',
            'is_active' => 1,
        ]);
    }

    private function theOneRate(): ?object
    {
        return DB::table(CrossBorderRouteRate::TABLE)->first();
    }

    // ---- the closed switch ----------------------------------------------------------------------------------

    public function test_with_the_screen_switch_off_the_screen_is_not_there_at_all(): void
    {
        config(['gcc.shipping.cross_border_rates.screen' => false]);
        $this->signInAsStaff(self::MASTER);

        $this->get(route('admin.shipping.route-rates.index'))->assertNotFound();
        $this->priceTheRoute()->assertNotFound();
        $this->assertSame(0, DB::table(CrossBorderRouteRate::TABLE)->count(), 'a rate was written through a screen nobody has opened');
    }

    public function test_with_the_screen_switch_on_the_master_admin_may_open_it(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->get(route('admin.shipping.route-rates.index'))->assertOk();
    }

    /** And a rate saved while the CHARGING switch is off is a rate no basket pays, which is the owner's condition. */
    public function test_a_rate_saved_while_the_charging_switch_is_off_is_charged_to_nothing(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute()->assertSessionHasNoErrors();

        app(CrossBorderRouteRate::class)->forget();
        $this->assertNull(
            app(CrossBorderRouteRate::class)->quote(source: 'SA', destination: 'KW', currency: 'KWD', weight: '1', orderValue: '100'),
            'the engine answered a rate while its own switch is off, so a basket would be charged something new before anybody decided it',
        );
    }

    /** With the charging switch on as well, the rate this screen wrote is the rate the engine reads -- so the two cannot disagree. */
    public function test_the_rate_this_screen_wrote_is_the_rate_the_engine_reads(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute()->assertSessionHasNoErrors();

        config(['gcc.shipping.cross_border_rates.enabled' => true]);
        app(CrossBorderRouteRate::class)->forget();

        $this->assertSame(
            ['cost' => '2.250', 'free' => false, 'rate_id' => (int) $this->theOneRate()->id],
            app(CrossBorderRouteRate::class)->quote(source: 'SA', destination: 'KW', currency: 'KWD', weight: '1', orderValue: '100'),
        );
    }

    // ---- the permission -------------------------------------------------------------------------------------

    public function test_an_employee_of_another_module_is_refused_the_screen(): void
    {
        $this->signInAsStaff(self::CATALOG_STAFF);

        $this->get(route('admin.shipping.route-rates.index'))->assertRedirect(route('admin.dashboard.index'));
        $this->priceTheRoute()->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame(0, DB::table(CrossBorderRouteRate::TABLE)->count());
    }

    public function test_an_employee_of_the_right_module_reaches_it(): void
    {
        $this->signInAsStaff(self::SETTINGS_STAFF);

        $this->get(route('admin.shipping.route-rates.index'))->assertOk();
    }

    public function test_an_employee_of_the_source_market_may_price_what_it_ships(): void
    {
        $this->giveCountries(self::SETTINGS_STAFF, ['SA']);
        $this->signInAsStaff(self::SETTINGS_STAFF);

        $this->priceTheRoute()->assertSessionHasNoErrors();

        $this->assertSame('SA', $this->theOneRate()->source);
    }

    /** The refusal, with the twin above making it a refusal of the employee rather than of the URL. */
    public function test_an_employee_of_another_market_may_not_price_what_this_market_ships(): void
    {
        $this->giveCountries(self::SETTINGS_STAFF, ['KW']);
        $this->signInAsStaff(self::SETTINGS_STAFF);

        $this->priceTheRoute()->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate(), 'nothing was written');
        $this->assertSame(0, DB::table('audit_logs')->count(), 'and nothing was audited, because nothing happened');
    }

    public function test_an_employee_may_not_switch_off_another_markets_rate(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute(source: 'SA', destination: 'KW');
        $id = (int) $this->theOneRate()->id;

        $this->giveCountries(self::SETTINGS_STAFF, ['KW']);
        $this->signInAsStaff(self::SETTINGS_STAFF);
        $this->post(route('admin.shipping.route-rates.switch', $id), ['is_active' => 0])->assertSessionHasErrors('source');

        $this->assertSame(1, (int) $this->theOneRate()->is_active, 'another market\'s rate was switched off');
    }

    public function test_an_employee_may_not_remove_another_markets_rate(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute(source: 'SA', destination: 'KW');
        $id = (int) $this->theOneRate()->id;

        $this->giveCountries(self::SETTINGS_STAFF, ['KW']);
        $this->signInAsStaff(self::SETTINGS_STAFF);
        $this->delete(route('admin.shipping.route-rates.destroy', $id))->assertSessionHasErrors('source');

        $this->assertNotNull($this->theOneRate(), 'another market\'s rate was removed');
    }

    public function test_the_list_shows_only_the_rates_of_the_markets_the_employee_ships_from(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute(source: 'SA', destination: 'KW');
        // KW to AE and not KW to SA: a route into the default market cannot be priced at all, which the currency cases below are about.
        $this->priceTheRoute(['base_cost' => '5.00', 'per_kg_cost' => '0.25'], source: 'KW', destination: 'AE');

        $this->giveCountries(self::SETTINGS_STAFF, ['KW']);
        $this->signInAsStaff(self::SETTINGS_STAFF);
        $shown = $this->get(route('admin.shipping.route-rates.index'))->viewData('rates');

        $this->assertSame(['KW'], collect($shown)->pluck('source')->unique()->values()->all());
    }

    public function test_the_form_offers_only_the_markets_the_employee_may_price(): void
    {
        $this->giveCountries(self::SETTINGS_STAFF, ['KW']);
        $this->signInAsStaff(self::SETTINGS_STAFF);

        $page = $this->get(route('admin.shipping.route-rates.index'));

        $this->assertSame(['KW'], $page->viewData('sources'));
        $this->assertSame(['SA', 'KW', 'AE'], $page->viewData('destinations'), 'a destination is not a market this employee works in');
    }

    // ---- the auditing ---------------------------------------------------------------------------------------

    public function test_every_write_leaves_a_line_with_the_market_it_concerns(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute()->assertSessionHasNoErrors();
        $id = (int) $this->theOneRate()->id;
        $this->post(route('admin.shipping.route-rates.switch', $id), ['is_active' => 0]);
        $this->delete(route('admin.shipping.route-rates.destroy', $id));

        $this->assertSame(
            ['cross_border_route_rate_created', 'cross_border_route_rate_switched_off', 'cross_border_route_rate_removed'],
            DB::table('audit_logs')->orderBy('id')->pluck('action')->all(),
        );
        foreach (DB::table('audit_logs')->get() as $line) {
            $this->assertSame('SA', $line->storefront_country, 'the line is filed under the market whose shipping changed');
        }
    }

    public function test_a_corrected_figure_is_audited_as_a_change_with_what_it_was(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute(['base_cost' => '2.000']);

        $this->priceTheRoute(['base_cost' => '3.500'])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table(CrossBorderRouteRate::TABLE)->count(), 'the same band of the same route is one row, corrected');
        $line = DB::table('audit_logs')->where('action', 'cross_border_route_rate_changed')->first();
        $this->assertNotNull($line, 'a commercial figure changed with nothing saying it had been');
        $this->assertSame('2.000', json_decode($line->before, true)['base_cost']);
        $this->assertSame('3.500', json_decode($line->after, true)['base_cost']);
    }

    public function test_the_row_records_who_priced_it(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute();

        $this->assertSame(self::MASTER, (int) $this->theOneRate()->recorded_by);
    }

    public function test_correcting_a_figure_does_not_move_the_rates_birthday(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->priceTheRoute(['base_cost' => '2.000']);
        $born = $this->theOneRate()->created_at;

        $this->travel(2)->days();
        $this->priceTheRoute(['base_cost' => '3.500']);

        $this->assertSame($born, $this->theOneRate()->created_at, 'a corrected figure moved the row\'s birthday');
    }

    // ---- the currency ---------------------------------------------------------------------------------------

    public function test_the_currency_is_the_destination_markets_own_money_and_is_never_asked_for(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(source: 'SA', destination: 'KW')->assertSessionHasNoErrors();

        $this->assertSame('KWD', $this->theOneRate()->currency, 'the customer paying is the destination market\'s, and so is the money');
    }

    /** The other direction of the same pair is another market's money, which is why two directions are two rows. */
    public function test_the_other_direction_of_the_pair_is_priced_in_the_other_markets_money(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => '5.00', 'per_kg_cost' => '0.25'], source: 'KW', destination: 'AE')->assertSessionHasNoErrors();

        $this->assertSame('AED', $this->theOneRate()->currency);
    }

    /** A posted currency is ignored rather than honoured: the reader would refuse a row typed in money the market does not trade in. */
    public function test_a_currency_somebody_posted_is_not_the_one_stored(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['currency' => 'USD'], source: 'SA', destination: 'KW')->assertSessionHasNoErrors();

        $this->assertSame('KWD', $this->theOneRate()->currency);
    }

    /**
     * A route into a market with no money of its own cannot be priced, and the DEFAULT market is the standing example of one.
     *
     * The default storefront trades in the platform's own money, so `currencyCodeInForce()` answers null for it and no row could ever match
     * a basket sold there. That is the reader's limit, not this screen's choice, and it is refused in words rather than stored for somebody
     * to find later and read as a charge.
     */
    public function test_a_route_into_the_default_market_cannot_be_priced_because_no_row_could_match_it(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(source: 'KW', destination: 'SA')->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate(), 'a rate was stored for a market that could never be charged in it');
    }

    public function test_a_route_into_a_market_whose_money_is_switched_off_cannot_be_priced(): void
    {
        DB::table('currencies')->where('code', 'AED')->update(['status' => 0]);
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(source: 'SA', destination: 'AE')->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    // ---- the decimals ---------------------------------------------------------------------------------------

    public function test_three_decimals_are_kept_for_a_market_whose_money_has_three(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => '2.001', 'per_kg_cost' => '0.030'], source: 'SA', destination: 'KW')
            ->assertSessionHasNoErrors();

        // Compared at three decimals rather than as text: the column is decimal(24,3) and MariaDB answers '0.030' while SQLite answers
        // '0.03' for the same stored figure. What matters is the fils, and bccomp is what asks about the fils rather than the spelling.
        $rate = $this->theOneRate();
        $this->assertSame(0, bccomp((string) $rate->base_cost, '2.001', 3), 'a fils was lost on the way in: ' . $rate->base_cost);
        $this->assertSame(0, bccomp((string) $rate->per_kg_cost, '0.030', 3), 'per_kg_cost came back as ' . $rate->per_kg_cost);
    }

    public function test_a_decimal_the_markets_money_does_not_have_is_refused_rather_than_rounded(): void
    {
        config(['gcc.storefronts.currency.decimals' => ['SAR' => 2, 'KWD' => 3, 'AED' => 2]]);
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => '2.001', 'per_kg_cost' => '0.25'], source: 'SA', destination: 'AE')
            ->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate(), 'a figure nobody can charge was stored, to be read later as a charge');
    }

    public function test_that_same_market_takes_the_decimals_its_money_does_have(): void
    {
        config(['gcc.storefronts.currency.decimals' => ['SAR' => 2, 'KWD' => 3, 'AED' => 2]]);
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => '2.00', 'per_kg_cost' => '0.25'], source: 'SA', destination: 'AE')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            0,
            bccomp((string) $this->theOneRate()->base_cost, '2.000', 3),
            'stored at the column\'s own three, so the reader does one kind of arithmetic',
        );
    }

    // ---- the input validation -------------------------------------------------------------------------------

    public function test_a_figure_that_is_not_a_number_is_refused(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => 'free'])->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    public function test_a_negative_figure_is_refused(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['per_kg_cost' => '-1'])->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    public function test_a_band_whose_top_is_not_above_its_bottom_is_refused(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['min_weight' => '5', 'max_weight' => '5'])->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    public function test_an_open_ended_band_is_allowed_because_that_is_what_and_above_means(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['min_weight' => '5', 'max_weight' => ''])->assertSessionHasNoErrors();

        $this->assertNull($this->theOneRate()->max_weight);
    }

    public function test_a_required_figure_left_empty_is_refused(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(['base_cost' => ''])->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    public function test_a_market_the_platform_does_not_serve_is_refused(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(source: 'SA', destination: 'TR')->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate(), 'a row that will be read one day must not name a market nobody ships to');
    }

    public function test_a_market_shipping_to_itself_is_not_a_route(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->priceTheRoute(source: 'SA', destination: 'SA')->assertSessionHasErrors('source');

        $this->assertNull($this->theOneRate());
    }

    public function test_a_figure_posted_as_a_list_is_refused_rather_than_coerced(): void
    {
        $this->signInAsStaff(self::MASTER);

        $this->post(route('admin.shipping.route-rates.record'), [
            'source' => 'SA', 'destination' => 'KW', 'min_weight' => '0', 'min_order_value' => '0',
            'base_cost' => ['2.000'], 'per_kg_cost' => '0.250',
        ])->assertSessionHasErrors('base_cost');

        $this->assertNull($this->theOneRate());
    }
}
