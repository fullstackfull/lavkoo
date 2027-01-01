<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use App\Services\Odoo\Data\LocalRef;

/** The names of docs/odoo/SHARED_NAMES.md that this part uses, once. */
final class Refs
{
    public const PRODUCT = 'product.product';

    public const PARTNER = 'res.partner';

    public const SALE = 'sale.order';

    public const SALE_LINE = 'sale.order.line';

    public const MOVE = 'stock.move';

    public const PICKING = 'stock.picking';

    public const PICKING_TYPE = 'stock.picking.type';

    public const TAX = 'account.tax';

    public static function product(int|string $id, string $variant = ''): LocalRef
    {
        return new LocalRef(type: 'product', id: (string) $id, line: $variant);
    }

    public static function customer(int|string $id): LocalRef
    {
        return new LocalRef(type: 'customer', id: (string) $id);
    }

    public static function address(int|string $id): LocalRef
    {
        return new LocalRef(type: 'customer_address', id: (string) $id);
    }

    public static function order(int|string $id, string $line = ''): LocalRef
    {
        return new LocalRef(type: 'order', id: (string) $id, line: $line);
    }

    public static function channelOrder(int|string $id, string $line = ''): LocalRef
    {
        return new LocalRef(type: 'channel_order', id: (string) $id, line: $line);
    }

    public static function return(int|string $id): LocalRef
    {
        return new LocalRef(type: 'return', id: (string) $id);
    }

    /** Units kept for a customer who is paying. */
    public static function hold(int|string $id): LocalRef
    {
        return new LocalRef(type: 'hold', id: (string) $id);
    }

    public static function tax(int|string $id): LocalRef
    {
        return new LocalRef(type: 'tax', id: (string) $id);
    }
}
