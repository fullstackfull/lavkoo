<?php

namespace App\Services\Seo;

/** What stands in the place of each {word} of a pattern, said in words: for the example beside the form, and for a pattern that is read and not written. */
class WordsOfAPattern
{
    /** @return array<string, string> every word {@see SeoTemplateRenderer::AVAILABLE_VARIABLES} offers, by its name in the pattern */
    public static function inWords(): array
    {
        return [
            'name' => translate('name_of_the_product'),
            'product_name' => translate('name_of_the_product'),
            'brand_name' => translate('name_of_the_brand'),
            'category_name' => translate('name_of_the_section'),
            'parent_category_name' => translate('the_section_above_it'),
            'vendor_name' => translate('name_of_the_vendor'),
            'shop_name' => translate('name_of_the_vendors_shop'),
            'page_title' => translate('title_of_the_page'),
            'blog_title' => translate('title_of_the_article'),
            'author_name' => translate('name_of_the_writer'),
            'store_name' => translate('name_of_the_store'),
            'store_tagline' => translate('the_line_below_the_name'),
            'price' => translate('the_price'),
            'sku' => translate('the_code_of_the_product'),
        ];
    }

    /** A pattern taken apart. @return list<array{word: string, isFilledIn: bool}> in the order they are read */
    public static function partsOf(?string $pattern): array
    {
        $names = self::inWords();
        $parts = preg_split('/(\{[a-z0-9_]+\})/i', (string) $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(static function (string $part) use ($names): array {
            $name = strtolower(trim($part, '{}'));
            $isFilledIn = $part !== $name && str_starts_with($part, '{');

            return ['word' => $isFilledIn ? ($names[$name] ?? $part) : $part, 'isFilledIn' => $isFilledIn];
        }, $parts);
    }
}
