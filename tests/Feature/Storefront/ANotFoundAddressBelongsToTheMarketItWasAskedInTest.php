<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ResolveStorefront;
use App\Services\Seo\AddressNotFound;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Exceptions\Handler as TheHandlerLaravelBuilds;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStorefrontLegalPages;
use Tests\TestCase;

/**
 * The broken-link log is written at all, and a 404 belongs to the market it was asked in (A1-V2).
 *
 * **The feature was dead, and that is the first thing this file proves.** SEO settings / Error Logs is a screen this platform has shipped
 * since 2024: `ErrorLogsController` lists the rows, saves a redirect on one and deletes them, `ErrorLogsRepository` reads and writes them,
 * `error_logs` has the columns for it -- and NOTHING EVER WROTE A ROW. The only writer was `App\Exceptions\Handler::render`, and that class
 * stopped being the application's exception handler the day the project replaced `app/Http/Kernel.php` with a `bootstrap/app.php`: Laravel
 * builds `Illuminate\Foundation\Exceptions\Handler` and never reads `app/Exceptions/Handler.php`. So the screen was empty on every
 * installation, the redirect field could not fire, and the file that looked like the live path was a trap for the next reader.
 * {@see test_the_handler_that_records_a_404_is_the_one_laravel_actually_builds} keeps that from coming back.
 *
 * **It ships off**, and {@see test_nothing_is_recorded_while_the_switch_is_off} is the case that says so: switching it on starts one row per
 * address that is asked for and not found -- a scanner sweeping a site writes many -- and makes the redirect field real, which is a change
 * an operator makes to a live shop rather than one a deployment makes for them.
 *
 * **Why one row served six markets, which the column list does not show.** `ServeStorefrontPathPrefix` runs before routing and REBUILDS the
 * request at the path behind the market's segment, so `/kw/offers` reaches the handler as `/offers`: byte for byte what a Saudi visitor's
 * 404 produces. Three reads had to learn the market together, and each is driven here on its own, because any one left out keeps the fault:
 * the lookup (or Kuwait reads Saudi Arabia's row, and its redirect), the increment (an `increment()` on a WHERE that names only the address
 * moves every market's count at once, so the number an operator decides by was the sum of six shops), and the stamp (or the lookup never
 * finds the row again and a second row is written on every hit).
 *
 * **The market is read from the request, and {@see test_the_market_is_read_on_a_path_that_matches_no_route} is why that matters.** A path
 * that matches no route never enters the `web` or `api` group, so nothing has bound a storefront when a 404 is rendered: a narrowing that
 * read `StorefrontContext::current()` would answer the default market for a visitor of every market and would be inert in exactly the way
 * {@see StorefrontSeoRedirectTest} records against itself. Every case here is driven over HTTP through the real kernel for that reason.
 */
class ANotFoundAddressBelongsToTheMarketItWasAskedInTest extends TestCase
{
    // The settings world a real web request boots and the view locations it renders the 404 page from: the same harness the business pages
    // are driven over HTTP with, rather than a second copy of it.
    use BuildsStorefrontLegalPages;

    private const MIGRATION = 'migrations/2027_02_11_100000_add_storefront_country_to_error_logs_table.php';

    private const TABLE = 'error_logs';

    private const MISSING = 'offers';

