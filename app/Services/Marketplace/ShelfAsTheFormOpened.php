<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * The shelf a product form was opened with, which tells a count somebody typed from one that only stood in the box.
 *
 * The panels post it with the form. An app that does not send it yet is answered from what the server last gave that shop to edit.
 */
final class ShelfAsTheFormOpened
{
    public const FIELD = 'opened_shelf';

    private const REMEMBERED_FOR_HOURS = 24;

    /** What the form carries along, as text. */
    public static function of(Product $product): string
    {
        return json_encode(self::countsOf(product: $product));
    }

    /** For an app that posts no shelf of its own. */
    public static function remember(Product $product, int|string $sellerId): void
    {
        Cache::put(self::key(productId: $product->id, sellerId: $sellerId), self::countsOf(product: $product), now()->addHours(self::REMEMBERED_FOR_HOURS));
    }

    /** @return array<string, int>|null by variant, and '' for the total */
    public static function postedWith(object $form, Product $product): ?array
    {
        $sent = self::sentWith(form: $form);
        if ($sent !== null) {
            return $sent;
        }

        $sellerId = data_get($form['seller'] ?? null, 'id');

        return $sellerId === null ? null : Cache::get(self::key(productId: $product->id, sellerId: $sellerId));
    }

    /** @return array<string, int>|null what the screen itself says it was opened with */
    public static function sentWith(object $form): ?array
    {
        $sent = $form[self::FIELD] ?? null;
        $counts = is_string($sent) ? json_decode($sent, true) : $sent;

        return is_array($counts) && $counts !== [] ? array_map(intval(...), array_filter($counts, is_numeric(...))) : null;
    }

    /** @return array<string, int> */
    public static function countsOf(Product $product): array
    {
        $variations = json_decode((string) $product->getRawOriginal('variation'), true);
        $kinds = array_column(array_filter(is_array($variations) ? $variations : [], is_array(...)), 'qty', 'type');

        return ['' => (int) $product->getRawOriginal('current_stock')] + array_map(intval(...), $kinds);
    }

    private static function key(int|string $productId, int|string $sellerId): string
    {
        return "shelf_as_opened:{$sellerId}:{$productId}";
    }
}
