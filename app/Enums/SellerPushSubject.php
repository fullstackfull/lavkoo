<?php

namespace App\Enums;

use App\Models\SellerInsight;

/**
 * What a push to the people of a shop is about, and which permission lets somebody hear of it.
 *
 * The permissions are the ones the seller API asks for the screen the push opens (routes/rest_api/v3/seller.php), any one of them being enough: a
 * phone is told of nothing its holder could not go and read, and of everything they could.
 */
enum SellerPushSubject
{
    case Orders;
    case Refunds;
    case Chat;
    case Restock;
    case Products;
    case Stock;
    case Payouts;
    case Announcements;
    case Integrations;

    /** What names no subject is told to the owner alone: they are never asked for a permission, and nobody else can hold one of an empty list. */
    case TheOwnersOwn;

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Orders, self::Chat => ['orders.view', 'orders.manage'],
            self::Refunds => ['orders.manage'],
            self::Restock, self::Products => ['products.view', 'products.manage'],
            self::Stock => ['products.view', 'inventory.manage'],
            self::Payouts => ['finance.view'],
            self::Announcements => ['orders.view', 'products.view', 'finance.view'],
            self::Integrations => ['shop_settings.manage'],
            self::TheOwnersOwn => [],
        };
    }

    /** The subject of what the platform noticed about a shop, by the category the notice is filed under. */
    public static function ofInsight(?string $category): self
    {
        return match ($category) {
            SellerInsight::CATEGORY_ORDERS, SellerInsight::CATEGORY_RETURNS, SellerInsight::CATEGORY_SHIPPING => self::Orders,
            SellerInsight::CATEGORY_CATALOG, SellerInsight::CATEGORY_PRICING => self::Products,
            SellerInsight::CATEGORY_INVENTORY => self::Stock,
            SellerInsight::CATEGORY_FINANCE => self::Payouts,
            SellerInsight::CATEGORY_INTEGRATIONS => self::Integrations,
            default => self::TheOwnersOwn,
        };
    }
}
