<?php

namespace Tests\Feature\Storefront;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Http\Middleware\ResolveStorefront;
use App\Services\Seo\StorefrontPageMeta;
use App\Services\Storefront\StorefrontMarketRows;
use App\Traits\CacheManagerTrait;
use FilesystemIterator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\Support\BuildsStorefrontLegalPages;
use Tests\Support\TokenStream;
use Tests\TestCase;

/**
 * A page's robots and meta row belongs to one market (A1-V2).
 *
 * The row carries one page's title, description, canonical address and indexing directives. Read by the wrong market it puts the Saudi shop's words --
 * and the Saudi shop's canonical -- on the Kuwaiti shop, where a search engine keeps them, so this is not a mistake a later fix undoes.
 *
 * **Where the narrowing had to go, and why it is not inert.** `RobotsMetaContentRepository` is called at 24 sites -- 20 reads and 4 writes -- and
 * the rule lives in that repository rather than at those sites. An earlier draft of this paragraph said that every call reaching these rows went
 * through it, and that was false: EIGHT reads of the table did not, seven of them on request-time routes where a market is bound and simply was not
 * narrowed. {@see test_no_code_reads_the_page_meta_table_outside_the_repository} is what keeps that claim honest from here on, and it fails in both
 * directions, so a read that creeps back and a registered exception somebody has since fixed are each caught. That it fires on a real request is not assumed here:
 * `ResolveStorefront` is route middleware on the web route FILE, so it runs after the whole `web` group but BEFORE any controller, and
 * {@see test_the_narrowing_is_not_inert_on_a_real_request_through_the_real_middleware} drives a probe carrying that same middleware over HTTP and asks
 * the repository from inside the request. That test exists because of the fault {@see StorefrontSeoRedirectTest} records against itself: a narrowing
 * that reads a bound context proves nothing until something on that route binds it, and every assertion there passed while the narrowing was inert on
 * every page of the live shop.
 *
 * **The fallback row, and why it needed two separate fixes.** `AppServiceProvider` reads the `default` row at BOOT into
 * `web_config['default_meta_content']`, which a page falls back to when it has no row of its own. Boot precedes every middleware, so narrowing that
 * read cannot make it the request's market -- that would be exactly the inert kind. But it had a second fault that narrowing DOES fix: `firstWhere`
 * on an unnarrowed collection returned whichever row the engine put first, so with two markets' rows present the DEFAULT market could be served
 * another market's words. So the boot read is narrowed (deterministic, the default market's) AND the market being served is dressed at render time by
 * {@see \App\Services\Seo\StorefrontPageMeta}, which is after the middleware.
 *
 * **What is NOT proven here, named rather than left to be assumed.** No test observes the dressing through a RENDERED view, and none can:
 * `AppServiceProvider:185` wraps the whole block in `if (!App::runningInConsole())`, which is true under PHPUnit, so neither
 * `View::share('web_config')` nor the `View::composer('*')` registration runs in a test -- a simulated HTTP request does not change the process's SAPI.
 * The behaviour is therefore driven through `dress()` directly, as F-13's own tests do, and the WIRING is proven structurally by
 * {@see test_both_market_dressings_are_registered_on_the_view_composer}. That structural case also closes a gap it found: F-13's composer had no test
 * at all, so `StorefrontBrand` could have been dropped from it and every test would have stayed green.
 *
 * **Why the writes are closed here and not after the admin can choose a market.** Every admin screen keys a save on `page_name` ALONE, so an
 * update whose WHERE named only the page would rewrite EVERY market's row for that page: one operator saving the words of `/offers` would
 * silently replace another market's. That is latent rather than live -- it needs two markets' rows, which needs a stamping write -- so the
 * ORDER is forced. The keying is closed first and the stamp arrives in the same change; stamping first would have built the overwrite.
 *
 * No admin screen chooses a market yet, so a panel is served the default storefront (the convention `CouponCountry` states: a panel and a
 * queue see no storefront and work in the platform's money). It therefore edits the unmarked rows IN PLACE, exactly as today, and the
 * per-market typing is the increment after this one.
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

    private const MODEL = 'RobotsMetaContent';

    private const TABLE = 'robots_meta_contents';

    /** The page names `Web\ProductListController` asks for, one per product list -- six of the eight reads that used to bypass the rule. */
    private const PRODUCT_LIST_PAGES = [
        'featured-products',
        'latest-products',
        'best-selling-products',
        'top-rated-products',
        'most-favorite-products',
        'discounted-products',
    ];

    /** The two files the rule itself lives in, which of course reach the rows directly. */
    private const WHERE_THE_RULE_LIVES = [
        'app/Repositories/RobotsMetaContentRepository.php',
        'app/Models/RobotsMetaContent.php',
    ];

    /**
     * The reads that are allowed to stay outside the repository, each with the reason it cannot move.
     *
     * One entry, and it is not a convenience: `CacheManagerTrait::cacheRobotsMetaContent()` is called while `AppServiceProvider` BOOTS,
     * which is before every middleware, so no market is bound there and narrowing it where it stands would be the inert kind -- the fault
     * {@see StorefrontSeoRedirectTest} records against itself. It caches `RobotsMetaContent::all()` under ONE table-wide key, so the row it
     * hands back is whichever market's comes first by id; that is remainder (2) on a:445's card and it needs the render-time treatment the
     * market's branding already has (F-13's `View::composer`), not a narrowing here.
     */
    /**
     * Reads of this table that cannot go through the repository.
     *
     * **It is empty, and that is the point.** It had one entry -- the boot-time read in `CacheManagerTrait` -- until that read was routed
     * through the repository too, so there is now no read of `robots_meta_contents` anywhere outside it. An empty register means the test
     * below admits no exception at all, which is a stronger claim than a register with something in it.
     *
     * @var array<string, string>
     */
    private const READS_THAT_CANNOT_GO_THROUGH_THE_REPOSITORY = [];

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

    public function test_one_markets_save_does_not_rewrite_another_markets_row(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);
        $this->aRowFor(market: 'KW', title: self::KUWAIT);
        $saudi = $this->rowOf(market: null);

        $this->saveAs('KW', ['meta_title' => 'Kuwait, rewritten']);

        $this->assertSame('Kuwait, rewritten', $this->rowOf(market: 'KW')->meta_title);
        $this->assertEquals($saudi, $this->rowOf(market: null), 'the Saudi row must come back byte for byte: a save keyed on the page alone would have rewritten it too');
    }

    public function test_a_market_with_no_row_of_its_own_is_given_one_rather_than_editing_anothers(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);

        $this->saveAs('KW', ['meta_title' => self::KUWAIT]);

        $this->assertSame(self::SAUDI, $this->rowOf(market: null)->meta_title, 'Kuwait had no row, and the one it found was not its to edit');
        $this->assertSame(self::KUWAIT, $this->rowOf(market: 'KW')?->meta_title, 'so a row of its own was written');
        $this->assertSame(2, DB::table('robots_meta_contents')->count());
    }

    public function test_the_default_market_edits_the_unmarked_row_in_place_rather_than_adding_a_second(): void
    {
        $this->aRowFor(market: null, title: self::SAUDI);

        $this->saveAs('SA', ['meta_title' => 'Riyadh, rewritten']);

        $this->assertSame(1, DB::table('robots_meta_contents')->count(), 'the row every installation already has is the default market\'s own, so a save edits it and does not leave it orphaned beside a new one');
        $this->assertSame('Riyadh, rewritten', $this->rowOf(market: null)->meta_title);
    }

    public function test_a_new_row_names_the_market_it_was_typed_for(): void
    {
        $this->serve('KW');

        app(RobotsMetaContentRepositoryInterface::class)->add(data: ['page_name' => self::PAGE, 'meta_title' => self::KUWAIT]);

        $this->assertSame('KW', $this->rowOf(market: 'KW')?->storefront_country);
    }

    public function test_a_caller_naming_the_market_itself_is_not_overruled(): void
    {
        $this->serve('KW');

        app(RobotsMetaContentRepositoryInterface::class)->add(data: ['page_name' => self::PAGE, 'meta_title' => self::SAUDI, 'storefront_country' => 'SA']);

        $this->assertSame('SA', $this->rowOf(market: 'SA')?->storefront_country, 'an explicit market outranks the one the request happens to be served from');
    }

    public function test_a_delete_cannot_reach_another_markets_row(): void
    {
        $this->aRowFor(market: 'KW', title: self::KUWAIT);
        $kuwaitiRow = (int) $this->rowOf(market: 'KW')->id;
        $this->serve('SA');

        app(RobotsMetaContentRepositoryInterface::class)->delete(params: ['id' => $kuwaitiRow]);

        $this->assertNotNull($this->rowOf(market: 'KW'), 'an id is not a licence: the Saudi panel was given Kuwait\'s row id and must not have removed it');
    }

    public function test_an_update_by_id_cannot_reach_another_markets_row(): void
    {
        $this->aRowFor(market: 'KW', title: self::KUWAIT);
        $kuwaitiRow = (string) $this->rowOf(market: 'KW')->id;
        $this->serve('SA');

        $reported = app(RobotsMetaContentRepositoryInterface::class)->update(id: $kuwaitiRow, data: ['meta_title' => 'overwritten from the Saudi panel']);

        $this->assertFalse($reported, 'and it must say it changed nothing rather than report a success it did not have');
        $this->assertSame(self::KUWAIT, $this->rowOf(market: 'KW')->meta_title);
    }

    public function test_with_storefronts_off_a_save_writes_what_it_writes_today_and_stamps_nothing(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        app(StorefrontMarketRows::class)->forget();
        $this->aRowFor(market: null, title: self::SAUDI);

        $this->saveAs('KW', ['meta_title' => 'rewritten with the switch off']);

        $this->assertSame(1, DB::table('robots_meta_contents')->count(), 'with the switch off a save is the save this platform has always made: it finds the one row and edits it');
        $this->assertSame('rewritten with the switch off', $this->rowOf(market: null)->meta_title);
        $this->assertNull($this->rowOf(market: null)->storefront_country, 'and it stamps no market, so nothing a shop serves can change');
    }

    public function test_before_the_migration_a_save_writes_no_market_column(): void
    {
        $this->theMarketMigration()->down();
        app(StorefrontMarketRows::class)->forget();
        $this->serve('KW');

        app(RobotsMetaContentRepositoryInterface::class)->add(data: ['page_name' => self::PAGE, 'meta_title' => self::KUWAIT]);

        $this->assertFalse(Schema::hasColumn('robots_meta_contents', StorefrontMarketRows::COLUMN));
        $this->assertSame(self::KUWAIT, DB::table('robots_meta_contents')->value('meta_title'), 'the code ships dormant: a stamp into a column that does not exist would have thrown');
    }

    /**
     * Each page name the product lists ask the repository for is answered per market.
     *
     * Six of the eight bypasses were in `Web\ProductListController`, one per product list, and they now ask the repository by name.
     *
     * The names are READ OUT OF THAT CONTROLLER rather than copied here, and the first assertion is the reason: a list kept in the test
     * would drive the test's own names, so a page renamed in the controller would leave this green while pinning nothing. Taking them from
     * the source means a rename either appears here or fails the comparison.
     */
    public function test_each_page_name_the_product_lists_ask_for_is_answered_per_market(): void
    {
        $this->assertSame(
            self::PRODUCT_LIST_PAGES,
            $this->pageNamesTheProductListsAskFor(),
            'the product lists ask for different pages than this test pins, so the per-market assertions below would be about nothing',
        );

        foreach (self::PRODUCT_LIST_PAGES as $page) {
            DB::table('robots_meta_contents')->insert([
                ['page_name' => $page, 'meta_title' => 'SA ' . $page, StorefrontMarketRows::COLUMN => null],
                ['page_name' => $page, 'meta_title' => 'KW ' . $page, StorefrontMarketRows::COLUMN => 'KW'],
            ]);
        }

        foreach (self::PRODUCT_LIST_PAGES as $page) {
            $this->assertSame('KW ' . $page, $this->titleOf($page, serving: 'KW'), "the Kuwaiti {$page} page must read Kuwait's row");
            $this->assertSame('SA ' . $page, $this->titleOf($page, serving: 'SA'), "and the Saudi {$page} page must not have been given Kuwait's");
        }
    }

    /**
     * No code reads this table outside the repository (the guard, not the proof).
     *
     * **What this does and does not establish, because the division matters.** That the repository narrows is proved by the cases above,
     * one of them over a real HTTP request. What no behavioural test can say is whether a NEW read bypasses the repository altogether --
     * and eight did, which is how this guard came to exist: `Web\ProductListController` (6), `Web\HomeController` (1) and the boot cache.
     * The first seven ran with a market bound, on customer-facing pages, and were simply not narrowed. So the two together are the claim:
     * the repository narrows, and nothing reads around it.
     *
     * It reads TEXT, through {@see TokenStream}, which is deliberate twice over. Comments and docblocks are not tokens there, so prose
     * that names the model is not reported -- the fault the product-read scan records against itself, where `ProductSearchIndexer`'s
     * docblock made it cry wolf. And the rule is kept NARROW: a query started on the model, not the table's name as a literal. The literal
     * appears three times in code that reads no row at all (a cache-type comparison in `Utils\settings`, a table-to-column map in
     * `OutboundAudit`, a restore list in `RestoreSection`), so scanning for it would raise three false alarms, and broadening a scan is
     * how a scan starts crying wolf. `DB::table('robots_meta_contents')` IS read, because it is a real way to reach the rows -- but only
     * where the name sits inside a `table(` call, which is the difference between a query and a word.
     *
     * What it cannot see: a read reached through a variable holding the model, and raw SQL in a string. Neither occurs here.
     */
    // ---- the fallback row: deterministic at boot, the market's own at render time ------------------------------

    public function test_the_boot_read_takes_the_default_markets_row_and_not_whichever_the_engine_returned_first(): void
    {
        // Kuwait's row is written FIRST, so it is the one an unnarrowed `firstWhere('page_name', 'default')` meets first.
        $this->aFallbackRowFor(market: 'KW', title: self::KUWAIT);
        $this->aFallbackRowFor(market: null, title: self::SAUDI);

        $this->assertSame(
            self::SAUDI,
            $this->theRowBootBakesIn()?->meta_title,
            'the row shared with every view at boot must be the DEFAULT market\'s deterministically. Unnarrowed, it was whichever row the '
            . 'engine happened to return first, so the platform could show another market\'s words',
        );
    }

    public function test_the_boot_read_is_what_it_always_was_before_the_migration_has_run(): void
    {
        $this->theMarketMigration()->down();
        app(StorefrontMarketRows::class)->forget();
        $this->aFallbackRowForWithoutTheColumn(title: self::SAUDI);

        $this->assertSame(self::SAUDI, $this->theRowBootBakesIn()?->meta_title, 'the code ships dormant: with no column there is nothing to narrow by');
    }

    public function test_a_market_with_its_own_fallback_row_is_dressed_in_it(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $this->aFallbackRowFor(market: 'KW', title: self::KUWAIT);
        $bakedAtBoot = $this->theRowBootBakesIn();
        $this->serve('KW');

        $this->assertSame(self::KUWAIT, $this->theDressedFallbackTitle($bakedAtBoot), 'the market being served has words of its own and must be given them when the view renders');
    }

    public function test_a_market_with_no_fallback_row_of_its_own_keeps_the_platforms(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $bakedAtBoot = $this->theRowBootBakesIn();
        $this->serve('KW');

        $this->assertSame(self::SAUDI, $this->theDressedFallbackTitle($bakedAtBoot), 'a market that has not been given its own words shows the platform\'s, which is the intended fallback and not a gap');
    }

    public function test_the_default_market_is_left_alone_because_boot_already_read_its_row(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $this->serve('SA');

        $this->assertFalse(
            app(StorefrontPageMeta::class)->overridesAnything(),
            'the row boot baked in IS the default market\'s, so dressing it would be the same read twice. The reason differs from '
            . 'StorefrontBrand\'s, where the global settings ARE the default market\'s brand',
        );
    }

    public function test_a_panel_sees_no_storefront_and_keeps_the_platforms_head(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $this->aFallbackRowFor(market: 'KW', title: self::KUWAIT);

        $this->assertSame(self::SAUDI, $this->theDressedFallbackTitle($this->theRowBootBakesIn()), 'nothing binds a storefront in a panel or a queue, so they keep the platform\'s own head');
    }

    public function test_with_storefronts_off_nothing_is_dressed(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $this->aFallbackRowFor(market: 'KW', title: self::KUWAIT);
        config(['gcc.storefronts.enabled' => false]);
        app(StorefrontMarketRows::class)->forget();
        app(StorefrontPageMeta::class)->flush();

        $config = ['default_meta_content' => 'untouched'];
        $this->assertSame($config, app(StorefrontPageMeta::class)->dress(webConfig: $config), 'the switch is off, so the array comes back exactly as it went in');
    }

    public function test_a_market_with_no_row_is_remembered_so_a_page_of_many_views_asks_once(): void
    {
        $this->aFallbackRowFor(market: null, title: self::SAUDI);
        $this->serve('KW');
        $pageMeta = app(StorefrontPageMeta::class);
        $pageMeta->flush();

        DB::enableQueryLog();
        DB::flushQueryLog();

        for ($view = 0; $view < 20; $view++) {
            $pageMeta->dress(webConfig: []);
        }
        // A schema lookup names the table too (`pragma_table_info('robots_meta_contents')`), so counting every query that MENTIONS it
        // counted four. Only a SELECT from it is this class asking for the row.
        $asked = count(array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => preg_match('/^select .* from ["`\[]?' . self::TABLE . '/i', $query['query']) === 1,
        ));
        DB::disableQueryLog();

        $this->assertSame(
            1,
            $asked,
            'a market with NO row of its own must be remembered as having none. `??=` treats null as nothing cached, so a page rendering a '
            . 'layout and its partials would ask twenty times for the same absent row',
        );
    }

    public function test_both_market_dressings_are_registered_on_the_view_composer(): void
    {
        $applied = $this->whatTheViewComposerDresses();

        $this->assertSame(
            ['StorefrontBrand', 'StorefrontPageMeta'],
            $applied,
            "both dressings must be ON the composer, because neither can correct \$web_config any other way: the array is built and shared at "
            . "boot, before the storefront middleware. This case exists because F-13's composer had NO test -- StorefrontBrand could have been "
            . 'dropped from it and the whole suite would have stayed green',
        );
    }

    /**
     * The classes whose `dress()` the `View::composer('*')` registration actually APPLIES, read from `AppServiceProvider`'s tokens.
     *
     * It asks for two things per class, not one, and the second was added because a mutation proved the first was not enough: dropping
     * `$pageMeta->dress(...)` from the registration while leaving `$pageMeta = app(StorefrontPageMeta::class)` in place reddened NOTHING.
     * So a class counts only when it is resolved into a variable inside the registration AND `dress()` is called on that variable.
     *
     * @return list<string>
     */
    private function whatTheViewComposerDresses(): array
    {
        $file = 'app/Providers/AppServiceProvider.php';
        $stream = TokenStream::of(code: (string) file_get_contents(base_path($file)), file: $file);
        $types = ['StorefrontBrand', 'StorefrontPageMeta'];
        $dressed = [];

        foreach ($stream->tokens as $index => $token) {
            $isTheRegistration = $token['text'] === 'composer'
                && $stream->id($index - 1) === T_DOUBLE_COLON
                && $stream->isNameOf(index: $index - 2, types: ['View'])
                && $stream->text($index + 1) === '('
                && $stream->id($index + 2) === T_CONSTANT_ENCAPSED_STRING
                && trim((string) $stream->text($index + 2), '\'"') === '*';

            if (!$isTheRegistration) {
                continue;
            }

            $close = $stream->closingParenthesis($index + 1);
            $heldIn = [];

            for ($inside = $index + 1; $inside < $close; $inside++) {
                foreach ($types as $type) {
                    $resolvedIntoAVariable = $stream->isContainerCall(index: $inside, types: [$type])
                        && $stream->text($inside - 1) === '='
                        && $stream->id($inside - 2) === T_VARIABLE;

                    if ($resolvedIntoAVariable) {
                        $heldIn[(string) $stream->text($inside - 2)] = $type;
                    }
                }
            }

            for ($inside = $index + 1; $inside < $close; $inside++) {
                $isADressCall = $stream->id($inside) === T_VARIABLE
                    && isset($heldIn[(string) $stream->text($inside)])
                    && $stream->isArrow($inside + 1)
                    && $stream->text($inside + 2) === 'dress'
                    && $stream->text($inside + 3) === '(';

                if ($isADressCall && !in_array($heldIn[(string) $stream->text($inside)], $dressed, true)) {
                    $dressed[] = $heldIn[(string) $stream->text($inside)];
                }
            }
        }

        sort($dressed);

        return $dressed;
    }

    /** What `AppServiceProvider` bakes into `web_config['default_meta_content']` at boot, read through the trait that reads it. */
    private function theRowBootBakesIn(): ?object
    {
        Cache::forget(CACHE_ROBOTS_META_CONTENT_TABLE);

        return (new class { use CacheManagerTrait; })->cacheRobotsMetaContent(page: StorefrontPageMeta::FALLBACK_PAGE);
    }

    /**
     * The title a view would actually render, given the row boot baked in.
     *
     * The baked row is passed IN rather than read here, and that is not a convenience. Boot reads it with nothing bound, which is why it is
     * the default market's; reading it after the middleware has bound a market would narrow it to THAT market and model a sequence the
     * application never performs. An earlier version of this helper did exactly that and returned null for a market with no row of its own.
     */
    private function theDressedFallbackTitle(?object $bakedAtBoot): ?string
    {
        app(StorefrontPageMeta::class)->flush();
        $dressed = app(StorefrontPageMeta::class)->dress(webConfig: ['default_meta_content' => $bakedAtBoot]);

        return $dressed['default_meta_content']?->meta_title;
    }

    private function aFallbackRowFor(?string $market, string $title): void
    {
        DB::table(self::TABLE)->insert([
            'page_name' => StorefrontPageMeta::FALLBACK_PAGE,
            'meta_title' => $title,
            StorefrontMarketRows::COLUMN => $market,
        ]);
    }

    private function aFallbackRowForWithoutTheColumn(string $title): void
    {
        DB::table(self::TABLE)->insert(['page_name' => StorefrontPageMeta::FALLBACK_PAGE, 'meta_title' => $title]);
    }

    public function test_no_code_reads_the_page_meta_table_outside_the_repository(): void
    {
        $found = $this->filesThatReadTheTableDirectly();

        $this->assertSame(
            array_keys(self::READS_THAT_CANNOT_GO_THROUGH_THE_REPOSITORY),
            array_keys($found),
            "every read of robots_meta_contents belongs in RobotsMetaContentRepository, where the market narrowing is.\n"
            . "Unregistered reads found: " . implode(', ', array_diff(array_keys($found), array_keys(self::READS_THAT_CANNOT_GO_THROUGH_THE_REPOSITORY)))
            . "\nRegistered reads that have gone: " . implode(', ', array_diff(array_keys(self::READS_THAT_CANNOT_GO_THROUGH_THE_REPOSITORY), array_keys($found)))
            . "\n(a register that still names a read somebody has since fixed is a register nobody can trust, so both directions fail)",
        );
    }

    /**
     * Every file of the application that starts a query on the page-meta model, keyed by path.
     *
     * @return array<string, string> path => how it reaches the rows
     */
    private function filesThatReadTheTableDirectly(): array
    {
        $found = [];

        foreach ($this->phpFilesOfTheApplication() as $path) {
            if (in_array($path, self::WHERE_THE_RULE_LIVES, true)) {
                continue;
            }

            $stream = TokenStream::of(code: (string) file_get_contents(base_path($path)), file: $path);

            foreach (array_keys($stream->tokens) as $index) {
                $reach = $this->howItReachesTheRows($stream, $index);

                if ($reach !== null) {
                    $found[$path] = $reach;
                    break;
                }
            }
        }

        ksort($found);

        return $found;
    }

    private function howItReachesTheRows(TokenStream $stream, int $index): ?string
    {
        // `RobotsMetaContent::class` is a NAME, not a query, so the token after the `::` decides.
        if ($stream->isStaticReferenceTo(index: $index, types: [self::MODEL]) && $stream->id($index + 2) !== T_CLASS) {
            return 'a query started on the model';
        }

        if ($stream->isContainerCall(index: $index, types: [self::MODEL])) {
            return 'the model resolved from the container';
        }

        $namesTheTable = $stream->id($index) === T_CONSTANT_ENCAPSED_STRING && trim((string) $stream->text($index), '\'"') === self::TABLE;

        return $namesTheTable && $stream->text($index - 1) === '(' && $stream->text($index - 2) === 'table'
            ? 'the table named in a table() call'
            : null;
    }

    /** @return list<string> paths relative to the project root */
    private function phpFilesOfTheApplication(): array
    {
        $paths = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($tree), FilesystemIterator::SKIP_DOTS));

            foreach ($directory as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $paths[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }

        return $paths;
    }

    /**
     * The pages `Web\ProductListController` asks the repository for, read out of its source in the order it asks.
     *
     * Through {@see TokenStream}, so a `page_name` inside a comment is not one of them, and only a literal that is the VALUE of a
     * `page_name` key counts -- the shape every one of those six reads has.
     *
     * @return list<string>
     */
    private function pageNamesTheProductListsAskFor(): array
    {
        $file = 'app/Http/Controllers/Web/ProductListController.php';
        $stream = TokenStream::of(code: (string) file_get_contents(base_path($file)), file: $file);
        $names = [];

        foreach (array_keys($stream->tokens) as $index) {
            $isTheKey = $stream->id($index) === T_CONSTANT_ENCAPSED_STRING && trim((string) $stream->text($index), '\'"') === 'page_name';

            if ($isTheKey && $stream->id($index + 1) === T_DOUBLE_ARROW && $stream->id($index + 2) === T_CONSTANT_ENCAPSED_STRING) {
                $names[] = trim((string) $stream->text($index + 2), '\'"');
            }
        }

        return $names;
    }

    private function titleOf(string $page, string $serving): ?string
    {
        $this->serve($serving);

        return app(RobotsMetaContentRepositoryInterface::class)->getFirstWhere(params: ['page_name' => $page])?->meta_title;
    }

    /** A save through the path the admin screens use: keyed on the page name ALONE, which is exactly what must not cross a market. */
    private function saveAs(string $market, array $data): void
    {
        $this->serve($market);

        app(RobotsMetaContentRepositoryInterface::class)->updateOrInsert(params: ['page_name' => self::PAGE], data: $data);
    }

    private function rowOf(?string $market): ?object
    {
        $rows = DB::table('robots_meta_contents')->where('page_name', self::PAGE);

        return ($market === null ? $rows->whereNull(StorefrontMarketRows::COLUMN) : $rows->where(StorefrontMarketRows::COLUMN, $market))->first();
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
