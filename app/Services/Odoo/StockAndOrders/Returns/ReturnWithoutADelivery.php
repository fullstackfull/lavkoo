<?php

namespace App\Services\Odoo\StockAndOrders\Returns;

use RuntimeException;

/** Odoo never sent these goods out, or has them back already. */
final class ReturnWithoutADelivery extends RuntimeException
{
}
