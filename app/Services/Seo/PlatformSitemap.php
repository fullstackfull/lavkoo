<?php

namespace App\Services\Seo;

use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Models\Brand;
use App\Models\BusinessPage;
use App\Models\Category;
use App\Models\Shop;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Storefront\StorefrontUrl;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Services\Frontend\FrontendBlogService;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapGenerator;
use Spatie\Sitemap\Tags\Url;
use Throwable;

/**
 * Writes the sitemap of the platform, and one for each other market that is live.
 *
 * It walks the pages of the shop ONCE, adds what a walk leaves out, and writes what it has to every place that needs it. Asking the generator for its
 * sitemap is what walks the shop, so it is asked a single time.
 */
final class PlatformSitemap
{
    private const DIRECTORY_MODE = 0755;

    private const FILE_MODE = 0644;

    /**
     * What the walk leaves alone: these are added from the database, or are many and say little. An address with a question in it is a list met before,
     * narrowed, sorted or turned to another page; every filter crossed with every other never ends within the time the queue gives.
     */
    private const NOT_WALKED = ['/product', '/vendor-shop', '?'];

    /** The name of the file of another market in the run of the day, which takes the place of the one of the day before. */
    private const STAMP_OF_THE_DAY = 'daily';

    /** Where a shop is not open to anybody: a map made there would send search engines to the machine it was made on. */
    private const NO_ADDRESS_OF_A_SHOP = ['', 'localhost', '127.0.0.1', '::1'];

    /** @var array<string, CarbonInterface> address => when what stands there was last changed */
    private array $changed = [];

    public function __construct(
        private readonly ShopRepositoryInterface $shopRepo,
        private readonly StorefrontSitemap       $storefrontSitemap,
        private readonly StorefrontRobotsFile    $robotsFile,
        private readonly ProfileDirectory        $profiles,
        private readonly PagesOfTheWebsite       $pages,
        private readonly PublishedSitemap        $published,
        private readonly StorefrontUrl           $urls,
    ) {
    }

    /** @return string the name of the file in the list of the panel */
    public function write(bool $isPublished): string
    {
        $write = fn (): string => $this->writeFiles(isPublished: $isPublished, stamp: Str::slug(Carbon::now()));

        return $isPublished ? $this->remembered(by: PublishedSitemap::BY_HAND, write: $write) : $this->underBareAddresses($write);
    }

    /**
     * The same without anybody asking, once a day. A map somebody uploaded is theirs and stays until they draw another one.
     *
     * @return string|null why nothing was written, or null when it was
     */
    public function writeOfTheDay(): ?string
    {
        $last = $this->published->lastTime();
        $address = $last['address'] ?? (string) config('app.url');

        if (($last['by'] ?? null) === PublishedSitemap::UPLOADED) {
            return 'The published sitemap was uploaded by hand and stays.';
        }
        if (config('app.mode') === 'demo' || in_array((string) parse_url($address, PHP_URL_HOST), self::NO_ADDRESS_OF_A_SHOP, true)) {
            return 'This installation has no address search engines could read.';
        }

        url()->useOrigin($address);
        url()->forceScheme((string) parse_url($address, PHP_URL_SCHEME));
        try {
            $this->remembered(by: PublishedSitemap::OF_THE_DAY, write: fn (): string => $this->writeFiles(isPublished: true, stamp: self::STAMP_OF_THE_DAY, isOnTheList: false));
        } finally {
            url()->useOrigin(null);
            url()->forceScheme(null);
        }

        return null;
    }

    /** @return list<string> the published files a process of the web server may not write, so that a person is told instead of shown an error */
    public function filesThatCannotBeWritten(): array
    {
        return array_values(array_map(basename(...), array_filter(
            self::publishedPaths(name: PublishedSitemap::FILE),
            static fn (string $path): bool => !self::isWritable($path),
        )));
    }

    /** @param Closure(): string $write */
    private function remembered(string $by, Closure $write): string
    {
        try {
            $name = $this->underBareAddresses($write);
        } catch (Throwable $failure) {
            $this->published->rememberFailed();

            throw $failure;
        }
        $this->published->rememberWritten(by: $by, address: $this->urls->root());

        return $name;
    }

    /**
     * The platform file is the default storefront's, so every address in it is a bare one, whatever address the panel is open at.
     *
     * @param Closure(): string $write
     */
    private function underBareAddresses(Closure $write): string
    {
        $pathsBefore = url()->pathFormatter();
        url()->formatPathUsing(static fn (string $path): string => $path);
        try {
            return $write();
        } finally {
            url()->formatPathUsing($pathsBefore);
        }
    }

    private function writeFiles(bool $isPublished, string $stamp, bool $isOnTheList = true): string
    {
        Artisan::call('file:permission');

        $xml = $this->pagesOfThePlatform()->render();
        $name = 'sitemap-' . $stamp . '.xml';

        // One file for each other market that is live, each holding only its own products under its own addresses. None while the markets are switched off,
        // so the panel writes the single file it writes today.
        $markets = $this->storefrontSitemap->files(stamp: $stamp);

        if ($isOnTheList) {
            $directory = storage_path('app/public/sitemap');
            File::ensureDirectoryExists($directory, self::DIRECTORY_MODE);
            foreach ([$name => $xml, ...$markets] as $file => $content) {
                $this->put(path: $directory . '/' . $file, content: $content);
            }
        }

        if ($isPublished) {
            foreach ([PublishedSitemap::FILE => $xml, ...$markets] as $file => $content) {
                $this->published->keep(name: $file, xml: $content);
            }
            $this->layAtTheRoot(xml: $xml, markets: $markets, isAskedFor: $isOnTheList);

            // Only here: this is the one moment the stamped names of the markets are known AND the files can be fetched at the web root. What stays in
            // the storage is not advertised, because its address answers nothing.
            $this->robotsFile->publish(sitemapFileNames: ['sitemap.xml', ...array_keys($markets)]);
        }

        return $name;
    }

