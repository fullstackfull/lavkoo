<?php

namespace App\Services\PlatformAdmin;

use App\Models\PlatformAdminGrant as Grant;
use App\Services\Odoo\Expenses\ExpenseSettings;

/** The keys of the management app as the page of the panel lays them out: by the work they belong to, each with its name and whether it is an act or only a look. */
final class PhoneKeys
{
    private const ROOM_OF_THE_EXPENSES = 'phone_room_expenses';

    private const ROOMS = [
        'phone_room_watching' => ['icon' => 'eye', 'keys' => ['overview', 'markets', 'alerts', 'audit', 'sessions', Grant::CAPABILITY_HEALTH, Grant::CAPABILITY_REPORTS, Grant::CAPABILITY_EXPORT]],
        'phone_room_reading' => ['icon' => 'search', 'keys' => [
            Grant::CAPABILITY_ORDERS, Grant::CAPABILITY_RETURNS, Grant::CAPABILITY_PRODUCTS, Grant::CAPABILITY_INVENTORY, Grant::CAPABILITY_SELLERS,
            Grant::CAPABILITY_LOGISTICS, Grant::CAPABILITY_CONFIGURATION, Grant::CAPABILITY_MARKET_READINESS,
        ]],
        'phone_room_orders' => ['icon' => 'orders', 'keys' => [
            Grant::CAPABILITY_ORDER_STEPS, Grant::CAPABILITY_ORDER_DELIVERY, Grant::CAPABILITY_ORDER_CANCELLATION, Grant::CAPABILITY_RIDER_APPOINTMENT, Grant::CAPABILITY_OFFLINE_PAYMENTS,
        ]],
        'phone_room_customers' => ['icon' => 'customers', 'keys' => [Grant::CAPABILITY_CUSTOMER_ANSWERS, Grant::CAPABILITY_SUPPORT_ASSIGNMENT, Grant::CAPABILITY_SUPPORT_STATUS]],
        'phone_room_day' => ['icon' => 'check', 'keys' => [
            Grant::CAPABILITY_ALERT_ACKNOWLEDGEMENT, Grant::CAPABILITY_STOCK_REVIEWS, Grant::CAPABILITY_MARKET_NOTES, Grant::CAPABILITY_MARKET_SETTINGS, Grant::CAPABILITY_SELLER_TASK_APPROVALS,
        ]],
        'phone_room_products' => ['icon' => 'catalog', 'keys' => [
            Grant::CAPABILITY_OWN_PRODUCTS, Grant::CAPABILITY_PRODUCT_DRAFTS, Grant::CAPABILITY_PRODUCT_WORDS, Grant::CAPABILITY_PRODUCT_DETAILS, Grant::CAPABILITY_PRODUCT_PICTURES,
            Grant::CAPABILITY_PRODUCT_VISIBILITY, Grant::CAPABILITY_PRODUCT_FIGURES, Grant::CAPABILITY_PRODUCT_PRICES, Grant::CAPABILITY_PRODUCT_STOCK,
        ]],
        'phone_room_offers' => ['icon' => 'tag', 'keys' => [
            Grant::CAPABILITY_OFFERS, Grant::CAPABILITY_OFFER_DRAFTS, Grant::CAPABILITY_OFFER_CHANGES, Grant::CAPABILITY_OFFER_PRODUCTS, Grant::CAPABILITY_OFFER_SWITCH,
            Grant::CAPABILITY_COUPONS, Grant::CAPABILITY_COUPON_DRAFTS, Grant::CAPABILITY_COUPON_CHANGES, Grant::CAPABILITY_COUPON_SWITCH,
            Grant::CAPABILITY_PRODUCT_SETS, Grant::CAPABILITY_PRODUCT_SET_DRAFTS, Grant::CAPABILITY_PRODUCT_SET_CHANGES, Grant::CAPABILITY_PRODUCT_SET_SWITCH,
            Grant::CAPABILITY_CAMPAIGN_DRAFTS,
        ]],
        'phone_room_look' => ['icon' => 'palette', 'keys' => [
            Grant::CAPABILITY_BANNERS, Grant::CAPABILITY_BANNER_DRAFTS, Grant::CAPABILITY_BANNER_WORDS, Grant::CAPABILITY_BANNER_PICTURES, Grant::CAPABILITY_BANNER_VISIBILITY,
            Grant::CAPABILITY_THEMES, Grant::CAPABILITY_THEME_STARTS, Grant::CAPABILITY_THEME_DRAFTS, Grant::CAPABILITY_THEME_ADDITIONS, Grant::CAPABILITY_THEME_WORDS,
            Grant::CAPABILITY_THEME_ARRANGEMENT, Grant::CAPABILITY_THEME_LOOK, Grant::CAPABILITY_THEME_VERSIONS, Grant::CAPABILITY_THEME_PUBLICATION, Grant::CAPABILITY_THEME_RESTORATION,
        ]],
        self::ROOM_OF_THE_EXPENSES => ['icon' => 'receipt', 'keys' => Grant::CAPABILITIES_OF_THE_EXPENSES],
    ];

    /** @return list<array{name: string, icon: string, keys: array<string, array{name: string, is_an_act: bool}>}> */
    public static function rooms(): array
    {
        $rooms = [];

        foreach (self::ROOMS as $name => $room) {
            if ($name === self::ROOM_OF_THE_EXPENSES && !app(ExpenseSettings::class)->isOn(switch: ExpenseSettings::PHONE)) {
                continue;
            }
            $keys = [];
            foreach ($room['keys'] as $key) {
                $keys[$key] = ['name' => self::nameOf(key: $key), 'is_an_act' => in_array($key, Grant::CAPABILITIES_OF_DAILY_OPERATIONS, true)];
            }
            $rooms[] = ['name' => translate($name), 'icon' => $room['icon'], 'keys' => $keys];
        }

        return $rooms;
    }

    public static function nameOf(string $key): string
    {
        return translate('phone_key_' . $key);
    }

    /** @return list<string> every key that stands in a room, in the order of the page */
    public static function all(): array
    {
        return array_merge(...array_column(self::ROOMS, 'keys'));
    }
}
