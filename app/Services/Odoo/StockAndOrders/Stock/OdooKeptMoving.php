<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use RuntimeException;

/** The figure of a product changed each time it was read, so none was taken. To be read again; the earlier figure stands and grows old. */
class OdooKeptMoving extends RuntimeException
{
}
