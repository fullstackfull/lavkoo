<?php

namespace Tests\Feature\Storefront;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Http\Middleware\ResolveStorefront;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsStorefrontLegalPages;
use Tests\TestCase;

/**
 * A page's robots and meta row belongs to one market (A1-V2).
 *
 * The row carries one page's title, description, canonical address and indexing directives. Read by the wrong market it puts the Saudi shop's words --
 * and the Saudi shop's canonical -- on the Kuwaiti shop, where a search engine keeps them, so this is not a mistake a later fix undoes.
 *
 * **Where the narrowing had to go, and why it is not inert.** These rows reach a page from 24 call sites, every one of them through
 * `RobotsMetaContentRepository`, so the rule lives in that repository and not at the call sites. That it fires on a real request is not assumed here:
 * `ResolveStorefront` is route middleware on the web route FILE, so it runs after the whole `web` group but BEFORE any controller, and
 * {@see test_the_narrowing_is_not_inert_on_a_real_request_through_the_real_middleware} drives a probe carrying that same middleware over HTTP and asks
 * the repository from inside the request. That test exists because of the fault {@see StorefrontSeoRedirectTest} records against itself: a narrowing
 * that reads a bound context proves nothing until something on that route binds it, and every assertion there passed while the narrowing was inert on
 * every page of the live shop.
 *
 * **What this file does NOT cover, named rather than left to be discovered.** `AppServiceProvider` reads the `default` row at BOOT, into
 * `web_config['default_meta_content']`, which the page falls back to when no row is found. Boot is before every middleware, so nothing is bound there
 * and narrowing that read would be exactly the inert kind. It needs the render-time treatment the market's branding already has (F-13's
 * `View::composer`), which is the next increment; until it lands, a market with no row of its own still falls back to the platform's. The write paths
 * (`add`, `update`, `updateByParams`, `updateOrInsert`, `delete`) are not narrowed either and stamp no market, so no row names a market yet on any
 * installation -- which is why this increment cannot change what any shop serves today.
 */
class ThePageMetaBelongsToOneMarketTest extends TestCase
{
    // The settings world a real web request boots, and the view locations it renders from: the same harness the legal pages are driven over
    // HTTP with, rather than a second copy of it. Its own `robots_meta_contents` is replaced below, because it holds only a page name.
    use BuildsStorefrontLegalPages;

    private const MIGRATION = 'migrations/2027_02_09_100000_add_storefront_country_to_robots_meta_contents_table.php';

    private const PAGE = 'home';

    private const SAUDI = 'Riyadh pharmacy, delivered the same day';

    private const KUWAIT = 'Kuwait pharmacy, delivered the same day';

    private const PROBE = '/__page-meta-probe';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBusinessPageTables();
        $this->prepareBusinessPageRendering();
        $this->buildTheRobotsTable();
        $this->theMarketMigration()->up();
        app(StorefrontMarketRows::class)->forget();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA', 'gcc.storefronts.countries.KW.active' => true]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('robots_meta_contents');
        app(StorefrontMarketRows::class)->forget();

