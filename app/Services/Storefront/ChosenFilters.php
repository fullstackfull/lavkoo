<?php

namespace App\Services\Storefront;

use App\Models\Author;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\PublishingHouse;
use App\Services\Catalogue\PriceFilter;
use App\Services\Catalogue\ProductFacts;
use App\Services\Catalogue\ProductFilters;
use App\Services\Catalogue\RatingFilter;
use Illuminate\Http\Request;

/**
 * What a shopper narrowed a list of products by, in words, each with the address of the same list without it.
 *
 * It reads only what the address itself carries: a page of a department or of a brand puts its own into the request, and that is the page, not a choice.
 */
class ChosenFilters
{
    /** What narrows a list. How it is ordered and which page of it is open are not among them. */
    public const NAMES = ['product_name', 'min_price', 'max_price', 'product_type', 'brand_id', 'brand_ids', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'category_ids', 'author_id', 'publishing_house_id', 'search_category_value', ...ProductFilters::NAMES];

    /** @return list<array{says: string, without: string}> */
    public function of(Request $request): array
    {
        $asked = $this->asked(request: $request);
        $chosen = [];
        $add = function (?string $says, array $without) use (&$chosen, $request): void {
            if (filled($says)) {
                $chosen[] = ['says' => $says, 'without' => $this->address(request: $request, asked: $without)];
            }
        };

        $word = $asked['product_name'] ?? null;
        $add(says: is_string($word) ? trim($word) : null, without: $this->without(asked: $asked, names: ['product_name', 'search']));

        foreach ([Brand::class => 'brand_id', Author::class => 'author_id', PublishingHouse::class => 'publishing_house_id'] as $model => $name) {
            $id = $asked[$name] ?? null;
            $says = is_numeric($id) ? ((int) $id === 0 ? translate('Unknown') : $model::find($id)?->name) : null;
            $add(says: $says, without: $this->without(asked: $asked, names: [$name, ...($name === 'brand_id' ? ['data_from'] : [])]));
        }
        foreach (['sub_sub_category_id', 'sub_category_id', 'category_id'] as $name) {
            $id = $asked[$name] ?? null;
            $add(says: is_numeric($id) ? Category::find($id)?->name : null, without: $this->without(asked: $asked, names: [$name, 'data_from']));
        }
        $id = $asked['search_category_value'] ?? null;
        $add(says: is_numeric($id) ? Category::find($id)?->name : null, without: $this->without(asked: $asked, names: ['search_category_value']));
        foreach ([Brand::class => 'brand_ids', Category::class => 'category_ids'] as $model => $name) {
            $ids = array_values(array_filter((array) ($asked[$name] ?? []), 'is_numeric'));
            foreach ($ids === [] ? [] : $model::whereIn('id', $ids)->get() as $one) {
                $add(says: $one->name, without: [$name => array_values(array_diff($ids, [$one['id']]))] + $asked);
            }
        }
        if (in_array($asked['product_type'] ?? null, ['physical', 'digital'], true)) {
            $add(says: translate($asked['product_type']), without: $this->without(asked: $asked, names: ['product_type']));
        }
        foreach (['in_stock' => 'only_what_is_in_stock', 'on_offer' => 'only_what_is_on_offer'] as $name => $says) {
            $add(says: $request->boolean($name) && isset($asked[$name]) ? translate($says) : null, without: $this->without(asked: $asked, names: [$name]));
        }
        $stars = RatingFilter::starsAskedFor($asked['min_rating'] ?? null);
        $add(says: $stars === null ? null : strtr(translate('from_:stars_stars'), [':stars' => $stars]), without: $this->without(asked: $asked, names: ['min_rating']));
        $codes = array_values(array_filter((array) ($asked['color_ids'] ?? []), 'is_string'));
        $names = $codes === [] ? [] : Color::whereIn('code', $codes)->pluck('name', 'code');
        foreach ($codes as $code) {
            $add(says: $names[$code] ?? null, without: ['color_ids' => array_values(array_diff($codes, [$code]))] + $asked);
        }
        $options = array_values(array_filter((array) ($asked['attribute_options'] ?? []), 'is_string'));
        foreach ($options as $option) {
            $add(says: explode(':', $option, 2)[1] ?? null, without: ['attribute_options' => array_values(array_diff($options, [$option]))] + $asked);
        }
        $numbers = array_values(array_filter((array) ($asked['fact_choices'] ?? []), 'is_numeric'));
        foreach (app(ProductFacts::class)->namesOf(choices: $numbers) as $id => $name) {
            $add(says: $name, without: ['fact_choices' => array_values(array_diff($numbers, [$id]))] + $asked);
        }
        $add(says: $this->priceSaid(asked: $asked), without: $this->without(asked: $asked, names: ['min_price', 'max_price']));

        return $chosen;
    }

    /** The same list as it is before anything was chosen; its order stays. */
    public function addressWithoutAny(Request $request): string
    {
        return $this->address(request: $request, asked: $this->without(asked: $this->asked(request: $request), names: [...self::NAMES, 'search']));
    }

    /** The same list with this chosen as well, in place of what stands under the names of $instead. */
    public function addressWith(Request $request, array $chosen, array $instead = []): string
    {
        return $this->address(request: $request, asked: $chosen + $this->without(asked: $this->asked(request: $request), names: [...$instead, ...array_keys($chosen)]));
    }

    /** @return array<string, mixed> */
    private function asked(Request $request): array
    {
        parse_str((string) $request->server('QUERY_STRING'), $asked);

        return array_filter($asked, static fn (mixed $value): bool => $value !== '' && $value !== null && $value !== []);
    }

    private function priceSaid(array $asked): ?string
    {
        $from = PriceFilter::askedFor($asked['min_price'] ?? null);
        $to = PriceFilter::askedFor($asked['max_price'] ?? null);
        $written = static fn (float|int $amount): string => setCurrencySymbol(amount: $amount, currencyCode: getCurrencyCode(type: 'web'), type: 'web');

        return match (true) {
            ($from ?? 0) > 0 && $to !== null => strtr(translate('from_a_price_to_a_price'), [':from' => $written($from), ':to' => $written($to)]),
            ($from ?? 0) > 0 => strtr(translate('from_a_price'), [':from' => $written($from)]),
            $to !== null => strtr(translate('up_to_a_price'), [':to' => $written($to)]),
            default => null,
        };
    }

    private function without(array $asked, array $names): array
    {
        return array_diff_key($asked, array_flip($names));
    }

    private function address(Request $request, array $asked): string
    {
        $words = http_build_query(array_diff_key($asked, ['page' => 0]));

        return $request->url() . ($words === '' ? '' : '?' . $words);
    }
}
