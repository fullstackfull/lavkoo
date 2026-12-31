<?php

namespace App\Services\Seo;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Models\Product;
use App\Models\ProductSeo;
use App\Services\ProductCards\OffersOfAnArticle;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontUrl;
use App\Services\Theme\LocalisedSettings;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The sitemap of one storefront (B-17).
 *
 * A storefront lists its own products under its own addresses and nobody else's: a crawler told that a Kuwaiti product lives at the
 * platform's bare address would index it as the Saudi shop's. The products come from the catalogue narrowed to that storefront — the
 * same narrowing the storefront's own pages use, not a second query that could disagree — and the addresses from {@see StorefrontUrl}.
 *
 * A storefront that is not live gets no file and appears in nobody else's: {@see StorefrontSeo::indexableCountries()} decides, so this
 * and the robots header cannot disagree about which markets a crawler may see. What a product entry's hreflang set names is a second
 * question — which markets carry that product — and {@see StorefrontSeo::countriesCarrying()} answers it from the same narrowed
 * catalogue the entries themselves come from.
 *
 * The default storefront is not here. Its sitemap is the platform file the panel has always generated, with the addresses it has
 * always had; while storefronts are switched off that file is the only one, exactly as today.
 */
final class StorefrontSitemap
{
    private const CHANGE_FREQUENCY = 'weekly';

    private const PRIORITY = 0.8;

    public function __construct(
        private readonly ProductRepositoryInterface $productRepo,
        private readonly StorefrontSeo $seo,
        private readonly StorefrontUrl $urls,
        private readonly SitemapHreflangGenerator $xml,
        private readonly OffersOfAnArticle $offers,
    ) {
    }

    /**
     * One sitemap for each indexable storefront other than the default one, keyed by file name. Empty while storefronts are switched
     * off and whenever no other market is live, so the panel writes exactly the one file it writes today.
     *
     * @return array<string, string> file name => sitemap XML
     */
    public function files(string $stamp): array
    {
        $files = [];

        foreach ($this->countries() as $country) {
            $files['sitemap-' . $stamp . '-' . $this->urls->pathOf(country: $country) . '.xml'] = $this->xml->generate(
                entries: $this->entriesOf(country: $country),
            );
        }

        return $files;
    }

    /**
     * The indexable storefronts that keep a sitemap of their own: every live market except the default one, whose sitemap is the
     * platform file.
     *
     * @return list<string>
     */
    public function countries(): array
    {
        $landingStorefront = StorefrontResolver::fromConfig()->landingStorefront();

        return array_values(array_filter(
            $this->seo->indexableCountries(),
            static fn (string $country): bool => $country !== $landingStorefront,
        ));
    }

    /**
     * What one storefront's sitemap holds: its own landing page and each of its own products, every address that storefront's own and
     * every entry grouped with the same page in the other live markets and languages.
     *
     * @return list<array{loc: string, alternates: array<string, string>, lastmod: string|null, images: list<string>, changefreq: string, priority: float}>
     */
    public function entriesOf(string $country): array
    {
        $languageCodes = LocalisedSettings::activeLocales();
        // Asked once for the whole file: whether each market may sell is a database question, and a catalogue has many products.
        $indexable = $this->seo->indexableCountries();

        // Every market has a landing page of its own, so every indexable market carries this one.
        $entries = [$this->entry(url: route('home'), country: $country, languageCodes: $languageCodes, carriedBy: $indexable)];

        foreach ($this->productsOf(country: $country) as $product) {
            $slug = (string) ($product->slug ?? '');

            if ($slug === '') {
                continue;
            }

            $entries[] = $this->entry(
                url: route('product', ['slug' => $slug]),
                country: $country,
                languageCodes: $languageCodes,
                // A product's page belongs to the markets whose catalogue holds it, which is not the same set as the markets that may
                // be indexed: declaring the second would advertise this product to a market whose own shop cannot show it.
                carriedBy: $this->seo->countriesCarrying(product: $product, countries: $indexable),
                product: $product,
            );
        }

        return $entries;
    }

