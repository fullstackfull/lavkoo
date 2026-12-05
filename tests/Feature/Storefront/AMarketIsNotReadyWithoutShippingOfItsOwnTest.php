<?php

namespace Tests\Feature\Storefront;

use App\Console\Commands\StorefrontLifecycleCommand;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\Storefront\StorefrontShippingReadiness;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * I2-12's last word: SHIPPING, the one prerequisite the criterion named that the preflight did not ask about.
 *
 * **The failure it catches, and why no other check sees it.** Local shipping rules belong to a storefront and are never inherited
 * (H1-14, `StorefrontMarketRows`), so a market with no shipping method of its own reads NONE -- deliberately, because giving it the
 * Saudi method at a Saudi price in Saudi riyals is the inheritance the platform's decisions forbid. Such a market passes every other
 * prerequisite: its legal texts are published and reviewed, its currency is decided, its selling company is registered, its tax is
 * approved, its gateway works, its catalogue is full and its pages render. Then a customer reaches the delivery step, is offered
 * nothing, and cannot finish. The only thing that reported it was that customer.
 *
 * **It asks the question the checkout asks.** A delivery charge comes out of `shipping_methods` only where a shipping type says
 * `order_wise`; where it does not, each line is charged the product's or the category's own cost
 * (`CartManager::updateProductShippingCost`) and the method table quotes nothing at all. So a platform with no order-wise shipping type
 * is READY whatever its method table holds -- a count of rows would have refused a market for the absence of rows nothing reads.
 *
 * **It ships OFF**, like the three prerequisites before it and for the same reason: what "ready to sell" includes beyond the legal
 * texts is the owner's open decision on D1-16. The first two tests are that claim, and they are the ones that matter most, because a
 * prerequisite switched on by accident refuses every market that sells today.
 *
 * The market column is added by the PLATFORM's own migration and not declared here: it is `ascii_bin` on MySQL and MariaDB, which is
 * what makes a market compare byte for byte, and a hand-declared `char(2)` takes the database's own case-insensitive collation instead.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AMarketIsNotReadyWithoutShippingOfItsOwnTest extends TestCase
{
    private const MARKET = 'KW';

    private const MARKET_CURRENCY = 'KWD';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheSettingsTable();
        $this->buildShippingTables();
        app(StorefrontShippingMethods::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('shipping_types');

        parent::tearDown();
    }

    // ---- it ships off -----------------------------------------------------------------------------------------------------------------

    public function test_the_check_ships_off_so_a_market_with_no_shipping_method_is_not_refused_for_it(): void
    {
        self::assertFalse((bool) config('gcc.storefronts.sale_gate.needs_shipping'), 'the shipping check ships off');

        $this->storefrontsOn();
        $this->chargeOrderWise();

        self::assertSame(StorefrontShippingReadiness::NOT_ASKED, app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET));
        self::assertNotContains(
            StorefrontPreflight::SHIPPING,
            $this->whatTheMarketIsMissing(),
            'a market was refused for a record nobody has been asked for yet',
        );
    }

    public function test_with_it_off_the_check_asks_the_database_nothing(): void
    {
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->methodOf(country: self::MARKET, status: 1);

        $queries = $this->queriesOf(static function (): void {
            app(StorefrontShippingReadiness::class)->isReady(self::MARKET);
        });

        self::assertSame([], $queries, 'while it is off it costs one config read and nothing else');
    }

    // ---- the refusal ------------------------------------------------------------------------------------------------------------------

    public function test_a_market_with_no_shipping_method_of_its_own_is_not_ready(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->methodOf(country: 'SA', status: 1);
        $this->methodOf(country: null, status: 1);

        self::assertSame(StorefrontShippingReadiness::NO_METHOD_OF_ITS_OWN, app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET));
        self::assertContains(
            StorefrontPreflight::SHIPPING,
            $this->whatTheMarketIsMissing(),
            'another market\'s method is not this market\'s, and the unmarked ones are the default storefront\'s',
        );
    }

    public function test_a_market_whose_only_method_is_switched_off_is_not_ready_either(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->methodOf(country: self::MARKET, status: 0);

        self::assertSame(
            StorefrontShippingReadiness::NO_METHOD_OF_ITS_OWN,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
            'a method a customer cannot be offered is not a method this market can charge',
        );
    }

    public function test_one_method_of_its_own_is_enough(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->methodOf(country: self::MARKET, status: 1);

        self::assertSame(StorefrontShippingReadiness::READY, app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET));
        self::assertNotContains(StorefrontPreflight::SHIPPING, $this->whatTheMarketIsMissing());
    }

    public function test_the_default_storefront_is_ready_on_the_methods_that_name_no_market(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->methodOf(country: null, status: 1);

        self::assertSame(
            StorefrontShippingReadiness::READY,
            app(StorefrontShippingReadiness::class)->reasonFor('SA'),
            'every method of this platform was made for the only storefront there has ever been',
        );
    }

    // ---- the states in which the method table is not what quotes a charge -------------------------------------------------------------

    public function test_a_platform_that_charges_per_product_is_ready_whatever_its_method_table_holds(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeProductWise();

        self::assertSame(
            StorefrontShippingReadiness::CHARGED_PER_PRODUCT,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
            'the charge comes from the lines, so no shipping method is what a customer of this market would be charged from',
        );
        self::assertNotContains(StorefrontPreflight::SHIPPING, $this->whatTheMarketIsMissing());
    }

    public function test_one_seller_quoting_order_wise_is_enough_for_the_method_table_to_be_what_a_customer_is_charged_from(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeProductWise();
        DB::table('shipping_types')->insert(['seller_id' => 7, 'shipping_type' => 'order_wise']);

        self::assertSame(
            StorefrontShippingReadiness::NO_METHOD_OF_ITS_OWN,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
            'under sellerwise shipping each seller carries its own type, so one order-wise seller makes the method table load-bearing',
        );
    }

    public function test_a_platform_with_no_shipping_type_at_all_charges_from_the_lines(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();

        self::assertSame(
            StorefrontShippingReadiness::CHARGED_PER_PRODUCT,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
            'the reading CartManager gives the same state: a shop whose setting is missing is treated as not order-wise',
        );
    }

    public function test_before_the_market_column_exists_every_market_reads_the_one_set_of_methods_and_is_ready(): void
    {
        $this->askForShipping();
        $this->storefrontsOn();
        $this->chargeOrderWise();
        $this->theMarketColumnMigration()->down();
        app(StorefrontShippingMethods::class)->forget();

        self::assertSame(
            StorefrontShippingReadiness::ONE_SET_OF_METHODS_FOR_THE_PLATFORM,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
            'the Saudi platform of today: one set of methods, so the question has no per-market answer to give',
        );
        self::assertNotContains(StorefrontPreflight::SHIPPING, $this->whatTheMarketIsMissing());
    }

    public function test_with_storefronts_off_every_market_reads_the_one_set_of_methods_and_is_ready(): void
    {
        $this->askForShipping();
        config(['gcc.storefronts.enabled' => false]);
        $this->chargeOrderWise();
        app(StorefrontShippingMethods::class)->forget();

        self::assertSame(
            StorefrontShippingReadiness::ONE_SET_OF_METHODS_FOR_THE_PLATFORM,
            app(StorefrontShippingReadiness::class)->reasonFor(self::MARKET),
        );
    }

    // ---- the report names it -----------------------------------------------------------------------------------------------------------

    public function test_the_preflight_asks_about_shipping_and_the_status_report_says_how_to_meet_it(): void
    {
        $prerequisites = app(StorefrontPreflight::class)->prerequisites();

        self::assertContains(StorefrontPreflight::SHIPPING, $prerequisites);
        self::assertArrayHasKey(
            StorefrontPreflight::SHIPPING,
            (new ReflectionClass(StorefrontLifecycleCommand::class))->getConstant('HOW_TO_MEET'),
            'a prerequisite added without a line in the report is how one went unprinted for a whole release',
        );
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    private function askForShipping(): void
    {
        config(['gcc.storefronts.sale_gate.needs_shipping' => true]);
    }

    private function storefrontsOn(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        app(StorefrontShippingMethods::class)->forget();
    }

    private function chargeOrderWise(): void
    {
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
    }

    private function chargeProductWise(): void
    {
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'product_wise']);
    }

    private function methodOf(?string $country, int $status): void
    {
        DB::table('shipping_methods')->insert([
            'creator_id' => 1,
            'creator_type' => 'admin',
            'title' => 'Standard ' . ($country ?? 'legacy') . ' ' . $status,
            'cost' => 10,
            'status' => $status,
            StorefrontShippingMethods::COLUMN => $country,
        ]);
        app(StorefrontShippingMethods::class)->forget();
    }

    /** @return list<string> */
    private function whatTheMarketIsMissing(): array
    {
        return app(StorefrontPreflight::class)->unmet(country: self::MARKET, currencyCode: self::MARKET_CURRENCY);
    }

    /** `shipping_methods` and `shipping_types` come from the installation dump, so a test that reads them builds them. */
    private function buildShippingTables(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('shipping_types');

        Schema::create('shipping_methods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type', 24)->nullable();
            $table->string('title')->nullable();
            $table->decimal('cost', 24, 2)->default(0);
            $table->string('duration')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('shipping_types', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('shipping_type')->nullable();
            $table->timestamps();
        });

        $this->theMarketColumnMigration()->up();
    }

    /** The settings the other prerequisites of the preflight read, so that asking it about a market reaches the one under test. */
    private function buildTheSettingsTable(): void
    {
        if (Schema::hasTable('business_settings')) {
            return;
        }

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    private function theMarketColumnMigration(): object
    {
        return require database_path('migrations/2026_12_22_100000_add_storefront_country_to_shipping_methods.php');
    }

    /** @return list<string> the statements a closure runs */
    private function queriesOf(callable $work): array
    {
        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $work();

        return $statements;
    }
}
