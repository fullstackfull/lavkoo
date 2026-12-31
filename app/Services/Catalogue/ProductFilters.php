<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductFactValue;
use App\Models\StockClearanceProduct;
use ArrayAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a customer narrows a list of products by beside its department, its brand and its price: what is in stock, what is on offer, the
 * stars, the shade and the shop's own attributes. The website and the app ask the same question here.
 *
 * Several values of one attribute widen the list, a second attribute narrows it. What was sent and is not a filter narrows nothing.
 */
final class ProductFilters
{
    /** What the address of a list calls them. */
    public const NAMES = ['in_stock', 'on_offer', 'min_rating', 'color_ids', 'attribute_options', 'fact_choices'];
    private const MOST_VALUES = 60;

    /**
     * @param ArrayAccess<string, mixed> $request
     * @return array{in_stock: bool, on_offer: bool, min_rating: int|null, color_ids: list<string>, attribute_options: array<int, list<string>>, fact_choices: list<list<int>>}
     */
    public static function asked(ArrayAccess $request): array
    {
        $options = [];
        foreach (self::many(value: $request['attribute_options'] ?? null) as $pair) {
            [$attribute, $option] = explode(':', $pair, 2) + [1 => ''];
            if (ctype_digit($attribute) && $option !== '') {
                $options[(int) $attribute][] = $option;
            }
        }

        return [
            'in_stock' => self::isOn(value: $request['in_stock'] ?? null),
            'on_offer' => self::isOn(value: $request['on_offer'] ?? null),
            'min_rating' => RatingFilter::starsAskedFor($request['min_rating'] ?? null),
            'color_ids' => array_values(array_filter(self::many(value: $request['color_ids'] ?? null), static fn (string $code): bool => preg_match('/^#?[0-9a-z]{3,30}$/i', $code) === 1)),
            'attribute_options' => $options,
            'fact_choices' => app(ProductFacts::class)->chosen(choices: self::many(value: $request['fact_choices'] ?? null)),
        ];
    }

    public static function narrow(Builder $products, ArrayAccess $request): Builder
    {
        $asked = self::asked(request: $request);

        return $products
            ->when($asked['in_stock'], self::inStock(...))
            ->when($asked['on_offer'], self::onOffer(...))
            ->when($asked['min_rating'] !== null, static fn (Builder $query) => $query->whereIn('products.id', RatingFilter::productsRatedAtLeast(stars: $asked['min_rating'])))
            ->when($asked['color_ids'] !== [], static fn (Builder $query) => $query->where(static function (Builder $query) use ($asked) {
                foreach ($asked['color_ids'] as $code) {
                    $query->orWhere('products.colors', 'like', '%' . $code . '%');
                }
            }))
            ->when($asked['attribute_options'] !== [], static function (Builder $query) use ($asked) {
                foreach ($asked['attribute_options'] as $attribute => $options) {
                    $query->whereIntegerInRaw('products.id', self::withAnOption(attribute: $attribute, options: $options));
                }
            })
            ->when($asked['fact_choices'] !== [], static function (Builder $query) use ($asked) {
                foreach ($asked['fact_choices'] as $choices) {
                    $query->whereIn('products.id', ProductFactValue::query()->whereIn('product_fact_choice_id', $choices)->select('product_id'));
                }
            });
    }

    public static function inStock(Builder $products): Builder
    {
        return $products->where(static fn (Builder $query) => $query->where('products.product_type', 'digital')->orWhere('products.current_stock', '>', 0));
    }

    public static function onOffer(Builder $products): Builder
    {
        return $products->where(static fn (Builder $query) => $query->where('products.discount', '!=', 0)
            ->orWhereIn('products.id', StockClearanceProduct::active()->whereNotNull('product_id')->select('product_id')));
    }

    /** @return array<int, list<string>> the options of a product by the number of their attribute, as its form wrote them */
    public static function optionsOf(?string $choiceOptions): array
    {
        $options = [];
        foreach (json_decode($choiceOptions ?? '', true) ?: [] as $choice) {
            $attribute = (int) str_replace('choice_', '', (string) ($choice['name'] ?? ''));
            if ($attribute > 0) {
                $options[$attribute] = array_values(array_unique(array_map(static fn (mixed $option): string => trim((string) $option), (array) ($choice['options'] ?? []))));
            }
        }

        return $options;
    }

    /** @param list<string> $options */
    private static function withAnOption(int $attribute, array $options): array
    {
        return Product::query()->withoutEagerLoads()->toBase()->where('choice_options', 'like', '%"choice_' . $attribute . '"%')->pluck('choice_options', 'id')
            ->filter(static fn (?string $written): bool => array_intersect(self::optionsOf(choiceOptions: $written)[$attribute] ?? [], $options) !== [])
            ->keys()->all();
    }

    private static function isOn(mixed $value): bool
    {
        return is_scalar($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** The app sends a list written as JSON, the website sends one by one. @return list<string> */
    private static function many(mixed $value): array
    {
        $values = is_string($value) ? json_decode($value, true) : $value;

        return array_slice(array_values(array_map(strval(...), array_filter(is_array($values) ? $values : [], is_scalar(...)))), 0, self::MOST_VALUES);
    }
}
