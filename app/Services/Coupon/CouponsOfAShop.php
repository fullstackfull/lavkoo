<?php

namespace App\Services\Coupon;

use App\Models\Coupon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whose a coupon is, for the shop that looks at it: the shop's own, or the platform's (GCC-17).
 *
 * A shop's own coupon is one the shop ADDED, that still NAMES it, and that it PAYS for. An administrator may edit any coupon, so a coupon a
 * shop made can be sent to every shop or taken over by the platform, and it is not the shop's to change any more. While the setting is on,
 * the panel and the seller app list, search, export, open, edit, switch and delete the shop's own coupons and no other; the platform's that
 * apply to the shop stand apart from them, to be read, with who pays for each -- the shop may be the one who does, so they are not hidden.
 *
 * Off, as it ships, both surfaces keep the answers they give today, which are not the same on both.
 */
final class CouponsOfAShop
{
    public const SETTING = 'gcc.seller.sees_only_its_own_coupons';

    public static function areKeptApart(): bool
    {
        return (bool) config(self::SETTING, false);
    }

    /** @return array<string, int|string> the three things that make a coupon the shop's own */
    public static function whatMakesOneItsOwn(int|string $sellerId): array
    {
        return ['added_by' => 'seller', 'coupon_bearer' => 'seller', 'seller_id' => $sellerId];
    }

    /**
     * Keeps the coupons the shop's own list holds: its own, or while they are not kept apart, those and every one sent to all shops.
     *
     * @param Builder<Coupon> $coupons
     * @return Builder<Coupon>
     */
    public static function narrowToItsList(Builder $coupons, int|string $sellerId): Builder
    {
        return self::areKeptApart()
            ? $coupons->where(self::whatMakesOneItsOwn(sellerId: $sellerId))
            : $coupons->whereIn('seller_id', ['0', $sellerId]);
    }

    /**
     * The platform's coupons that apply to the shop now or from a day to come. Empty while they are not kept apart: they stand in the list.
     *
     * @return Collection<int, Coupon>
     */
    public static function ofThePlatform(int|string $sellerId): Collection
    {
        if (!self::areKeptApart()) {
            return new Collection();
        }

        return Coupon::query()
            ->whereIn('seller_id', ['0', $sellerId])
            ->whereNot(static fn (Builder $own): Builder => $own->where(self::whatMakesOneItsOwn(sellerId: $sellerId)))
            ->where('status', 1)
            ->whereDate('expire_date', '>=', today())
            ->latest('id')
            ->get();
    }
}
