<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Admin\Settings\SiteMapController;
use App\Jobs\WritePlatformSitemap;
use App\Services\Seo\PlatformSitemap;
use App\Services\Seo\StorefrontRobotsFile;
use ArrayObject;
use App\Http\Middleware\ServeStorefrontPathPrefix;
use App\Models\Redirect;
use App\Models\User;
use App\Services\Seo\StorefrontPageMeta;
use App\Services\Storefront\StorefrontMarketRows;
use App\Traits\EmailTemplateTrait;
use CreateAddFundBonusCategoriesTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Crawler\Crawler;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapGenerator;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsSeoRedirectRules;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\GivesTheRootItsFilesBack;
use Tests\Support\OpensRealWebsitePages;
use Tests\Support\RemovesFilesItCreated;
use Tests\TestCase;

/**
 * b:404: old Saudi URLs resolve to the chosen canonical form (301 or stay) with redirect rules per storefront.
 *
 * The chosen form is STAY (docs/gcc/OWNER_DECISIONS_AR.md, D2): the Saudi shop keeps the addresses it has always had, `/sa` is served as well and
 * says that the bare address is the page's own, and every other market has its pages under a path of its own and says so. Two things have to hold
 * for that to be one platform and not three. An address that exists in a hundred thousand links must answer where it is, with no redirect in front
 * of it; and a page served under a market's path must name its own address, because the address is all a search engine has to tell the six shops
 * apart: a Kuwaiti page that names another address asks to be left out of the index.
 *
 * Every page here is opened over HTTP through the real route table, the real middleware and the real controllers, and rendered whole in the
 * platform's own shell ({@see OpensRealWebsitePages}). That is not thoroughness for its own sake: the canonical link is written by the shell's
 * partial, after whatever the page pushed, so neither a partial rendered alone nor a stand-in shell can say how many a page ends up with; and a list
 * page adds words to its own request while it is being built, which only the real controller shows.
 */
