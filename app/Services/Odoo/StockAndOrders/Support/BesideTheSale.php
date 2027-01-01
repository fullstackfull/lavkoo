<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use Closure;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Work for Odoo that stands beside the work of the shop, often in its transaction. The shop's goes on when this fails, and the hourly look finds what was not noted.
 *
 * Only a failure that has already taken the shop's transaction with it is passed on: whoever opened it has to know, and begins again.
 */
class BesideTheSale
{
    public function __construct(private readonly ConcurrencyErrorDetector $deadlocks, private readonly LostConnectionDetector $lostConnections)
    {
    }

    public function try(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $failure) {
            if (DB::transactionLevel() > 0 && ($this->deadlocks->causedByConcurrencyError($failure) || $this->lostConnections->causedByLostConnection($failure))) {
                throw $failure;
            }
            report($failure);
        }
    }
}
