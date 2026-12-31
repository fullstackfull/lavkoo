<?php

namespace App\Services\Storefront;

use App\Models\Attribute;
use App\Models\Color;
use App\Models\Product;
use App\Services\Catalogue\ProductFacts;
use App\Services\Catalogue\ProductFilters;
use Illuminate\Support\Collection;

/** What products say of themselves, line by line beside each other. A line nobody of them has an answer for is not drawn. */
final class ComparedProducts
{
    public const SETTING = 'product_compare_status';

    public function __construct(private readonly ProductFacts $facts)
    {
    }

    public function isOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING);
    }

    /** @param Collection<int, Product> $products @return list<array{name: string, says: list<string>}> */
    public function lines(Collection $products): array
    {
        $products = $products->values();
        $shades = Color::query()->whereIn('code', $products->flatMap(static fn (Product $product): array => self::codesOf(product: $product))->unique())->pluck('name', 'code');
        $options = $products->map(static fn (Product $product): array => ProductFilters::optionsOf(choiceOptions: $product->choice_options));
        $told = $products->map(fn (Product $product): Collection => collect($this->facts->of(product: $product))->keyBy('id'));

        $lines = [
            $this->line(name: translate('brand'), says: $products->map(static fn (Product $product): string => getWebConfig(name: 'product_brand') ? (string) $product->brand?->name : '')),
            $this->line(name: translate('availability'), says: $products->map(static fn (Product $product): string => translate($product->product_type === 'digital' || $product->current_stock > 0 ? 'available_now' : 'out_of_stock'))),
            $this->line(name: translate('shade'), says: $products->map(static fn (Product $product): string => $shades->only(self::codesOf(product: $product))->implode('، '))),
        ];
        foreach (Attribute::query()->whereIn('id', $options->flatMap(static fn (array $ofOne): array => array_keys($ofOne))->unique())->get() as $attribute) {
            $lines[] = $this->line(name: (string) $attribute->name, says: $options->map(static fn (array $ofOne): string => implode('، ', $ofOne[$attribute->id] ?? [])));
        }
        foreach ($told->flatMap(static fn (Collection $ofOne): array => $ofOne->values()->all())->unique('id') as $fact) {
            $lines[] = $this->line(name: $fact['name'], says: $told->map(static fn (Collection $ofOne): string => implode('، ', array_filter([$ofOne[$fact['id']]['text'] ?? '', ...array_column($ofOne[$fact['id']]['choices'] ?? [], 'name')]))));
        }
        $lines[] = $this->line(name: translate('seller'), says: $products->map(static fn (Product $product): string => getWebConfig(name: 'business_mode') === 'multi' ? (string) ($product->added_by === 'seller' ? $product->seller?->shop?->name : getInHouseShopConfig(key: 'name')) : ''));

        return array_values(array_filter($lines, static fn (array $line): bool => implode('', $line['says']) !== ''));
    }

    /** @param Collection<int, string> $says @return array{name: string, says: list<string>} */
    private function line(string $name, Collection $says): array
    {
        return ['name' => $name, 'says' => $says->values()->all()];
    }

    /** @return list<string> */
    private static function codesOf(Product $product): array
    {
        return array_values(array_filter((array) json_decode((string) $product->colors, true), is_string(...)));
    }
}