    /**
     * For a server that hands out the files of the root itself. The run of the day passes over one it may not write, because `/sitemap.xml` answers with the
     * kept map all the same.
     *
     * @param array<string, string> $markets file name => map
     */
    private function layAtTheRoot(string $xml, array $markets, bool $isAskedFor): void
    {
        $files = array_fill_keys(self::publishedPaths(name: PublishedSitemap::FILE), $xml);
        foreach ($markets as $file => $content) {
            $files[public_path($file)] = $content;
        }
        foreach ($files as $path => $content) {
            if ($isAskedFor || self::isWritable($path)) {
                $this->put(path: $path, content: $content);
            }
        }
    }

    private function pagesOfThePlatform(): Sitemap
    {
        $this->changed = $this->datesOfThePages();
        $products = $this->storefrontSitemap->defaultStorefrontProducts();
        $lastProduct = collect($products)->max('changed');
        foreach ($lastProduct === null ? [] : ['home', 'products'] as $list) {
            $this->changed[route($list)] = $lastProduct;
        }

        $sitemap = SitemapGenerator::create(url('/'))
            ->shouldCrawl(static fn (string $url): bool => !Str::contains($url, self::NOT_WALKED))
            ->hasCrawled(fn (Url $url): ?Url => $this->pages->isKeptOutAt(address: $url->url) ? null : $this->page(address: $url->url))
            ->getSitemap();

        foreach ($products as $address => $product) {
            $sitemap->add($this->entry(address: $address, inEachLanguage: $product['alternates'], changed: $product['changed'], pictures: $product['pictures']));
        }
        foreach ($this->posts() as $post) {
            $sitemap->add($post);
        }
        foreach ($this->addressesFromTheDatabase() as $address) {
            $sitemap->add($this->page(address: $address));
        }

        return $sitemap;
    }

    /** @return Collection<int, Url> */
    private function posts(): Collection
    {
        return Blog::active()->with('translations')->where('is_published', 1)
            ->whereDoesntHave('seoInfo', static fn (Builder $seo) => $seo->where('index', RulesForSearchEngines::HIDDEN))
            ->get()
            ->map(fn (Blog $post): Url => $this->entry(
                address: route('frontend.blog.details', ['slug' => $post->slug]),
                inEachLanguage: $this->storefrontSitemap->inTheDefaultStorefront(static fn (): array => FrontendBlogService::alternatesOf(post: $post)),
                changed: $post->updated_at,
            ));
    }

    /** @return list<string> */
    private function addressesFromTheDatabase(): array
    {
        return [
            route('vendors'),
            route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]),
            ...$this->shopRepo->getListWithScope(scope: 'active', dataLimit: 'all')->pluck('slug')->map(static fn (string $slug): string => route('vendor-shop', ['slug' => $slug])),
            route('brands'),
            route('home'),
            route('categories'),
            route('contacts'),
            route('helpTopic'),
            route('products'),
            route('discounted-products'),
            ...BusinessPage::query()->where('status', 1)->pluck('slug')->map(static fn (string $slug): string => route('business-page.view', ['slug' => $slug])),
            ...$this->profiles->addresses(),
        ];
    }

    /**
     * When the row behind each page was last changed. A page that has no row says no date: a search engine that is told every page changed today stops
     * believing the dates.
     *
     * @return array<string, CarbonInterface>
     */
    private function datesOfThePages(): array
    {
        $pages = [
            [BusinessPage::query()->where('status', 1), 'business-page.view'],
            [Shop::query(), 'vendor-shop'],
            [Category::query(), 'category-products'],
            [Brand::query(), 'brand-products'],
        ];

        return collect($pages)->flatMap(static fn (array $page): array => $page[0]->whereNotNull('slug')->pluck('updated_at', 'slug')
            ->filter()
            ->mapWithKeys(static fn (CarbonInterface $changed, string $slug): array => [route($page[1], ['slug' => $slug]) => $changed])
            ->all())->all();
    }

    private function page(string $address): Url
    {
        $address = rtrim($address, '/');

        return $this->entry(address: $address, inEachLanguage: $this->pages->inEveryLanguage(address: $address), changed: $this->changed[$address] ?? null);
    }

    /**
     * With more than one language a page names its address in every one of them, as the page itself does, so that the languages do not compete in a search.
     *
     * @param array<string, string> $inEachLanguage hreflang => address
     * @param list<string> $pictures
     */
    private function entry(string $address, array $inEachLanguage, ?CarbonInterface $changed, array $pictures = []): Url
    {
        $entry = Url::create($address)->setChangeFrequency('weekly')->setPriority(0.8);
        if ($changed !== null) {
            $entry->setLastModificationDate($changed);
        }
        foreach ($inEachLanguage === [] ? [] : $inEachLanguage + ['x-default' => reset($inEachLanguage)] as $language => $itsAddress) {
            $entry->addAlternate($itsAddress, $language);
        }
        foreach ($pictures as $picture) {
            $entry->addImage($picture);
        }

        return $entry;
    }

    /** @return list<string> the shop is served from the folder `public` in one installation and from the folder above it in another */
    private static function publishedPaths(string $name): array
    {
        return [public_path($name), base_path($name)];
    }

    private static function isWritable(string $path): bool
    {
        return is_writable(is_file($path) ? $path : dirname($path));
    }

    /** The permission of a file is its owner's to give: of one that belongs to somebody else the content is replaced and the permission stays. */
    private function put(string $path, string $content): void
    {
        File::put($path, $content);
        @chmod($path, self::FILE_MODE);
    }
}
