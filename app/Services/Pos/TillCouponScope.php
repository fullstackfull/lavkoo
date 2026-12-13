<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;

/**
 * Which coupons a till may spend, and whose they have to be.
 *
 * The rule has two halves and the two panels each wrote both of them out. The admin till looks a code up among the coupons
 * `added_by` the admin; the vendor till looks among those whose `coupon_bearer` is `seller` -- who CARRIES the discount, which
 * is not the same question as who added it -- and then asks in its own code whether the coupon's `seller_id` is 0, meaning
 * every seller's, or the signed-in seller's own. Neither half is a lookup the other can make, so both are kept exactly as they
 * were and this class is where they are said.
 *
 * `Pos\TheTwoTillsTakeACouponAlikeTest` drives both halves from both tills: a seller's coupon is no coupon at the admin till,
 * and another seller's is no coupon at a vendor till.
 *
 * {@see TillProductScope} is the same shape for whose goods a till may sell.
 */
final class TillCouponScope
{
    /**
     * @return array<string, mixed> the lookup filters that find the coupons of this panel
     */
    public static function filtersOf(LedgerActor $panel): array
    {
        return $panel === LedgerActor::Seller
            ? ['coupon_bearer' => 'seller']
            : ['added_by' => 'admin'];
    }

    /**
     * Whether a coupon that was found is one this till may spend.
     *
     * Only the vendor panel asks: the admin till's lookup has already settled it.
     */
    public static function isFor(LedgerActor $panel, mixed $coupon): bool
    {
        return $panel !== LedgerActor::Seller
            || $coupon['seller_id'] == '0'
            || $coupon['seller_id'] == auth('seller')->id();
    }
}
