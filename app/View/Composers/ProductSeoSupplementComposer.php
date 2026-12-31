<?php

namespace App\View\Composers;

use App\Models\Product;
use App\Services\Catalogue\ProductQuestions;
use App\Services\Checkout\WholeCoins;
use App\Services\ProductCards\OffersOfAnArticle;
use App\Services\Seo\SeoMetaResolver;
use App\Services\Seo\SeoTagRenderer;
use App\Services\Seo\StorefrontSeo;
use App\Services\Seo\StructuredDataBuilder;
use App\Services\Theme\LocalisedSettings;
use Illuminate\View\View;

/**
 * Supplies the product page with the SEO tags its own template does not emit (Phase 2.2).
 *
 * Phase 1.6 built the resolver, the tag renderer and the schema builder, and tested all three — but
 * nothing on the storefront included them, so a live product page carried NO canonical, NO hreflang
 * and NO structured data. Verified by fetching a real product page and finding zero
 * `application/ld+json` blocks. Built and tested is not the same as working.
 *
 * Scope is deliberately narrow: the theme already writes title, description, og:*, twitter:* and
 * robots itself, and this adds only what is missing. Emitting the full block alongside would
 * duplicate half the head, and a duplicated canonical is worse than none — conflicting signals are
 * treated as untrustworthy rather than averaged.
 *
 * Every failure path degrades to an empty string. A product page must render even if SEO data is
 * missing, malformed, or its tables have not been migrated.
 */
class ProductSeoSupplementComposer
{
    public function __construct(
        private readonly SeoMetaResolver       $resolver,
        private readonly SeoTagRenderer        $tags,
        private readonly StructuredDataBuilder $schema,
        private readonly StorefrontSeo         $storefront,
        private readonly ProductQuestions      $questions,
        private readonly OffersOfAnArticle     $offers,
    )
    {
    }

    public function compose(View $view): void
    {
        $product = $view->getData()['productDetails'] ?? null;

        if (!$product instanceof Product) {
            $view->with(['seoSupplementTags' => '', 'seoSupplementSchema' => '']);
            return;
        }

        $view->with([
            'seoSupplementTags'   => $this->renderTags($product),
            'seoSupplementSchema' => $this->renderSchema($product),
        ]);
    }

    private function renderTags(Product $product): string
    {
        try {
            $language = $this->currentLanguage();
            $meta = $this->resolver->resolve(Product::class, (int) $product->id, $language, 'product');

            // Fall back to the page's own URL: a product with no explicit canonical still needs one,
            // since the same product is reachable through category, search and share URLs carrying
            // different query strings.
            $typed = $meta['canonical_url'] ?? null;

            // The page belongs to the storefront that served it, so that is the address it claims and the address its alternates
            // are grouped around. On the default storefront, and while storefronts are off, this is the URL above unchanged.
            // Of the offers of one card one address is told, by every one of them.
            $told = empty($typed) ? $this->offers->addressForSearch(product: $product) : $product;
            $canonical = empty($typed)
                ? $this->storefront->canonicalInItsLanguage(url: route('product', [$told->slug]), request: request())
                : $this->storefront->canonical($typed);

            return $this->tags->renderCanonicalAndAlternates($canonical, $this->alternates($told));
        } catch (\Throwable) {
            return '';
        }
    }

    private function renderSchema(Product $product): string
    {
        try {
            return $this->tags->renderJsonLd($this->schema->product($this->schemaDataFor($product))) . $this->tags->renderJsonLd($this->schema->questions(
                answered: $this->questions->areOn() ? array_map($this->questions->told(...), $this->questions->shownOf(productId: $product->id, many: 30)->items()) : [],
            ));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Map a Product model onto the plain array StructuredDataBuilder expects.
     *
     * The builder takes data rather than a model on purpose — it is testable without the database
     * and reusable for entities that are not Eloquent. That contract needs an adapter, and its
     * absence is why the schema silently produced nothing: passing the model raised a TypeError
     * that the catch below turned into an empty string. Loud in a test, invisible in production.
     *
     * @return array<string, mixed>
     */
    private function schemaDataFor(Product $product): array
    {
        // The same reviews the page counts its stars from: the approved ones, which the relation answers with on the website.
        [$rating, $reviewCount] = getOverallRating(reviews: $product->reviews);
        $offer = $this->storefront->offer(amount: $this->priceCharged(product: $product));

        return [
            'name'        => (string) $product->name,
            'description' => trim(strip_tags((string) ($product->details ?? ''))) ?: null,
            'sku'         => $product->code ?? null,
            // Google reads a real GTIN (EAN/UPC) differently from a shop's own SKU: it matches the
            // product across the web, so it travels beside the SKU rather than replacing it.
            'gtin'        => $product->barcode ?: null,
            'url'         => $this->storefront->canonical(route('product', [$product->slug])),
            'images'      => $this->imageUrls($product),
            'brand'       => $product->brand?->name,
            // The offer states the money of the storefront serving the page, from the one service the page itself and the customer
            // API read, so a crawler is never told a price that storefront's page does not print. On the default storefront, and
            // while the markets are off, it is the offer this page has always published, unchanged.
            'price'          => $offer['price'],
            'currency'       => $offer['currency'] ?: 'USD',
            'price_decimals' => $offer['decimals'],
            // A product with no stock field (a digital one) is available; only an explicit zero
            // means out of stock, so physical stock is not inferred where it does not apply.
            'in_stock'     => $product->product_type === 'digital' || (int) ($product->current_stock ?? 0) > 0,
            'rating'       => $rating,
            'review_count' => $reviewCount,
        ];
    }

    /** What the basket asks for one unit, so a crawler reads the price a shopper pays and not the one crossed out beside it. */
    private function priceCharged(Product $product): float|string
    {
        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product->unit_price, isPublic: true);

        return $discount > 0 ? $product->unit_price - WholeCoins::of(amount: $discount) : $product->unit_price;
    }

    /** @return array<int, string> */
    private function imageUrls(Product $product): array
    {
        try {
            $thumbnail = $product->thumbnail_full_url;
            $url = is_array($thumbnail) ? ($thumbnail['path'] ?? null) : $thumbnail;

            return is_string($url) && $url !== '' ? [$url] : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * hreflang targets: every storefront whose catalogue holds this product, in every language the store publishes.
     *
     * The storefront serves one path per product, so a language alternate points at the same URL with the language named after it,
     * which is where the page opens in that language ({@see \App\Services\Localization\LanguageOfAnAddress}); a storefront alternate
     * points at that storefront's own address for the page. {@see StorefrontSeo::alternates()} owns both, and keeps the language-only
     * set the page carries today while only one storefront carries it.
     *
     * Which markets carry the product is the catalogue's answer, not the indexing gate's
     * ({@see StorefrontSeo::countriesCarrying()}): a market whose shop cannot show this product redirects away from the page, so
     * naming it would point a crawler — and, through x-default, every unmatched language — at a redirect.
     *
     * @return array<string,string>
     */
    private function alternates(Product $product): array
    {
        try {
            // One storefront and one language is not an alternate of anything — emitting hreflang for a single page
            // is noise that tells a crawler nothing.
            return $this->storefront->alternates(
                url: route('product', [$product->slug]),
                languageCodes: LocalisedSettings::activeLocales(),
                carriedBy: $this->storefront->countriesCarrying(product: $product),
            );
        } catch (\Throwable) {
            return [];
        }
    }

    private function currentLanguage(): string
    {
        try {
            return function_exists('getDefaultLanguage') ? (string) getDefaultLanguage() : 'en';
        } catch (\Throwable) {
            return 'en';
        }
    }
}
