<?php

namespace App\Services\Theme;

use App\Models\Product;
use Illuminate\Support\Carbon;

/**
 * What the look of the shop lets a product's card show beside its name and price. It reads the product as it stands and asks no other table.
 */
final class ProductCard
{
    /** As many as a finger can choose between on the narrowest card. The others are in the quick view. */
    public const SHADES_TO_PICK = 3;

    public const MOST_PICTURES = 5;

    public const MOST_SIGNS = 2;

    private const SIGNS = 'theme.product_signs';

    public function __construct(private readonly StorefrontThemeRenderer $renderer)
    {
    }

    public function choice(string $component): ?string
    {
        return $this->renderer->look()['components'][$component] ?? null;
    }

    public static function isSoldOut(Product $product): bool
    {
        return $product->product_type === 'physical' && $product->current_stock <= 0;
    }

    /**
     * The colours to choose from, each with its own picture where the shop has one. One colour is no choice, and what is sold out offers none.
     *
     * @return array{drawn: list<array{code: string, name: string, picture: ?string}>, more: int}
     */
    public function shadesToPick(Product $product): array
    {
        $codes = self::isSoldOut(product: $product) ? [] : (json_decode($product->colors ?? '[]') ?: []);
        if (count($codes) < 2) {
            return ['drawn' => [], 'more' => 0];
        }

        $drawn = array_slice(array: preg_grep(pattern: '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', array: $codes), offset: 0, length: self::SHADES_TO_PICK);
        $pictures = $this->picturesOfShades(product: $product);

        return [
            'drawn' => array_map(static fn (string $code): array => [
                'code' => $code,
                'name' => getColorNameByCode(code: $code) ?: $code,
                'picture' => $pictures[strtolower(ltrim($code, '#'))] ?? null,
            ], $drawn),
            'more' => count($codes) - count($drawn),
        ];
    }

    /**
     * The further pictures of a product, after the one its card opens with, where the look lets them be swiped.
     *
     * @return list<string>
     */
    public function furtherPictures(Product $product): array
    {
        if ($this->choice(component: 'card_pictures') !== 'swipe') {
            return [];
        }
        $drawn = [$product->thumbnail];
        $further = [];
        foreach ($product->images_full_url as $picture) {
            if ($picture['status'] === 200 && ! in_array(needle: $picture['key'], haystack: $drawn, strict: true)) {
                $drawn[] = $picture['key'];
                $further[] = $picture['path'];
            }
        }

        return array_slice(array: $further, offset: 0, length: self::MOST_PICTURES - 1);
    }

    /**
     * The signs a merchant wrote for this product, in their order. They inform and nothing else: no price and no basket reads them.
     *
     * @return list<array{id: int|string, text: string, tone: string}>
     */
    public function signsOn(Product $product): array
    {
        $signs = $this->signsOfTheShop();
        if ($signs === []) {
            return [];
        }
        $departments = array_column(json_decode($product->category_ids ?? '[]', associative: true) ?: [], 'id');
        $isMeant = static fn (array $sign): bool => self::names(ids: $sign['product_ids'], id: $product->id)
            || self::names(ids: $sign['brand_ids'], id: $product->brand_id)
            || array_filter($departments, static fn (int|string $department): bool => self::names(ids: $sign['category_ids'], id: $department)) !== [];

        return array_slice(array: array_values(array_filter($signs, $isMeant)), offset: 0, length: self::MOST_SIGNS);
    }

    /** @return list<array<string, mixed>> every sign that runs now, read once for all the cards of a page */
    public function signsOfTheShop(): array
    {
        $request = request();
        if (! $request->attributes->has(self::SIGNS)) {
            $sections = array_filter(
                $this->renderer->sectionsFor('header') ?? [],
                static fn (array $section): bool => $section['type'] === 'product_signs' && ($section['settings']['visible'] ?? true) !== false,
            );
            $signs = [];
            foreach (array_merge(...array_values(array_column($sections, 'blocks'))) as $position => $block) {
                $signs[] = ['id' => $block['id'] ?? "sample-{$position}"] + $block['settings'];
            }
            $request->attributes->set(self::SIGNS, array_values(array_filter($signs, self::runsNow(...))));
        }

        return $request->attributes->get(self::SIGNS);
    }

    private static function runsNow(array $sign): bool
    {
        return trim((string) $sign['text']) !== ''
            && (empty($sign['starts_on']) || Carbon::parse($sign['starts_on'])->isPast())
            && (empty($sign['ends_on']) || Carbon::parse($sign['ends_on'])->isFuture());
    }

    private static function names(?string $ids, int|string|null $id): bool
    {
        return $id !== null && in_array(needle: (string) $id, haystack: explode(',', (string) $ids), strict: true);
    }

    /** @return array<string, string> the address of a picture by the code of its colour, without the sign before it */
    private function picturesOfShades(Product $product): array
    {
        $pictures = [];
        foreach ($product->color_images_full_url as $picture) {
            if ($picture['color'] && $picture['image_name']['status'] === 200) {
                $pictures[strtolower(ltrim($picture['color'], '#'))] = $picture['image_name']['path'];
            }
        }

        return $pictures;
    }
}