    private const ELSEWHERE = 'https://example.test/kuwaiti-offers';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBusinessPageTables();
        $this->prepareBusinessPageRendering();
        $this->buildTheErrorLogsTable();
        $this->theMarketMigration()->up();
        $this->forgetWhatWasRememberedAboutTheSchema();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.default_country' => 'SA',
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.paths.enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);
        $this->forgetWhatWasRememberedAboutTheSchema();

        parent::tearDown();
    }

    public function test_the_handler_that_records_a_404_is_the_one_laravel_actually_builds(): void
    {
        $this->assertInstanceOf(
            TheHandlerLaravelBuilds::class,
            app(ExceptionHandler::class),
            'the application\'s exception handler is Laravel\'s own, which is why a render callback in bootstrap/app.php is where this path has to live',
        );
        $this->assertFileDoesNotExist(
            app_path('Exceptions/Handler.php'),
            'app/Exceptions/Handler.php is not the handler in use: a 404 path written in it records nothing, which is how the Error Logs screen stayed empty for two years',
        );
        $this->assertFileDoesNotExist(
            app_path('Traits/ErrorLogsTrait.php'),
            'the trait existed only for that dead handler; the live path is App\\Services\\Seo\\AddressNotFound',
        );
    }

    public function test_nothing_is_recorded_while_the_switch_is_off(): void
    {
        $this->assertFalse(config('gcc.not_found.recorded'), 'this feature ships off: turning it on is an operator\'s change to a live shop');

        $this->askFor(self::MISSING)->assertNotFound();
        $this->askFor(self::MISSING, inTheMarket: 'KW')->assertNotFound();

        $this->assertSame(0, DB::table(self::TABLE)->count(), 'with the switch off nothing is written at all, which is where every installation is today');
    }

    public function test_the_secret_a_carrier_calls_with_is_not_written_down(): void
    {
        $this->theOperatorSwitchesTheLogOn();

        $this->askFor('api/fulfillment-webhooks/torod-point/the-secret-of-the-carrier/no-such-type');

        $this->assertStringEndsWith('/fulfillment-webhooks/torod-point/***/no-such-type', (string) DB::table(self::TABLE)->value('url'));
    }

    public function test_the_same_address_not_found_in_two_markets_is_two_rows(): void
    {
        $this->theOperatorSwitchesTheLogOn();

        $this->askFor(self::MISSING);
        $this->askFor(self::MISSING, inTheMarket: 'KW');

        $this->assertSame(
            ['KW' => 1, 'SA' => 1],
            $this->hitsByMarket(),
            'one address not found in two markets is two facts: `/offers` missing in Kuwait is not `/offers` missing in Riyadh',
        );
    }

    public function test_one_markets_broken_link_is_not_counted_against_another(): void
    {
        $this->theOperatorSwitchesTheLogOn();

        // The default market's row is written FIRST, deliberately: asked the other way round the second Kuwaiti hit is the only row there
        // is, so an increment that names the address rather than the row gives the same answer and this case proves nothing.
        $this->askFor(self::MISSING);
        $this->askFor(self::MISSING, inTheMarket: 'KW');
        $this->askFor(self::MISSING, inTheMarket: 'KW');

        $this->assertSame(
            ['KW' => 2, 'SA' => 1],
            $this->hitsByMarket(),
            'the hit belongs to the row of the market it happened in: an `increment()` on a WHERE that names only the address moves every market\'s count',
        );
    }

    public function test_a_redirect_written_for_one_market_is_not_applied_to_another(): void
    {
        $this->theOperatorSwitchesTheLogOn();
        $this->aRecorded404(market: 'KW', redirectTo: self::ELSEWHERE);

        $this->askFor(self::MISSING)->assertNotFound();
        $this->askFor(self::MISSING, inTheMarket: 'KW')->assertRedirect(self::ELSEWHERE);
    }

    public function test_the_unmarked_row_is_the_default_storefronts_redirect(): void
    {
        $this->theOperatorSwitchesTheLogOn();
        $this->aRecorded404(market: null, redirectTo: self::ELSEWHERE);

        $this->askFor(self::MISSING)->assertRedirect(self::ELSEWHERE);
        $this->askFor(self::MISSING, inTheMarket: 'KW')->assertNotFound();
    }

    public function test_the_market_is_read_on_a_path_that_matches_no_route(): void
    {
        $this->theOperatorSwitchesTheLogOn();

        $this->get('/kw/' . self::MISSING)->assertNotFound();

        $row = DB::table(self::TABLE)->first();

        $this->assertNotNull($row, 'the 404 was not recorded at all, so this case is measuring nothing');
        $this->assertSame('KW', $row->storefront_country, 'nothing binds a storefront on a path that matches no route, so the market has to be read from the request itself');
        $this->assertSame(
            url('/' . self::MISSING),
            $row->url,
            'the address recorded is the one behind the market segment, because the request was rebuilt at it before routing -- which is why the address alone could not say which market',
        );
    }

    public function test_with_storefronts_off_the_table_is_the_one_the_platform_has_always_had(): void
    {
        $this->theOperatorSwitchesTheLogOn();
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.paths.enabled' => false]);
        $this->forgetWhatWasRememberedAboutTheSchema();

        $this->askFor(self::MISSING);
        $this->askFor(self::MISSING, inTheMarket: 'KW');

        $this->assertSame([null => 2], $this->hitsByMarket(), 'with the switch off nothing is narrowed and nothing is stamped: one address is one row, as it has always been');
    }

    public function test_nothing_is_narrowed_before_the_migration_has_run(): void
    {
        $this->theOperatorSwitchesTheLogOn();
        $this->buildTheErrorLogsTable();
        $this->forgetWhatWasRememberedAboutTheSchema();

        $this->askFor(self::MISSING);
        $this->askFor(self::MISSING, inTheMarket: 'KW');

        $this->assertSame(1, DB::table(self::TABLE)->count(), 'before the column exists the queries must be the ones this platform has always made');
        $this->assertSame(2, (int) DB::table(self::TABLE)->value('hit_counts'));
    }

    public function test_an_installation_that_has_not_migrated_is_given_its_ordinary_404(): void
    {
        $this->theOperatorSwitchesTheLogOn();
        Schema::dropIfExists(self::TABLE);
        $this->forgetWhatWasRememberedAboutTheSchema();

        $this->askFor(self::MISSING)->assertNotFound();
    }

    public function test_the_addresses_this_platform_never_logs_are_still_not_logged(): void
    {
        $this->theOperatorSwitchesTheLogOn();

        $this->askFor('storage/missing-banner.png');
        $this->askFor('favicon.ico');
        $this->askFor('undefined');

        $this->assertSame(0, DB::table(self::TABLE)->count(), 'a missing asset is a deployment fact, not a broken link an operator redirects');
    }

    private function theOperatorSwitchesTheLogOn(): void
    {
        config(['gcc.not_found.recorded' => true]);
    }

    /** @return \Illuminate\Testing\TestResponse<\Illuminate\Http\Response> */
    private function askFor(string $path, ?string $inTheMarket = null)
    {
        return $this->get('/' . $path, $inTheMarket === null ? [] : [ResolveStorefront::HEADER => $inTheMarket]);
    }

    /**
     * What each market's row says about this address, keyed by the market, so a case reads as the fact it is about.
     *
     * @return array<string|null, int>
     */
    private function hitsByMarket(): array
    {
        $carriesAMarket = Schema::hasColumn(self::TABLE, StorefrontMarketRows::COLUMN);
        $hits = [];

        foreach (DB::table(self::TABLE)->orderBy('id')->get() as $row) {
            $hits[$carriesAMarket ? $row->storefront_country : null] = (int) $row->hit_counts;
        }

        ksort($hits);

        return $hits;
    }

    private function aRecorded404(?string $market, string $redirectTo): void
    {
        DB::table(self::TABLE)->insert([
            'status_code' => 404,
            'url' => url('/' . self::MISSING),
            'hit_counts' => 1,
            'redirect_url' => $redirectTo,
            'redirect_status' => '301',
            'storefront_country' => $market,
        ]);
    }

    /** Both services memoise what they read about this table, and every test builds its own database. */
    private function forgetWhatWasRememberedAboutTheSchema(): void
    {
        app(StorefrontMarketRows::class)->forget();
        app(AddressNotFound::class)->forget();
    }

    private function theMarketMigration(): object
    {
        return require database_path(self::MIGRATION);
    }

    /** The table as `2024_06_12_105137_create_error_logs_table.php` creates it, before this programme's column. */
    private function buildTheErrorLogsTable(): void
    {
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->integer('status_code');
            $table->string('url');
            $table->integer('hit_counts')->default(0);
            $table->string('redirect_url')->nullable();
            $table->string('redirect_status')->nullable();
            $table->timestamps();
        });
    }
}
