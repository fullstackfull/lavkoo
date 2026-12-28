<?php

namespace App\Services\Marketplace;

use App\Models\Seller;
use App\Models\Shop;

/**
 * What the shops of a page of the marketplace desk are called, read once for the whole page: the name of the shop, the name of its seller where a
 * shop has none, and its mark. The number stays beside the name, because two shops may be called the same.
 * A shop that was closed keeps its name here: what it was paid does not go with it.
 */
final class ShopsByName
{
    /**
     * @param iterable<int|string|null> $sellerIds
     * @return array<int, array{name: string, logo: ?string}>
     */
    public static function of(iterable $sellerIds): array
    {
        $ids = collect($sellerIds)->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        $shops = Shop::query()->whereIn('seller_id', $ids)->get(['id', 'seller_id', 'name', 'image', 'image_storage_type'])->keyBy('seller_id');
        $people = Seller::withTrashed()->whereIn('id', $ids)->get(['id', 'f_name', 'l_name'])->keyBy('id');
        $named = [];

        foreach ($ids as $id) {
            $name = trim((string) ($shops[$id]->name ?? '')) ?: trim(($people[$id]->f_name ?? '') . ' ' . ($people[$id]->l_name ?? ''));
            $picture = $shops[$id]->image_full_url['path'] ?? null;
            $named[$id] = ['name' => $name !== '' ? $name : '#' . $id, 'logo' => is_string($picture) && $picture !== '' ? $picture : null];
        }

        return $named;
    }
}
