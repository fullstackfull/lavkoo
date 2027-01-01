<?php

namespace App\Services\ProductCards;

use App\Models\Product;

/** Which size or colour of one seller is which of another. Equal words are matched by themselves, whatever their order and letters; the rest a person matches. */
final class VariantsOfACard
{
    /** @return list<string> */
    public static function of(?Product $product): array
    {
        return array_values(array_map(static fn (array $variant): string => (string) $variant['type'], self::rowsOf(product: $product)));
    }

    /** @return list<array{type: string, price: float, qty: int}> */
    public static function rowsOf(?Product $product): array
    {
        $rows = json_decode((string) $product?->variation, true);

        return array_values(array_map(
            static fn (array $row): array => ['type' => (string) $row['type'], 'price' => (float) ($row['price'] ?? 0), 'qty' => (int) ($row['qty'] ?? 0)],
            array_filter(is_array($rows) ? $rows : [], static fn (mixed $row): bool => is_array($row) && filled($row['type'] ?? null)),
        ));
    }

    /**
     * @param list<string> $ofTheCard
     * @param array<int|string, mixed>|null $chosen what a person matched, by the place of the variant on the card
     * @return array<string, string> the variant of the card => the one of this product
     */
    public static function matched(array $ofTheCard, Product $product, ?array $chosen = null): array
    {
        $own = self::of(product: $product);
        $byWords = [];
        foreach ($own as $variant) {
            $byWords[self::words(variant: $variant)] ??= $variant;
        }

        $matched = [];
        foreach ($ofTheCard as $place => $variant) {
            $answer = $chosen === null || !array_key_exists($place, $chosen) ? ($byWords[self::words(variant: $variant)] ?? null) : $chosen[$place];
            if (is_string($answer) && in_array($answer, $own, true) && !in_array($answer, $matched, true)) {
                $matched[$variant] = $answer;
            }
        }

        return $matched;
    }

    private static function words(string $variant): string
    {
        $words = array_filter(array_map(static fn (string $word): string => (string) preg_replace('/\s+/u', '', $word), explode('-', mb_strtolower($variant))), static fn (string $word): bool => $word !== '');
        sort($words);

        return implode('-', $words);
    }
}
