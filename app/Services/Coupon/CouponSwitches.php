<?php

namespace App\Services\Coupon;

use App\Services\Commerce\CampaignCoupons;
use App\Services\Platform\Policy;

/**
 * The switches of the coupons which the panel may change, each read here and nowhere else, so the website, both apps and the tills stop together.
 *
 * What the owner decides in the panel is obeyed first. Where nothing was decided there, the server's own setting stands as it always did.
 */
final class CouponSwitches
{
    /** A coupon may be for chosen products, categories or brands. */
    public const CHOSEN_ITEMS = 'coupons_for_chosen_items';

    /** A coupon a campaign names works only while the campaign runs. */
    public const OF_CAMPAIGNS = 'coupons_of_campaigns';

    /** A coupon may be used so many times in all, and give away so much and no more; and how often one customer used it is counted under a lock. */
    public const LIMITS = 'coupons_have_limits';

    /** The setting of the server behind each. */
    public const ON_THE_SERVER = [
        self::CHOSEN_ITEMS => CouponEligibleItems::SETTING,
        self::OF_CAMPAIGNS => CampaignCoupons::SETTING,
        self::LIMITS => CouponAllowance::SETTING,
    ];

    public static function isOn(string $switch): bool
    {
        return (bool) app(Policy::class)->get($switch);
    }

    /** What stands while the owner has not decided. Asked by {@see Policy}, so the page shows what the shop really does. */
    public static function untilTheOwnerDecides(string $switch): bool
    {
        return (bool) config(self::ON_THE_SERVER[$switch]);
    }
}