        parent::tearDown();
    }

    public function test_with_storefronts_off_the_row_read_is_the_one_the_platform_has_always_read(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        app(StorefrontMarketRows::class)->forget();
        $this->aRowFor(market: null, title: self::SAUDI);
        $this->aRowFor(market: 'KW', title: self::KUWAIT);

        // Read as KUWAIT and not as the default market: asked as the default, this assertion passes whether the switch is read or not, because
        // the default market reads the unmarked rows either way.
        //
        // **Its teeth check came back INERT, and that is recorded rather than dressed up.** Mutating `StorefrontMarketRows::applies()` to
        // ignore both the switch and the missing column leaves this case GREEN, because `ResolveStorefront` reads the same switch: with
        // storefronts off nothing binds a market, so there is no market to narrow to even when the narrowing is willing. So this case pins a
        // property TWO independent guards provide, and no single-guard mutation can turn it red. The one that does have teeth here is
        // test_nothing_is_narrowed_before_the_migration_has_run, which that mutation turns red on its own.
        $this->assertSame(
            self::SAUDI,
            $this->titleRead(serving: 'KW'),
            'with the switch off nothing may be narrowed: a Kuwaiti request reads the platform\'s one row, which is the query this repository has always made',
        );
    }

    public function test_the_default_market_still_reads_the_unmarked_rows_that_were_written_for_it(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);

        $this->assertSame(self::SAUDI, $this->titleRead(), 'every row on this platform was written for the only storefront there has ever been, so an unmarked row is the default market\'s');
    }

    public function test_a_market_reads_its_own_row_and_never_another_markets(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);
        $this->aRowFor(market: 'KW', title: self::KUWAIT);

        $this->assertSame(self::KUWAIT, $this->titleRead(serving: 'KW'), 'the Kuwaiti shop must read the row written for Kuwait');
        $this->assertSame(self::SAUDI, $this->titleRead(serving: 'SA'), 'and the Saudi shop must not have been given Kuwait\'s');
    }

    public function test_a_market_with_no_row_of_its_own_reads_none_rather_than_the_saudi_shops(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);

        $this->assertNull(
            $this->titleRead(serving: 'KW'),
            'reading none is the decision, not an accident: giving Kuwait the Saudi shop\'s title and canonical is the inheritance the rule forbids',
        );
    }

    public function test_the_narrowing_is_not_inert_on_a_real_request_through_the_real_middleware(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);
        $this->aRowFor(market: 'KW', title: self::KUWAIT);
        $this->probeOnTheWebRouteFilesMiddleware();

        $this->get(self::PROBE)->assertOk()->assertSee(self::SAUDI);
        $this->withHeaders([ResolveStorefront::HEADER => 'KW'])->get(self::PROBE)
            ->assertOk()
            ->assertSee(self::KUWAIT)
            ->assertDontSee(self::SAUDI);
    }

    public function test_nothing_is_narrowed_before_the_migration_has_run(): void
    {
        $this->theMarketMigration()->down();
        app(StorefrontMarketRows::class)->forget();
        DB::table('robots_meta_contents')->insert(['page_name' => self::PAGE, 'meta_title' => self::SAUDI]);

        $this->assertFalse(Schema::hasColumn('robots_meta_contents', 'storefront_country'));
        $this->assertSame(self::SAUDI, $this->titleRead(serving: 'KW'), 'the code ships dormant: before its migration runs there is no column to narrow by and every market reads every row');
    }

    public function test_the_migration_refuses_to_roll_back_while_a_row_names_a_market(): void
    {
        $this->aRowFor(market: 'KW', title: self::KUWAIT);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Robots and meta rows of another storefront exist');

        $this->theMarketMigration()->down();
    }

    private function titleRead(?string $serving = null): ?string
    {
        if ($serving !== null) {
            $this->serve($serving);
        }

        return app(RobotsMetaContentRepositoryInterface::class)->getFirstWhere(params: ['page_name' => self::PAGE])?->meta_title;
    }

    /** Binds the market the way a request does, through the middleware that binds it, rather than by writing into the container by hand. */
    private function serve(string $country): void
    {
        $request = request();
        $request->headers->set(ResolveStorefront::HEADER, $country);
        app(ResolveStorefront::class)->handle($request, static fn ($request) => response('served'));
    }

    private function probeOnTheWebRouteFilesMiddleware(): void
    {
        $theWebRouteFiles = Route::getRoutes()->getByName('home')?->middleware();
        $this->assertNotNull($theWebRouteFiles, 'the home route is gone, so this is measuring the wrong route table');
        $this->assertContains('storefront', $theWebRouteFiles, 'the web route file no longer resolves a storefront, so this probe would prove nothing');

        Route::middleware($theWebRouteFiles)
            ->get(ltrim(self::PROBE, '/'), static fn (): string => (string) app(RobotsMetaContentRepositoryInterface::class)
                ->getFirstWhere(params: ['page_name' => self::PAGE])?->meta_title)
            ->name('page.meta.probe');
    }

    private function aRowFor(?string $market, string $title): void
    {
        DB::table('robots_meta_contents')->insert([
            'page_name' => self::PAGE,
            'meta_title' => $title,
            'storefront_country' => $market,
        ]);
    }

    private function theMarketMigration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function buildTheRobotsTable(): void
    {
        Schema::dropIfExists('robots_meta_contents');
        Schema::create('robots_meta_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('page_title')->nullable();
            $table->string('page_name')->nullable();
            $table->string('page_url')->nullable();
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->string('meta_image')->nullable();
            $table->string('canonicals_url')->nullable();
            $table->string('index')->nullable();
            $table->string('no_follow')->nullable();
            $table->timestamps();
        });
    }
}
