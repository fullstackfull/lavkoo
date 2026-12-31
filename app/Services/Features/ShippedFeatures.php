<?php

namespace App\Services\Features;

/**
 * The features a shop may ship with switched on. What the owner decided in the panel is obeyed first; where nothing was decided, the profile of the shop says it
 * (`config/home.php`), and what neither names is off.
 */
final class ShippedFeatures
{
    /** The address is written, the way to pay chosen and the order made on one page of the customers' app. */
    public const ORDER_ON_ONE_PAGE = 'order_on_one_page';

    /** While the shop sells alone, a seller who has open orders, refunds or money left may sign in and finish them ({@see \App\Services\Marketplace\WorkLeftOfASeller}). */
    public const SELLERS_FINISH_THEIR_WORK = 'sellers_finish_their_work';

    public static function isOn(string $feature): bool
    {
        return FeatureSwitch::shipped($feature)->stands()[0];
    }

    public static function untilTheOwnerDecides(string $feature): bool
    {
        return in_array($feature, (array) config('home.features'), true);
    }
}
