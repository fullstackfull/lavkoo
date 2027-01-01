<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use RuntimeException;

/** Something about a sale of Odoo is not known beyond doubt, so no order is made of it. */
final class SaleInDoubt extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