class AnOldSaudiAddressStaysAndAMarketsPageNamesItsOwnTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsLedgerTables;
    use BuildsSeoRedirectRules;
    use BuildsStorefrontLegalDocuments;
    use OpensRealWebsitePages;
    use RemovesFilesItCreated;
    use GivesTheRootItsFilesBack;

    private const HOST = 'https://lavkoo.test';

    private const CATEGORY_ID = 10;

    /** A list shows twenty products, so this many Kuwaiti ones fill a second page. */
    private const PRODUCTS_OF_TWO_PAGES = 21;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => self::HOST,
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.paths.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);
        $this->app['url']->forceRootUrl(self::HOST);
        $this->app['url']->forceScheme('https');

        $this->rememberTheFilesOfTheRoot();
        $this->buildTheWebsite();
        $this->buildTheRedirectTable();
        $this->buildStorefrontLegalDocumentsTable();
        $this->publishRequiredLegalDocuments('KW');
        $this->publishRequiredLegalDocuments('AE');
        $this->approveNoTaxFor('KW', 'AE');
        $this->fillTheShops();
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->removeTheFilesItCreated(folders: [storage_path('app/public/sitemap')]);
        $this->giveTheRootItsFilesBack();
        $this->dropTheWebsite();
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('storefront_legal_documents');
        Cache::flush();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> an address the Saudi shop has always answered at, and the same page of the Kuwaiti shop */
    public static function pages(): array
    {
        return [
            'the home page' => ['/', '/'],
            'a product' => ['/product/saudi-lamp', '/product/kuwaiti-lamp'],
            'a category' => ['/category/lamps', '/category/lamps'],
            'a brand' => ['/brand/care', '/brand/care'],
            'a blog post' => ['/blog/first-post', '/blog/first-post'],
            'a page of the business' => ['/business-page/about-us', '/business-page/about-us'],
            'the product list' => ['/products', '/products'],
        ];
    }

    #[DataProvider('pages')]
    public function test_an_old_saudi_address_answers_where_it_is_and_its_sa_twin_names_it(string $saudiPage, string $kuwaitiPage): void
    {
        $old = $this->theOpened($saudiPage);
        $twin = $this->theOpened('/sa' . rtrim($saudiPage, '/'));

        $this->assertSame([], $this->marketsNamedInTheLinksOf($old), 'a link of an old Saudi page leads into a market path');
        $this->assertContains($this->canonicalsOf($old), [[], [self::HOST . $saudiPage]], 'an old Saudi page names another address as its own');
        $this->assertSame([self::HOST . rtrim($saudiPage, '/')], $this->canonicalsOf($twin), 'the /sa twin does not name the bare address, once');
        $this->assertSame(['sa'], $this->marketsNamedInTheLinksOf($twin), 'a visitor who entered at /sa was led out of it');
    }

    #[DataProvider('pages')]
    public function test_a_page_of_another_market_names_its_own_address_and_nothing_else(string $saudiPage, string $kuwaitiPage): void
    {
        $address = '/kw' . rtrim($kuwaitiPage, '/');
        $page = $this->theOpened($address);

        $this->assertSame([self::HOST . $address], $this->canonicalsOf($page));
        $this->assertSame(['kw'], $this->marketsNamedInTheLinksOf($page), 'a link of a Kuwaiti page leads into another market');
        $this->assertStringNotContainsString('/kw/kw', $page->getContent());
        $this->assertStringNotContainsString('/kw/sa', $page->getContent());
        $this->assertStringNotContainsString('/kw/ae', $page->getContent());
    }

    /**
     * The whole set, and not one of them: a product belongs to one market, so its page has an alternate in each language of the shop at that
     * market's own address and none in a market that does not sell it. The tag is the code the shop files the language under, as it has always
     * been on a page one market carries.
     */
    public function test_the_alternates_of_a_product_are_its_own_address_in_every_language(): void
    {
        $everyLanguageOf = static fn (string $address): array => [
            'en' => self::HOST . $address . '',
            'sa' => self::HOST . $address . '?language=sa',
            'x-default' => self::HOST . $address . '',
        ];

        $this->assertEqualsCanonicalizing($everyLanguageOf('/product/saudi-lamp'), $this->alternatesOf($this->theOpened('/product/saudi-lamp')));
        $this->assertSame(
            $this->alternatesOf($this->theOpened('/product/saudi-lamp')),
            $this->alternatesOf($this->theOpened('/sa/product/saudi-lamp')),
            'one page has two sets of alternates',
        );
        $this->assertEqualsCanonicalizing($everyLanguageOf('/kw/product/kuwaiti-lamp'), $this->alternatesOf($this->theOpened('/kw/product/kuwaiti-lamp')));
    }

    /**
     * The path belongs to the SHOP and not to its country: a second shop in Saudi Arabia has pages of its own beside the Saudi ones, so they are not the bare
     * address's twin, as the pages under `/sa` are, the word its path begins with is no market's, and a redirect written for the Saudi shop moves none of them.
     */
    public function test_a_second_shop_in_saudi_arabia_names_its_own_address_and_not_the_saudi_shops(): void
    {
        config(['gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA']]);
        $this->aProductOf(market: 'XA', id: 90, name: 'Outlet lamp', slug: 'outlet-lamp');
        $this->aRuleOf(market: 'SA', from: '/brands', to: '/blog/first-post');
        Cache::forget(Redirect::ACTIVE_CACHE_KEY);

        foreach (['/sa-outlet/contacts', '/sa-outlet/product/outlet-lamp', '/sa-outlet/brands'] as $address) {
            $page = $this->theOpened($address);

            $this->assertSame([self::HOST . $address], $this->canonicalsOf($page));
            $this->assertStringContainsString('href="' . self::HOST . '/sa-outlet/', $page->getContent(), 'its links stay in the shop');
            $this->assertSame([], $this->marketsNamedInTheLinksOf($page), 'and lead into no other');
        }

        $this->get('/product/outlet-lamp')->assertNotFound();
        $this->assertSame([self::HOST . '/contacts'], $this->canonicalsOf($this->theOpened('/sa/contacts')), 'and the Saudi shop is where it was');
    }

    /** Both directions, because a rule that reaches one market too many is as wrong as one that reaches none, and a 301 is remembered. */
    public function test_a_redirect_rule_of_one_market_redirects_in_that_market_alone(): void
    {
        $this->aRuleOf(market: 'KW', from: '/category/lamps', to: '/brand/care');
        $this->aRuleOf(market: 'SA', from: '/business-page/about-us', to: '/blog/first-post');
        Cache::forget(Redirect::ACTIVE_CACHE_KEY);

        $this->get('/kw/category/lamps')->assertStatus(301)->assertRedirect(self::HOST . '/kw/brand/care');
        foreach (['/category/lamps', '/sa/category/lamps', '/ae/category/lamps'] as $address) {
            $this->theOpened($address);
        }

        $this->get('/business-page/about-us')->assertStatus(301)->assertRedirect(self::HOST . '/blog/first-post');
        $this->get('/sa/business-page/about-us')->assertStatus(301)->assertRedirect(self::HOST . '/sa/blog/first-post');
        $this->theOpened('/kw/business-page/about-us');
    }

    /**
     * The second page of a list is a page of the market whose list it is: the link to it stays there, and it is its own canonical, with the page in
     * it and without the words that only say who sent the visitor and which market they are in.
     */
    public function test_the_second_page_of_a_list_is_a_page_of_the_same_market(): void
    {
        $this->assertStringContainsString(self::HOST . '/kw/products?', $this->linkToTheSecondPageOf($this->theOpened('/kw/products')));

        $second = $this->theOpened('/kw/products?page=2&storefront=KW&utm_source=newsletter&gclid=abc');

        $this->assertSame([self::HOST . '/kw/products?page=2'], $this->canonicalsOf($second));
        $this->assertSame([self::HOST . '/products?page=2'], $this->canonicalsOf($this->theOpened('/sa/products?page=2')));
    }

    public function test_a_visitor_who_changes_the_language_stays_on_the_page_of_their_market(): void
    {
        $this->postJson('/kw/change-language', ['language_code' => 'sa'])->assertOk();
        $page = $this->theOpened('/kw/contacts');

        $this->assertStringContainsString('dir="rtl"', $page->getContent());
        $this->assertSame([self::HOST . '/kw/contacts'], $this->canonicalsOf($page));
    }

    /** What a visitor shares is the address of the page they are on, and the market chooser is sent from the page they are on as well. */
    public function test_a_shared_link_and_the_market_chooser_name_each_market_once(): void
    {
        preg_match_all('/data-action="([^"]*)"\s+data-social-media-name/', $this->theOpened('/kw/product/kuwaiti-lamp')->getContent(), $shared);
        $this->assertSame([self::HOST . '/kw/product/kuwaiti-lamp'], array_values(array_unique($shared[1])));

        foreach (['AE' => '/ae/contacts', 'KW' => '/kw/contacts', 'SA' => '/contacts'] as $market => $samePage) {
            $this->post('/kw/storefront', ['storefront' => $market], ['HTTP_REFERER' => self::HOST . '/kw/contacts'])
                ->assertRedirect(self::HOST . $samePage);
        }
    }

    /**
     * A sitemap names several markets at once, so it is where one market's address could be put in front of another's. The panel answers under a
     * market's path as every route does, and the files it writes there are the ones it writes anywhere: the platform's file holds the bare Saudi
     * addresses, and each other market's file its own, with the home page of every market beside each other as alternates.
     */
    public function test_the_sitemaps_hold_each_page_at_its_own_address_wherever_the_panel_is_open(): void
    {
        [$platform, $kuwaiti] = $this->sitemapsWrittenAt('/kw/admin/seo-settings/sitemap');

        $this->assertContains(self::HOST . '/product/saudi-lamp', $this->locationsIn($platform));
        $this->assertSame([], preg_grep('~^' . preg_quote(self::HOST) . '/(sa|ae|kw)(/|$)~', $this->locationsIn($platform)), 'the Saudi file names a market path');

        $this->assertContains(self::HOST . '/kw/product/kuwaiti-lamp', $this->locationsIn($kuwaiti));
        $this->assertSame([], preg_grep('~^' . preg_quote(self::HOST) . '/kw(/product/kuwaiti-lamp[0-9-]*)?$~', $this->locationsIn($kuwaiti), PREG_GREP_INVERT));

        preg_match_all('/hreflang="([^"]*)" href="([^"]*)"/', (string) strstr($kuwaiti, '</url>', before_needle: true), $homePages);
        $this->assertEqualsCanonicalizing(
            [
                'en-SA' => self::HOST . '/', 'ar-SA' => self::HOST . '/?language=sa',
                'en-AE' => self::HOST . '/ae', 'ar-AE' => self::HOST . '/ae?language=sa',
                'en-KW' => self::HOST . '/kw', 'ar-KW' => self::HOST . '/kw?language=sa',
                'x-default' => self::HOST . '/',
            ],
            array_combine($homePages[1], $homePages[2]),
        );
    }

    public function test_the_shop_is_walked_once_for_a_sitemap_and_nobody_but_the_owner_of_the_file_may_write_it(): void
    {
        $walks = new ArrayObject();
        $this->walkNoPage(walks: $walks);
        // A shop whose map was never written has no such file yet, and has none again when this is over.
        $paths = [public_path('sitemap.xml'), base_path('sitemap.xml'), StorefrontRobotsFile::path()];
        $unwritten = array_values(array_filter($paths, static fn (string $path): bool => !is_file($path)));
        array_map('touch', $unwritten);
        $published = array_map(static fn (string $path): array => [$path, (string) file_get_contents($path), fileperms($path)], $paths);
        array_map(static fn (array $file): bool => chmod($file[0], 0777), $published);

        try {
            $this->trackingTheFilesStoredBelow(folder: storage_path('app/public/sitemap'), work: fn (): string => app(PlatformSitemap::class)->write(isPublished: true));
            $kept = array_values(preg_grep('/-(ae|kw)\.xml$/', $this->created, PREG_GREP_INVERT));

            $this->assertCount(1, $walks);
            $this->assertContains(self::HOST . '/product/saudi-lamp', $this->locationsIn((string) file_get_contents(public_path('sitemap.xml'))));
            foreach ([public_path('sitemap.xml'), base_path('sitemap.xml'), StorefrontRobotsFile::path(), ...$kept] as $path) {
                clearstatcache();
                $this->assertSame('0644', substr(sprintf('%o', fileperms($path)), -4), $path);
            }
            $this->assertFileEquals($kept[0], public_path('sitemap.xml'));
            $this->assertFileEquals($kept[0], base_path('sitemap.xml'));
        } finally {
            foreach ($published as [$path, $content, $mode]) {
                file_put_contents($path, $content);
                chmod($path, $mode & 07777);
            }
            array_map('unlink', $unwritten);
            array_map('unlink', glob(public_path('sitemap-*-*.xml')) ?: []);
        }
    }

    public function test_a_worker_writes_the_addresses_of_the_shop_the_button_was_pressed_in(): void
    {
        $this->walkNoPage(walks: new ArrayObject());
        $job = unserialize(serialize(new WritePlatformSitemap(isPublished: false)));
        $this->app['url']->forceRootUrl('http://a-worker.test');

        $this->trackingTheFilesStoredBelow(folder: storage_path('app/public/sitemap'), work: fn () => $job->handle(app(PlatformSitemap::class)));

        $written = implode('', array_map(file_get_contents(...), $this->created));
        $this->assertStringContainsString(self::HOST . '/product/saudi-lamp', $written);
        $this->assertStringNotContainsString('a-worker.test', $written);
    }

    public function test_the_sitemap_names_an_article_by_the_address_it_is_read_at(): void
    {
        DB::table('blogs')->insert(['id' => 41, 'readable_id' => 41, 'title' => 'Skin in winter', 'description' => '', 'slug' => 'skin-in-winter', 'status' => 1, 'is_published' => 1, 'publish_date' => now()->subDay()]);

        [$platform] = $this->sitemapsWrittenAt('/admin/seo-settings/sitemap');

        $this->assertContains(self::HOST . '/blog/skin-in-winter', $this->locationsIn($platform));
        $this->assertNotContains(self::HOST . '/blog/41', $this->locationsIn($platform));
    }

    public function test_the_address_in_an_email_written_from_a_markets_page_is_that_markets_own(): void
    {
        Route::middleware(['web', 'storefront'])->get('/__address-in-an-email', static fn (): string => (new class () {
            use EmailTemplateTrait;

            public function address(): string
            {
                return $this->brandOfThisMessage()['{websiteUrl}'];
            }
        })->address());

        $this->assertSame(self::HOST . '/kw', $this->get('/kw/__address-in-an-email')->assertOk()->getContent());
        $this->assertSame(self::HOST, $this->get('/sa/__address-in-an-email')->assertOk()->getContent());
        $this->assertSame(self::HOST, $this->get('/__address-in-an-email')->assertOk()->getContent());
    }

    /** A payment into the wallet comes back to the page it was started on, so that page has to be named as the market's own. */
    public function test_a_payment_into_the_wallet_comes_back_to_the_wallet_of_the_market_it_was_started_in(): void
    {
        $this->openTheWallet();
        $this->actingAs((new User())->forceFill(['id' => 1, 'name' => 'Sara', 'f_name' => 'Sara', 'l_name' => 'Alharbi', 'phone' => '+96555123456', 'wallet_balance' => 5, 'is_active' => 1]), 'customer');

        foreach (['/kw/wallet', '/wallet'] as $address) {
            preg_match('/value="([^"]*)"\s+name="external_redirect_link"/', $this->theOpened($address)->getContent(), $comesBackTo);

            $this->assertSame(self::HOST . $address, $comesBackTo[1] ?? null);
        }
    }

    /**
     * An operator can type the canonical of a page. The words are kept, in the market the page is served in and one to a page. The row every page
     * without one of its own falls back to is the home page's, so the address typed there is the home page's and no other page's.
     */
    public function test_a_canonical_an_operator_typed_is_kept_in_the_market_that_serves_the_page(): void
    {
        $typed = fn (string $page, ?string $market, string $address): array => [
            'page_name' => $page, StorefrontMarketRows::COLUMN => $market, 'canonicals_url' => self::HOST . $address,
        ];
        DB::table('robots_meta_contents')->insert([
            $typed('contacts', null, '/business-page/about-us'),
            $typed('contacts', 'KW', '/business-page/about-us'),
            $typed(StorefrontPageMeta::FALLBACK_PAGE, 'KW', '/blog'),
        ]);

        $this->assertSame([self::HOST . '/business-page/about-us'], $this->canonicalsOf($this->theOpened('/contacts')));
        $this->assertSame([self::HOST . '/business-page/about-us'], $this->canonicalsOf($this->theOpened('/sa/contacts')));
        $this->assertSame([self::HOST . '/kw/business-page/about-us'], $this->canonicalsOf($this->theOpened('/kw/contacts')));
        $this->assertSame([self::HOST . '/kw/blog'], $this->canonicalsOf($this->theOpened('/kw')));
        $this->assertSame([self::HOST . '/kw/brands'], $this->canonicalsOf($this->theOpened('/kw/brands')));
    }

    /** The switch ships off, and off is today: the old addresses answer, nothing answers beside them, and no page is told anything new about itself. */
    public function test_while_the_paths_are_off_the_old_addresses_answer_and_no_market_has_one(): void
    {
        config(['gcc.storefronts.paths.enabled' => false]);

        $this->assertSame([], $this->canonicalsOf($this->theOpened('/contacts')));
        $this->assertSame([self::HOST . '/product/saudi-lamp'], $this->canonicalsOf($this->theOpened('/product/saudi-lamp')));
        $this->get('/sa/contacts')->assertNotFound();
        $this->get('/kw/contacts')->assertNotFound();
    }

    /** The page at an address, which has to be answered there: an old address with a redirect in front of it is not one that stayed. */
    private function theOpened(string $address): TestResponse
    {
        $page = $this->get($address);

        $this->assertFalse($page->isRedirect(), "{$address} answered with a redirect to " . $page->headers->get('Location'));
        $page->assertOk();

        return $page;
    }

    /** @return list<string> */
    private function canonicalsOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="canonical"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** @return array<string, string> language tag => address, in the order the page gives them */
    private function alternatesOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="alternate"\s+hreflang="([^"]*)"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_combine($found[1], array_map(html_entity_decode(...), $found[2]));
    }

    /** @return list<string> the market segments the links of a page lead into, each once */
    private function marketsNamedInTheLinksOf(TestResponse $page): array
    {
        preg_match_all('~(?:href|action|data-url|data-action)="' . preg_quote(self::HOST) . '/(sa|ae|kw|qa|bh|om)(?=[/"?])~', $page->getContent(), $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * The files the panel's own action writes in a request at this address, without the visit to every page of the site it also makes: what the
     * crawler finds is the links of the pages, and those are read above.
     *
     * @return array{0: string, 1: string} the platform's sitemap and Kuwait's
     */
    private function sitemapsWrittenAt(string $address): array
    {
        $this->walkNoPage(walks: new ArrayObject());
        Artisan::shouldReceive('call')->with('file:permission');

        $directory = storage_path('app/public/sitemap');
        $this->trackingTheFilesStoredBelow(folder: $directory, work: fn () => app(ServeStorefrontPathPrefix::class)->handle(
            Request::create(self::HOST . $address),
            static fn (): Response => response(app(SiteMapController::class)->processGenerateAndDownload(action: 'generate')),
        ));
        $written = $this->created;
        $kuwaiti = array_values(preg_grep('/-kw\.xml$/', $written));
        $platform = array_values(preg_grep('/-(ae|kw)\.xml$/', $written, PREG_GREP_INVERT));

        $this->assertCount(1, $platform);
        $this->assertCount(1, $kuwaiti);

        return [(string) file_get_contents($platform[0]), (string) file_get_contents($kuwaiti[0])];
    }

    /** @param ArrayObject<int, true> $walks one entry for each time the pages of the shop would have been walked */
    private function walkNoPage(ArrayObject $walks): void
    {
        $this->app->bind(SitemapGenerator::class, static fn (): SitemapGenerator => new class (Crawler::create(), $walks) extends SitemapGenerator {
            public function __construct(Crawler $crawler, private readonly ArrayObject $walks)
            {
                parent::__construct($crawler);
            }

            public function getSitemap(): Sitemap
            {
                $this->walks->append(true);

                return $this->sitemaps->first();
            }
        });
    }

    /** @return list<string> */
    private function locationsIn(string $sitemap): array
    {
        preg_match_all('~<loc>([^<]*)</loc>~', $sitemap, $found);
        $this->assertNotSame([], $found[1], 'the sitemap names no page');

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** The wallet switched on, with one gateway that money can be put into it through. */
    private function openTheWallet(): void
    {
        $this->createWalletAndLoyaltyLedgers();
        // What waits for the customer is counted beside every room of the account.
        foreach (['chattings' => ['user_id', 'sent_by_customer', 'seen_by_customer'], 'support_tickets' => ['customer_id', 'status']] as $table => $columns) {
            Schema::create($table, static function (Blueprint $rows) use ($columns): void {
                $rows->id();
                array_map(static fn (string $column) => $rows->string($column)->nullable(), $columns);
            });
        }
        require_once database_path('migrations/2023_08_12_102355_create_add_fund_bonus_categories_table.php');
        (new CreateAddFundBonusCategoriesTable())->up();
        $this->setBusinessSetting(type: 'wallet_status', value: '1');
        $this->setBusinessSetting(type: 'add_funds_to_wallet', value: '1');
        $this->setBusinessSetting(type: 'digital_payment', value: ['status' => 1]);
        DB::table('addon_settings')->insert([
            'id' => 'a-gateway', 'key_name' => 'stripe', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1, 'additional_data' => '{"gateway_title":"Card","gateway_image":""}',
        ]);
        clearWebConfigCacheKeys();
    }

    private function linkToTheSecondPageOf(TestResponse $page): string
    {
        preg_match_all('/href="([^"]*[?&](?:amp;)?page=2[^"]*)"/', $page->getContent(), $found);
        $this->assertNotSame([], $found[1], 'the list has no second page');

        return html_entity_decode($found[1][0]);
    }

    private function fillTheShops(): void
    {
        DB::table('categories')->insert(['id' => self::CATEGORY_ID, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0]);
        DB::table('brands')->insert(['id' => 1, 'name' => 'Care', 'slug' => 'care', 'status' => 1]);
        DB::table('business_pages')->insert(['title' => 'About us', 'slug' => 'about-us', 'description' => '<p>About</p>', 'status' => 1, 'default_status' => 1]);
        $this->insertBlogCategory(id: 1, name: 'News');
        $this->insertBlogPost(slug: 'first-post', status: 1, isPublished: 1, title: 'First post', categoryId: 1);

        $this->aProductOf(market: 'SA', id: 1, name: 'Saudi lamp', slug: 'saudi-lamp');
        $this->aProductOf(market: 'KW', id: 2, name: 'Kuwaiti lamp', slug: 'kuwaiti-lamp');
        foreach (range(3, self::PRODUCTS_OF_TWO_PAGES + 1) as $id) {
            $this->aProductOf(market: 'KW', id: $id, name: "Kuwaiti lamp {$id}", slug: "kuwaiti-lamp-{$id}");
        }
    }

    private function aProductOf(string $market, int $id, string $name, string $slug): void
    {
        $this->insertProduct(
            id: $id, name: $name, category: self::CATEGORY_ID, subCategory: null,
            extra: ['slug' => $slug, 'unit_price' => 10, 'current_stock' => 5, 'brand_id' => 1, 'storefront_country' => $market],
        );
    }
}
