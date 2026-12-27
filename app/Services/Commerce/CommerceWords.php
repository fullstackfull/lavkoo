<?php

namespace App\Services\Commerce;

/** The words the campaign, collection, segment and experiment screens build their rows from, in the language of the panel. */
final class CommerceWords
{
    private const WORDS = [
        'hero', 'top', 'middle', 'bottom', 'hero_banner', 'promotional_banner', 'banner_strip', 'product_slider', 'flash_deal', 'spacer', 'featured',
        'best_selling', 'new_arrival', 'top_rated', 'collection', 'title', 'subtitle', 'image', 'link', 'button_text', 'collection_id', 'limit', 'height',
        'style', 'columns', 'price', 'stock', 'discount', 'category', 'brand', 'created_at', 'rating', 'sales_30d', 'views_30d', 'carted_30d',
        'wishlist_count', 'orders_count', 'days_since_last_order', 'days_since_registration', 'total_spent', 'equals', 'not_equals', 'greater_than',
        'greater_than_or_equal', 'less_than', 'less_than_or_equal', 'between', 'in', 'not_in', 'within_last_days', 'product',
    ];

    /** @return array<string, string> the word of the code, and what a person reads */
    public static function all(): array
    {
        return array_combine(self::WORDS, array_map(self::of(...), self::WORDS));
    }

    public static function of(?string $word): string
    {
        return in_array($word, self::WORDS, true) ? translate('commerce_word_' . $word) : str_replace('_', ' ', (string) $word);
    }
}
