<?php

namespace Tests\Feature\Storefront;

use App\Console\Commands\WriteSitemapOfTheDay;
use App\Http\Controllers\Admin\Settings\SiteMapController;
use App\Services\Seo\PlatformSitemap;
use App\Services\Seo\PublishedSitemap;
use App\Services\Theme\LocalisedSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Sitemap\SitemapGenerator;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Support\GivesTheRootItsFilesBack;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\ReadsTheMapOfTheShop;
use Tests\TestCase;

/** The map search engines read is written every night, survives a release that lays an empty file over it, and tells the day a page was really changed. */
class TheMapOfTheShopIsWrittenEveryDayTest extends TestCase
{
    use GivesTheRootItsFilesBack;
    use OpensTheWholeShop;
    use ReadsTheMapOfTheShop;

    private const SHOP = 'https://shop.example';

    private string $storage;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->openTheWholeShop();
        $this->rememberTheFilesOfTheRoot();

        // The maps are written to the root of the program and into the storage: both are folders of this test.
        $this->root = storage_path('framework/testing/a-root-' . uniqid());
        $this->storage = storage_path();
        File::ensureDirectoryExists($this->root . '/public');
        File::ensureDirectoryExists($this->root . '/storage/framework/views');
        foreach (['sitemap.xml', 'public/sitemap.xml'] as $empty) {
            File::put("{$this->root}/{$empty}", '');
        }
        foreach (['robots.txt', 'public/robots.txt'] as $robots) {
            File::put("{$this->root}/{$robots}", "User-agent: *\nDisallow: /mine-{$robots}/\nSitemap: http://127.0.0.1:8000/sitemap.xml\n");
        }
        $this->app->usePublicPath($this->root . '/public');
        $this->app->useStoragePath($this->root . '/storage');
        config(['app.url' => self::SHOP]);
        $this->nobodyWalks();
    }

    protected function tearDown(): void
    {
        $this->giveTheRootItsFilesBack();
        $this->app->useStoragePath($this->storage);
        $this->closeTheWholeShop();
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_the_night_writes_the_map_and_a_release_does_not_take_it_away(): void
    {
        $this->theNightPasses();
        File::put($this->root . '/public/sitemap.xml', '');
        touch($this->root . '/public/sitemap.xml', time() + 60);

        $map = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $this->assertStringContainsString('<loc>' . self::SHOP . '/product/lamp-' . WholeShop::PRODUCT . '</loc>', $map->baseResponse->getFile()->getContent());
        $last = app(PublishedSitemap::class)->lastTime();
        $this->assertSame([PublishedSitemap::OF_THE_DAY, true, self::SHOP], [$last['by'], $last['is_written'], $last['address']]);
        $this->assertDirectoryDoesNotExist($this->root . '/storage/app/public/sitemap', 'the list of the panel would grow by a file a night');
    }

    public function test_nothing_is_served_where_no_map_was_written(): void
    {
        $this->app->useStoragePath($this->root . '/none');

        $this->assertNull(app(PublishedSitemap::class)->newest(name: 'sitemap-daily-kw.xml'));
        $this->get('/sitemap-daily-kw.xml')->assertNotFound();
    }

    public function test_a_night_that_fails_leaves_the_map_and_is_told_in_the_panel(): void
    {
        $this->theNightPasses();
        $written = app(PublishedSitemap::class)->lastTime()['written_at'];
        $this->app->bind(SitemapGenerator::class, static fn () => throw new RuntimeException('no walk'));

        $this->assertThrows(fn () => app(PlatformSitemap::class)->writeOfTheDay(), RuntimeException::class);

        $last = app(PublishedSitemap::class)->lastTime();
        $this->assertSame([false, $written], [$last['is_written'], $last['written_at']]);
        File::ensureDirectoryExists($this->root . '/storage/app/public');
        $this->assertSame($last, app(SiteMapController::class)->index(request: null)->getData()['lastTime']);
        $this->get('/sitemap.xml')->assertOk();
    }

    public function test_a_map_somebody_uploaded_is_theirs(): void
    {
        $published = app(PublishedSitemap::class);
        $published->keep(name: PublishedSitemap::FILE, xml: '<urlset/>');
        $published->rememberWritten(by: PublishedSitemap::UPLOADED, address: self::SHOP);

        $this->theNightPasses();

        $this->assertSame('<urlset/>', File::get((string) $published->newest(name: PublishedSitemap::FILE)));
    }

    public function test_a_shop_without_an_address_of_its_own_writes_nothing(): void
    {
        config(['app.url' => 'http://localhost']);

        $this->theNightPasses();

        $this->assertSame([], app(PublishedSitemap::class)->lastTime());
    }

    public function test_both_copies_of_the_rules_for_robots_name_the_map_and_keep_their_own_words(): void
    {
        $this->theNightPasses();

        $told = File::get($this->root . '/public/robots.txt');
        $this->assertStringContainsString('Disallow: /mine-public/robots.txt/', $told);
        $this->assertStringContainsString('Sitemap: ' . self::SHOP . '/sitemap.xml', $told);
        $this->assertStringNotContainsString('127.0.0.1', $told);
    }

    public function test_a_line_tells_the_day_its_page_was_changed_and_the_pictures_of_a_product(): void
    {
        Storage::disk('public')->put('product/thumbnail/lamp.png', 'a picture');
        $changed = Carbon::parse('2026-03-04T05:06:07+00:00');
        foreach (['products' => ['id' => WholeShop::PRODUCT], 'business_pages' => ['slug' => 'about-us'], 'blogs' => ['id' => 1]] as $table => $row) {
            DB::table($table)->where($row)->update(['updated_at' => $changed]);
        }

        $map = $this->mapOfTheShop();

        $product = $this->lineOf($map, '/product/lamp-' . WholeShop::PRODUCT);
        $this->assertStringContainsString('<lastmod>2026-03-04T05:06:07', $product);
        $this->assertStringContainsString('/product/thumbnail/lamp.png</image:loc>', $product);
        $this->assertStringContainsString('<lastmod>2026-03-04T05:06:07', $this->lineOf($map, '/business-page/about-us'));
        $this->assertStringContainsString('<lastmod>2026-03-04T05:06:07', $this->lineOf($map, '/blog/a-post'));
        $this->assertStringNotContainsString('<lastmod>', $this->lineOf($map, '/contacts'), 'a page nobody wrote a day for tells none');
        $this->assertStringNotContainsString('/track-order', $map, 'a page that asks not to be shown is named');
    }

    public function test_a_page_of_the_shop_is_named_in_each_language_as_its_head_names_it(): void
    {
        $language = static fn (string $code, string $direction): array => ['name' => $code, 'code' => $code, 'direction' => $direction, 'status' => 1, 'default' => $code === 'en'];
        DB::table('business_settings')->where('type', 'language')->update(['value' => json_encode([$language('en', 'ltr'), $language('sa', 'rtl')])]);
        Cache::flush();
        LocalisedSettings::forget();

        $line = $this->lineOf($this->mapOfTheShop(), '/brands');
        preg_match_all('/hreflang="([^"]*)" href="([^"]*)"/', $line, $told);

        $this->assertSame(['en' => url('/brands'), 'ar' => url('/brands?language=sa'), 'x-default' => url('/brands')], array_combine($told[1], $told[2]));
    }

    private function theNightPasses(): void
    {
        $command = $this->app->make(WriteSitemapOfTheDay::class);
        $command->setLaravel($this->app);

        $this->assertSame(WriteSitemapOfTheDay::SUCCESS, $command->run(new ArrayInput([]), new NullOutput()));
    }

    private function lineOf(string $map, string $page): string
    {
        $this->assertSame(1, preg_match('~<loc>[^<]*' . preg_quote($page, '~') . '</loc>(.*?)</url>~s', $map, $line), $page);

        return $line[1];
    }
}
