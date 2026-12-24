<?php

namespace App\Enums\PlatformAdmin;

use App\Models\PlatformAdminGrant;

/**
 * What stands behind an alert of the platform API: the orders, the products or the shops its figure counted, or the market itself when what was
 * counted is none of those (a legal document, a channel account, a courier's capability, an entry of the books).
 *
 * An entity is read from the list of its own kind and behind that list's own capability, so an alert opens nothing the list would refuse.
 */
enum AlertEntity: string
{
    case Order = 'order';
    case Product = 'product';
    case Seller = 'seller';
    case Market = 'market';

    /** The list of the API that holds entities of this kind. The market is in none: it is a place of its own. */
    public function list(): ?string
    {
        return match ($this) {
            self::Order => 'orders',
            self::Product => 'products',
            self::Seller => 'sellers',
            self::Market => null,
        };
    }

    /** The capability that list asks for. An alert that is about the market itself asks for nothing more than the alerts do. */
    public function capability(): ?string
    {
        return match ($this) {
            self::Order => PlatformAdminGrant::CAPABILITY_ORDERS,
            self::Product => PlatformAdminGrant::CAPABILITY_PRODUCTS,
            self::Seller => PlatformAdminGrant::CAPABILITY_SELLERS,
            self::Market => null,
        };
    }
}
