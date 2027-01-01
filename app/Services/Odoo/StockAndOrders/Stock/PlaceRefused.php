<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use RuntimeException;

/** Why a place was not opened. The message is a word of `translate()`. */
class PlaceRefused extends RuntimeException
{
}
