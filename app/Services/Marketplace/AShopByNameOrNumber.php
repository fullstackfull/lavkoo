<?php

namespace App\Services\Marketplace;

use App\Models\Shop;
use Illuminate\Support\Facades\Schema;

/** Which shop somebody means who wrote its number or its name into a filter: the shop of exactly that name, else the first whose name has these words. */
final class AShopByNameOrNumber
{
    /** The number no shop has: a name nobody has leaves the list empty instead of showing the things of every shop. */
    public const NOBODY = -1;

    public static function meantBy(mixed $words): ?int
    {
        $words = is_scalar($words) ? trim((string) $words) : '';
        if ($words === '') {
            return null;
        }
        if (ctype_digit($words)) {
            return (int) $words;
        }
        if (! Schema::hasTable('shops')) {
            return self::NOBODY;
        }

        $shop = Shop::query()->where('name', $words)->value('seller_id')
            ?? Shop::query()->where('name', 'like', '%' . addcslashes($words, '%_\\') . '%')->orderBy('name')->value('seller_id');

        return $shop === null ? self::NOBODY : (int) $shop;
    }
}
