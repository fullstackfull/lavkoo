<?php

namespace App\Services\Theme;

use App\Models\Attribute;
use App\Models\Product;
use App\Services\Checkout\WholeCoins;

/**
 * What the look of the shop shows beside the choices on a product's page: its shades in a list of their own, and what each option costs. Both are read from the
 * product as it stands, and priced as the page prices the choice once it is made.
 */
final class ProductChoices
{
    /** As many shades as the line on the page shows before the rest is counted. */
    public const ON_THE_LINE = 7;

    public function __construct(private readonly StorefrontThemeRenderer $renderer)
    {
    }

    /** Whether the shades stand on one line, with the rest in a list. As many as the line holds need none. */
    public function listsShades(Product $product): bool
    {
        return $this->chosen('page_shades') === 'sheet' && count($this->codes(product: $product)) > self::ON_THE_LINE;
    }

    public function pricesOptions(Product $product): bool
    {
        return $this->chosen('option_prices') === 'inside' && $this->kinds(product: $product) !== [] && $this->variants(product: $product) !== [];
    }

    /** @return list<array{code: string, name: string, picture: ?string}> */
    public function shades(Product $product): array
    {
        $pictures = [];
        foreach ($product->color_images_full_url as $picture) {
            if ($picture['color'] && $picture['image_name']['status'] === 200) {
                $pictures[$this->bare($picture['color'])] = $picture['image_name']['path'];
            }
        }

        return array_map(fn (string $code): array => [
            'code' => $code,
            'name' => (string) getColorNameByCode(code: $code),
            'picture' => $pictures[$this->bare($code)] ?? null,
        ], $this->codes(product: $product));
    }

    /**
     * What the page needs to answer "what does this one cost" as the choice changes. A variant is found by the name the basket finds it by: the name of its colour
     * and then its options, without their spaces, and is there where so many of it are left.
     *
     * @return array{names: array<string, string>, kinds: list<string>, variants: array<string, array{price: string, before: ?string, is_there: bool}>, any: ?array{price: string, before: ?string, is_there: bool}}
     */
    public function toTell(Product $product, int $quantity = 1): array
    {
        $variants = $this->variants(product: $product, quantity: $quantity);

        return [
            'names' => array_column($this->shades(product: $product), 'name', 'code'),
            'kinds' => $this->kinds(product: $product),
            'variants' => $variants,
            'any' => $variants === [] ? $this->priced(product: $product, price: (float) $product->unit_price, stock: (int) $product->current_stock, quantity: $quantity) : null,
        ];
    }

    /**
     * What each kind of choice is called in the language of the reader, by the name the basket knows it by. The product keeps the title it was written with; the
     * attribute it came from has it in the other languages, as long as it is still called the same.
     *
     * @return array<string, string>
     */
    public function namesOfKinds(Product $product): array
    {
        $titles = array_column(json_decode($product->choice_options ?? '[]') ?: [], 'title', 'name');
        if ($titles === []) {
            return [];
        }

        $numbers = array_map(static fn (string $kind): int => (int) str_replace('choice_', '', $kind), array_keys($titles));
        $attributes = Attribute::query()->whereIn('id', $numbers)->get()->keyBy(static fn (Attribute $attribute): string => 'choice_' . $attribute->id);

        foreach ($titles as $kind => $title) {
            $attribute = $attributes->get($kind);
            $titles[$kind] = $attribute?->name === $title ? ($attribute->translations->firstWhere('key', 'name')?->value ?: $title) : $title;
        }

        return $titles;
    }

    /** @return array<string, array{price: string, before: ?string, is_there: bool}> */
    private function variants(Product $product, int $quantity = 1): array
    {
        $variants = [];
        foreach (json_decode($product->variation ?? '[]') ?: [] as $variant) {
            $variants[$variant->type] = $this->priced(product: $product, price: (float) $variant->price, stock: (int) $variant->qty, quantity: $quantity, variant: $variant->type);
        }

        return $variants;
    }

    /** @return array{price: string, before: ?string, is_there: bool} */
    private function priced(Product $product, float $price, int $stock, int $quantity, ?string $variant = null): array
    {
        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price, variant: $variant, quantity: $quantity);

        return [
            'price' => webCurrencyConverter(amount: $price - WholeCoins::of(amount: $discount)),
            'before' => $discount > 0 ? webCurrencyConverter(amount: $price) : null,
            'is_there' => $product->product_type !== 'physical' || $stock >= $quantity,
        ];
    }

    /** @return list<string> */
    private function codes(Product $product): array
    {
        return array_values(json_decode($product->colors ?? '[]') ?: []);
    }

    /** @return list<string> */
    private function kinds(Product $product): array
    {
        return array_column(json_decode($product->choice_options ?? '[]') ?: [], 'name');
    }

    private function chosen(string $component): ?string
    {
        return $this->renderer->look()['components'][$component] ?? null;
    }

    private function bare(string $code): string
    {
        return strtolower(ltrim($code, '#'));
    }
}