    /**
     * The slugs the platform file lists: the default storefront's own products while storefronts are on, and every active product, as
     * today, while they are off.
     *
     * @return list<string>
     */
    public function defaultStorefrontSlugs(): array
    {
        return $this->productsOf(country: StorefrontResolver::fromConfig()->landingStorefront())
            ->pluck('slug')
            ->filter()
            ->map(strval(...))
            ->values()
            ->all();
    }

    /**
     * The address of each of those products, with the same page in every language its storefront presents, as the page itself names them, the day it was
     * last changed and its pictures.
     *
     * @return array<string, array{alternates: array<string, string>, changed: CarbonInterface|null, pictures: list<string>}> by address
     */
    public function defaultStorefrontProducts(): array
    {
        $market = StorefrontResolver::fromConfig()->landingStorefront();
        $languageCodes = LocalisedSettings::activeLocales();
        $products = [];

        foreach ($this->productsOf(country: $market)->filter(static fn (Product $product): bool => filled($product->slug)) as $product) {
            $address = route('product', ['slug' => $product->slug]);
            $products[$address] = [
                'alternates' => $this->seo->alternates(url: $address, languageCodes: $languageCodes, carriedBy: [$market]),
                'changed' => $product->updated_at,
                'pictures' => $this->picturesOf($product),
            ];
        }

        return $products;
    }

    /**
     * @template Answer
     *
     * @param Closure(): Answer $asked
     *
     * @return Answer
     */
    public function inTheDefaultStorefront(Closure $asked): mixed
    {
        $resolver = StorefrontResolver::fromConfig();

        return $resolver->contextOfRecordedCountry(countryCode: $resolver->landingStorefront())?->serve(callback: $asked) ?? $asked();
    }

    /** @return list<string> the pictures of a product that are there, the one it is known by first */
    private function picturesOf(Product $product): array
    {
        return collect([$product->thumbnail_full_url, ...$product->images_full_url])
            ->pluck('path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The products one storefront sells, read through the catalogue narrowed to it, so the sitemap can hold no product the
     * storefront's own pages would not show. A product somebody keeps out of the search engines is left out: a map that names a
     * page which asks not to be shown is a mistake to them.
     *
     * @return Collection<int, Model>
     */
    private function productsOf(string $country): Collection
    {
        $context = StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $country);

        if ($context === null) {
            return new Collection();
        }

        $hidden = Schema::hasTable('product_seos') ? ProductSeo::query()->hiddenByAChoice()->pluck('product_id')->flip() : collect();

        $products = $context->serve(callback: fn (): Collection => Collection::make(
            $this->productRepo->getWebListWithScope(scope: 'active', dataLimit: 'all'),
        ))->reject(static fn (Model $product): bool => $hidden->has($product->id));
        $elsewhere = $this->offers->pointingElsewhere(productIds: $products->pluck('id'));

        return $products->reject(static fn (Model $product): bool => $elsewhere->has($product->id));
    }

    /**
     * @param list<string> $languageCodes
     * @param list<string> $carriedBy the markets whose catalogue holds this page
     *
     * @return array{loc: string, alternates: array<string, string>, lastmod: string|null, images: list<string>, changefreq: string, priority: float}
     */
    private function entry(string $url, string $country, array $languageCodes, array $carriedBy, ?Product $product = null): array
    {
        return [
            'loc' => $this->urls->of(url: $url, country: $country),
            'alternates' => $this->seo->alternates(url: $url, languageCodes: $languageCodes, carriedBy: $carriedBy),
            'lastmod' => $product?->updated_at?->toAtomString(),
            'images' => $product === null ? [] : $this->picturesOf($product),
            'changefreq' => self::CHANGE_FREQUENCY,
            'priority' => self::PRIORITY,
        ];
    }
}
