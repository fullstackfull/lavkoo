<?php

namespace App\Services\Wholesale;

/** The three switches of the wholesale prices. Each is off until somebody of the shop turns it on. */
final class WholesaleSettings
{
    public const STATUS = 'wholesale_status';

    public const BY_SELLERS = 'wholesale_by_sellers_status';

    public const COUPONS = 'wholesale_coupons_status';

    public const PERMISSION = 'wholesale';

    public const TABLES = ['wholesale_groups', 'wholesale_members', 'wholesale_requests', 'wholesale_prices', 'wholesale_order_lines'];

    public function areOn(): bool
    {
        return (bool) getWebConfig(name: self::STATUS);
    }

    /** Whether a seller may have prices of their own for the groups. */
    public function sellersMaySetThem(): bool
    {
        return $this->areOn() && (bool) getWebConfig(name: self::BY_SELLERS);
    }

    /** Whether a coupon is taken off goods that were sold at the price of a group. */
    public function takeCoupons(): bool
    {
        return (bool) getWebConfig(name: self::COUPONS);
    }
}
