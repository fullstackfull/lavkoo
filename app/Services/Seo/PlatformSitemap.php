<?php

namespace App\Services\Seo;

use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Models\BusinessPage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Blog\app\Models\Blog;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapGenerator;
use Spatie\Sitemap\Tags\Url;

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

    public function __construct(
        private readonly ShopRepositoryInterface $shopRepo,
        private readonly StorefrontSitemap       $storefrontSitemap,
        private readonly StorefrontRobotsFile    $robotsFile,
    ) {
    }

    /** @return string the name of the file in the list of the panel */
    public function write(bool $isPublished): string
    {
        // The platform file is the default storefront's, so every address in it is a bare one, whatever address the panel is open at.
        $pathsBefore = url()->pathFormatter();
        url()->formatPathUsing(static fn (string $path): string => $path);
        try {
            return $this->writeFiles(isPublished: $isPublished, at: Carbon::now());
        } finally {
            url()->formatPathUsing($pathsBefore);
        }
    }

    /** @return list<string> the published files a process of the web server may not write, so that a person is told instead of shown an error */
    public function filesThatCannotBeWritten(): array
    {
        return array_values(array_map(basename(...), array_filter(
            self::publishedPaths(name: 'sitemap.xml'),
            static fn (string $path): bool => !is_writable(is_file($path) ? $path : dirname($path)),
        )));
    }

    private function writeFiles(bool $isPublished, Carbon $at): string
    {
        Artisan::call('file:permission');

        $xml = $this->pagesOfThePlatform(at: $at)->render();
        $stamp = Str::slug($at);
        $name = 'sitemap-' . $stamp . '.xml';
        $directory = storage_path('app/public/sitemap');
        File::ensureDirectoryExists($directory, self::DIRECTORY_MODE);

        // One file for each other market that is live, each holding only its own products under its own addresses. None while the markets are switched off,
        // so the panel writes the single file it writes today.
        $markets = $this->storefrontSitemap->files(at: $at, stamp: $stamp);
        foreach ([$name => $xml, ...$markets] as $file => $content) {
            $this->put(path: $directory . '/' . $file, content: $content);
        }

        if ($isPublished) {
            foreach (self::publishedPaths(name: 'sitemap.xml') as $path) {
                $this->put(path: $path, content: $xml);
            }
            foreach ($markets as $file => $content) {
                $this->put(path: public_path($file), content: $content);
            }

            // Only here: this is the one moment the stamped names of the markets are known AND the files can be fetched at the web root. What stays in
            // the storage is not advertised, because its address answers nothing.
            $this->robotsFile->publish(sitemapFileNames: ['sitemap.xml', ...array_keys($markets)]);
        }

        return $name;
    }

    private function pagesOfThePlatform(Carbon $at): Sitemap
    {
        $sitemap = SitemapGenerator::create(url('/'))
            ->shouldCrawl(static fn (string $url): bool => !Str::contains($url, self::NOT_WALKED))
            ->hasCrawled(fn (Url $url): Url => $this->dated(url: $url, at: $at))
            ->getSitemap();

        foreach ($this->products(at: $at) as $product) {
            $sitemap->add($product);
        }
        foreach ($this->addressesFromTheDatabase() as $address) {
            $sitemap->add($this->dated(url: Url::create($address), at: $at));
        }

        return $sitemap;
    }

    /**
     * The platform file is the default storefront's sitemap: while the markets are on it lists that storefront's own products, so no other market's
     * product is advertised under the bare address. While they are off it is every active product.
     *
     * With more than one installed language each product names its address in every one of them, so that the languages do not compete in a search.
     *
     * @return Collection<int, Url>
     */
    private function products(Carbon $at): Collection
    {
        $languages = collect(getWebConfig(name: 'language') ?? [])->pluck('code')->filter()->values();

        return collect($this->storefrontSitemap->defaultStorefrontSlugs())->map(function (string $slug) use ($at, $languages): Url {
            $address = route('product', ['slug' => $slug]);
            $product = $this->dated(url: Url::create($address), at: $at);
            foreach ($languages->count() > 1 ? $languages : [] as $language) {
                $product->addAlternate($address . '?language=' . $language, $language);
            }

            return $product;
        });
    }

    /** @return list<string> */
    private function addressesFromTheDatabase(): array
    {
        return [
            ...Blog::active()->where('is_published', 1)->whereDoesntHave('seoInfo', static fn (Builder $seo) => $seo->where('index', RulesForSearchEngines::HIDDEN))->pluck('slug')->map(static fn (string $slug): string => route('frontend.blog.details', ['slug' => $slug])),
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
            route('track-order.index'),
            ...BusinessPage::query()->where('status', 1)->pluck('slug')->map(static fn (string $slug): string => route('business-page.view', ['slug' => $slug])),
        ];
    }

    private function dated(Url $url, Carbon $at): Url
    {
        return $url->setLastModificationDate($at)->setChangeFrequency('weekly')->setPriority(0.8);
    }

    /** @return list<string> the shop is served from the folder `public` in one installation and from the folder above it in another */
    private static function publishedPaths(string $name): array
    {
        return [public_path($name), base_path($name)];
    }

    /** The permission of a file is its owner's to give: of one that belongs to somebody else the content is replaced and the permission stays. */
    private function put(string $path, string $content): void
    {
        File::put($path, $content);
        @chmod($path, self::FILE_MODE);
    }
}
