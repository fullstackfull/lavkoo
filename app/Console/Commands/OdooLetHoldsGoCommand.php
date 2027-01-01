<?php

namespace App\Console\Commands;

use App\Models\OdooStockHold;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Holds\CentralHold;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Gives units back to the shops that share them: those of payments that failed, and those whose time is over. */
class OdooLetHoldsGoCommand extends Command
{
    protected $signature = 'odoo:let-holds-go {--limit=100}';

    protected $description = 'Lets go of units Odoo kept for customers who did not pay in time';

    public function handle(Installation $installation, StockPlaces $places, CentralHold $central): int
    {
        if (!$installation->isOn() || !$places->areInUse()) {
            return self::SUCCESS;
        }
        OdooStockHold::query()
            ->where(static fn (Builder $over): Builder => $over->where('state', OdooStockHold::LETTING_GO)
                ->orWhere(static fn (Builder $late): Builder => $late->whereIn('state', [OdooStockHold::ASKED, OdooStockHold::HELD])->where('expires_at', '<=', now())))
            ->orderBy('updated_at')->limit((int) $this->option('limit'))->get()->each(static fn (OdooStockHold $hold) => $central->drop($hold) || $hold->touch());

        return self::SUCCESS;
    }
}
