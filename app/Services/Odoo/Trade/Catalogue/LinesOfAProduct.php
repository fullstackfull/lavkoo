<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Color;
use App\Models\DigitalProductVariation;
use App\Models\Product;
use App\Services\Money\DecimalAmount;

/**
 * Reads the variants of a product with the value of every attribute each stands for.
 *
 * The shop keeps a variant as one joined word (`Black-XL`), so the word is built again from the colours and choices of the product and compared: a word cut at its dashes would read
 * `T-Shirt` as two values.
 */
final class LinesOfAProduct
{
    public const COLOURS = 'colours';

    public const DIGITAL_KINDS = 'digital_kinds';

    private const MOST = 5000;

    /** @return list<Line>|null null where a variant belongs to no choice of the product, or two are written the same: nobody can say which is which */
    public function of(Product $product): ?array
    {
        $own = new Line(key: '', sku: self::text($product->code), price: self::amount($product->getRawOriginal('unit_price') ?? $product->unit_price));
        if ($product->product_type === 'digital') {
            $kinds = DigitalProductVariation::where('product_id', $product->id)->orderBy('id')->get(['variant_key', 'sku', 'price']);

            return $kinds->isEmpty() ? [$own] : $kinds->map(static fn (DigitalProductVariation $kind): Line => new Line(
                key: (string) $kind->variant_key, sku: self::text($kind->sku), price: self::amount($kind->price), values: [self::DIGITAL_KINDS => (string) $kind->variant_key],
            ))->all();
        }
        $variants = self::list($product->variation);
        if ($variants === []) {
            return [$own];
        }

        return $this->read(variants: $variants, choices: $this->choicesOf($product));
    }

    /** @return array<string, list<string>> attribute => its values, in the order the shop joins them */
    public function choicesOf(Product $product): array
    {
        $colours = array_values(array_filter(self::list($product->colors), is_string(...)));
        $choices = $colours === [] ? [] : [self::COLOURS => $colours];
        foreach (self::list($product->choice_options) as $choice) {
            $attribute = str_replace('choice_', '', (string) ($choice['name'] ?? ''));
            $options = array_values(array_filter((array) ($choice['options'] ?? []), is_scalar(...)));
            if ($attribute !== '' && $options !== []) {
                $choices[$attribute] = array_map(static fn (mixed $option): string => trim((string) $option), $options);
            }
        }

        return $choices;
    }

    /** @param array<string, list<string>> $choices @return array<string, array<string, string>>|null the joined word => its values */
    public function wordsOf(array $choices): ?array
    {
        $names = isset($choices[self::COLOURS]) ? Color::whereIn('code', $choices[self::COLOURS])->pluck('name', 'code')->all() : [];
        $words = [[[], []]];
        foreach ($choices as $attribute => $values) {
            if (count($words) * count($values) > self::MOST) {
                return null;
            }
            $longer = [];
            foreach ($words as [$parts, $chosen]) {
                foreach ($values as $value) {
                    $word = $attribute === self::COLOURS ? ($names[$value] ?? str_replace(' ', '', $value)) : str_replace(' ', '', $value);
                    $longer[] = [[...$parts, $word], $chosen + [(string) $attribute => $value]];
                }
            }
            $words = $longer;
        }
        $read = [];
        foreach ($words as [$parts, $chosen]) {
            $word = implode('-', $parts);
            if (isset($read[$word])) {
                return null;
            }
            $read[$word] = $chosen;
        }

        return $read;
    }

    /** @return list<array<string, mixed>>|list<mixed> */
    public static function list(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : $json;

        return is_array($list) ? array_values($list) : [];
    }

    /** @param list<array<string, mixed>> $variants @param array<string, list<string>> $choices @return list<Line>|null */
    private function read(array $variants, array $choices): ?array
    {
        $words = $this->wordsOf($choices);
        $lines = [];
        foreach ($variants as $variant) {
            $key = (string) ($variant['type'] ?? '');
            if ($words === null || $key === '' || !isset($words[$key]) || isset($lines[$key])) {
                return null;
            }
            $lines[$key] = new Line(key: $key, sku: self::text($variant['sku'] ?? null), price: self::amount($variant['price'] ?? null), values: array_map(strval(...), $words[$key]));
        }

        return array_values($lines);
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }

    private static function amount(mixed $value): string
    {
        return DecimalAmount::canonical(is_scalar($value) && !is_bool($value) ? $value : null) ?? '';
    }
}
