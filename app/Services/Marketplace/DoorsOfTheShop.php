<?php

namespace App\Services\Marketplace;

use App\Services\Pos\UnsentSaleWriteOff;

/**
 * What a role of a shop may do, told as people tell it: the doors it opens and what it may do behind them.
 *
 * It only names. Which keys there are is decided by {@see SellerPermissionService::catalog()}, and what each of them allows by the services that ask for it.
 */
final class DoorsOfTheShop
{
    /** @return array{name: string, icon: string} */
    public static function door(string $group): array
    {
        return match ($group) {
            'products' => ['name' => translate('products'), 'icon' => 'catalog'],
            'orders' => ['name' => translate('orders'), 'icon' => 'orders'],
            'inventory' => ['name' => translate('door_of_the_stock'), 'icon' => 'warehouse'],
            'promotions' => ['name' => translate('offers_and_coupons'), 'icon' => 'marketing'],
            'finance' => ['name' => translate('finance'), 'icon' => 'wallet'],
            'reviews' => ['name' => translate('reviews'), 'icon' => 'star'],
            'settings' => ['name' => translate('settings'), 'icon' => 'settings'],
            default => ['name' => translate($group), 'icon' => 'grid'],
        };
    }

    public static function right(string $key): string
    {
        return match ($key) {
            'products.view' => translate('may_look_at_the_products'),
            'products.manage' => translate('may_add_and_change_products'),
            'orders.view' => translate('may_look_at_the_orders'),
            'orders.manage' => translate('may_work_on_the_orders'),
            UnsentSaleWriteOff::PERMISSION => translate('may_write_off_a_sale_that_was_never_sent'),
            'inventory.manage' => translate('may_change_the_stock'),
            'promotions.manage' => translate('may_make_offers_and_coupons'),
            'finance.view' => translate('may_look_at_the_money'),
            'payouts.request' => translate('may_ask_for_a_payout'),
            'reviews.view' => translate('may_read_the_reviews'),
            'shop_settings.manage' => translate('may_change_the_shop'),
            'staff.manage' => translate('may_add_people_and_roles'),
            default => translate($key),
        };
    }
}
