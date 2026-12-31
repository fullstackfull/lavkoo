<?php

namespace App\Services\Catalogue;

use App\Models\Attribute;
use App\Models\Color;
use App\Services\Storefront\StorefrontContext;
use App\Utils\ProductManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

/**
 * What a list can be narrowed by, read from the products that stand in it. A filter that would leave the list as it is, or that no product
 * of it answers to, is not offered.
 */
final class ProductFilterChoices
{
    public const SETTING = 'product_filters_status';
    private const KEPT_FOR_SECONDS = 600;
    private const MOST_OPTIONS = 60;
    /** What a list is about, as against what a customer chose in it. */
    private const WHAT_A_LIST_IS = ['data_from', 'offer_type', 'name', 'search', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'search_category_value', 'flash_deals_id'];

    public function areOffered(): bool
    {
        return (bool) getWebConfig(name: self::SETTING);
    }

    public function none(): array
    {
        return ['in_stock' => false, 'on_offer' => false, 'min_rating' => [], 'colors' => [], 'attributes' => [], 'facts' => []];
    }

    /** @return array{}|array{in_stock: bool, on_offer: bool, min_rating: list<int>, colors: list<array{code: string, name: string}>, attributes: list<array{id: int, name: string, options: list<string>}>, facts: list<array{id: int, name: string, choices: list<array{id: int, name: string}>}>} */
    public function ofTheListAt(Request $request, int|string|null $sellerId = null, ?string $addedBy = null, ?string $type = null): array
    {
        if (!$this->areOffered()) {
            return [];
        }
        $isAbout = array_filter($request->only(self::WHAT_A_LIST_IS), is_scalar(...))
            + ($request['data_from'] === 'brand' && is_scalar($request['brand_id']) ? ['brand_id' => $request['brand_id']] : []);
        ksort($isAbout);

        return $this->kept(
            about: [$isAbout, $sellerId, $addedBy, $type],
            products: fn (): Builder => ProductManager::productsOfTheList(request: $request->duplicate(query: $isAbout, request: []), productUserID: $sellerId, productAddedBy: $addedBy, type: $type),
        );
    }

    /** @param callable(): Builder $products */
    public function kept(array $about, callable $products): array
    {
        return Cache::remember(
            StorefrontContext::current()->scopedCacheKey('product_filter_choices_' . App::getLocale() . '_' . md5(json_encode($about))),
            self::KEPT_FOR_SECONDS,
            fn (): array => $this->of(products: $products()),
        );
    }

    public function of(Builder $products): array
    {
        $products = $products->withoutEagerLoads()->reorder();
        $some = static fn (Builder $query): bool => $query->toBase()->exists();
        $stars = array_values(array_filter([4, 3], static fn (int $least): bool => $some((clone $products)->whereIn('products.id', RatingFilter::productsRatedAtLeast(stars: $least)))));
        $written = (clone $products)->where(static fn (Builder $query) => $query->where('products.colors', 'like', '%"%')->orWhere('products.choice_options', 'like', '%"choice_%'))
            ->select(['products.colors', 'products.choice_options'])->toBase()->get();

        return [
            'in_stock' => $some(ProductFilters::inStock(products: clone $products)) && $some((clone $products)->where('products.product_type', '!=', 'digital')->where('products.current_stock', '<=', 0)),
            'on_offer' => $some(ProductFilters::onOffer(products: clone $products)),
            'min_rating' => $stars,
            'colors' => $this->colors(written: $written),
            'attributes' => $this->attributes(written: $written),
            'facts' => app(ProductFacts::class)->choicesIn(products: $products),
        ];
    }

    /** @return list<array{code: string, name: string}> */
    private function colors(Collection $written): array
    {
        $codes = $written->pluck('colors')->unique()->flatMap(static fn (?string $colors): array => json_decode($colors ?? '', true) ?: [])->filter(static fn (mixed $code): bool => is_string($code))->unique()->values();

        return Color::whereIn('code', $codes)->orderBy('name')->limit(self::MOST_OPTIONS)->get()
            ->map(static fn (Color $color): array => ['code' => $color['code'], 'name' => (string) $color['name']])->values()->all();
    }

    /** @return list<array{id: int, name: string, options: list<string>}> */
    private function attributes(Collection $written): array
    {
        $options = [];
        foreach ($written->pluck('choice_options')->unique() as $choices) {
            foreach (ProductFilters::optionsOf(choiceOptions: $choices) as $attribute => $names) {
                $options[$attribute] = array_merge($options[$attribute] ?? [], $names);
            }
        }

        return Attribute::whereIn('id', array_keys($options))->get()->map(static function (Attribute $attribute) use ($options): array {
            $names = array_values(array_unique(array_filter($options[$attribute['id']], static fn (string $name): bool => $name !== '')));
            natcasesort($names);

            return ['id' => (int) $attribute['id'], 'name' => (string) $attribute['name'], 'options' => array_slice(array_values($names), 0, self::MOST_OPTIONS)];
        })->filter(static fn (array $attribute): bool => $attribute['options'] !== [])->values()->all();
    }
}
