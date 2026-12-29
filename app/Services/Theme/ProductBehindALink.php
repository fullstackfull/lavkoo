<?php

namespace App\Services\Theme;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * One product to show beside a picture that opens a page: the first one a visitor finds behind the link, so that what a page opens with has a price on it.
 * Where a link leads to no product of its own, the best seller of the shop stands there. Nothing is chosen that the page behind the link would not show.
 */
final class ProductBehindALink
{
    /** @var array<string, Collection<int, Product>> what one address holds, read once for a page */
    private array $found = [];

    public function __construct(
        private readonly SectionDataResolver $products,
        private readonly StorefrontThemeRenderer $renderer,
    ) {
    }

    /** @param  array<int, int>  $but  the products that already stand on the page */
    public function first(?string $link, array $but = []): ?Product
    {
        foreach ([$link, null] as $address) {
            $product = $this->behind(link: $address)->first(static fn (Product $one): bool => !in_array($one->id, $but, true) && !ProductCard::isSoldOut(product: $one));
            if ($product !== null) {
                return $product;
            }
        }

        return null;
    }

    /** @return Collection<int, Product> */
    private function behind(?string $link): Collection
    {
        return $this->found[$link ?? ''] ??= $this->read(link: $link);
    }

    /** @return Collection<int, Product> */
    private function read(?string $link): Collection
    {
        if ($link === null) {
            return $this->of(kind: 'best_selling');
        }

        $path = trim((string) parse_url($link, PHP_URL_PATH), '/');
        $name = rawurldecode(Str::afterLast($path, '/'));

        try {
            return match (Str::contains($path, '/') ? Str::of($path)->beforeLast('/')->afterLast('/')->value() : '') {
                'product' => Product::active()->with(SectionDataResolver::whatACardTells())->where('slug', $name)->take(1)->get(),
                'category' => $this->of(kind: 'category', id: Category::where('slug', $name)->value('id')),
                'brand' => $this->of(kind: 'brand', id: Brand::where('slug', $name)->value('id')),
                'flash-deals' => $this->products->flashDealProducts(dealId: (int) $name, limit: 4),
                'p' => $this->onAComposedPage(slug: $name),
                default => match ($name) {
                    'latest-products' => $this->of(kind: 'new_arrival'),
                    'top-rated-products' => $this->of(kind: 'top_rated'),
                    'featured-products' => $this->of(kind: 'featured'),
                    'clearance-sale-products' => $this->products->clearanceProducts(limit: 4),
                    'featured-deal-products' => $this->products->featuredDealProducts(limit: 4),
                    default => collect(),
                },
            };
        } catch (Throwable $fault) {
            report($fault);

            return collect();
        }
    }

    /** The first row of products of a page the merchant composed. */
    private function onAComposedPage(string $slug): Collection
    {
        foreach ($this->renderer->sectionsFor($slug) ?? [] as $section) {
            if ($section['type'] === 'product_slider' && ($section['settings']['visible'] ?? true)) {
                return $this->products->products(['limit' => 4] + $section['settings']);
            }
        }

        return collect();
    }

    private function of(string $kind, mixed $id = null): Collection
    {
        if (in_array($kind, ContentSource::SCOPED, true)) {
            return $id ? $this->products->productsFrom(ContentSource::scoped(kind: $kind, id: $id, limit: 4)) : collect();
        }

        return $this->products->products(['source' => $kind, 'limit' => 4]);
    }
}
