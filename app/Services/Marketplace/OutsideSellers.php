<?php

namespace App\Services\Marketplace;

use App\Models\Shop;

/**
 * Whether other sellers sell in this shop, or the shop alone. The owner decides it on the page of the business settings and no code writes it.
 *
 * Off closes the doors of the sellers and hides their shops. It deletes nothing: their orders, their money and their accounts stay where they are, and the
 * administration reaches all of them as before.
 */
final class OutsideSellers
{
    public const SETTING = 'business_mode';

    public const ALONE = 'single';

    public static function areOff(): bool
    {
        return getWebConfig(name: self::SETTING) === self::ALONE;
    }

    /** Whether customers are shown no page of this shop now. The shop's own is always there. */
    public static function hides(?Shop $shop): bool
    {
        return $shop !== null && $shop['author_type'] !== 'admin' && self::areOff();
    }

    /** What anybody is told who knocks at a closed door. */
    public static function said(): string
    {
        return translate('this_shop_has_no_outside_sellers_now');
    }
}
