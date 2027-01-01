<?php

namespace App\Console\Commands;

use App\Services\Odoo\Trade\TradeSweep;
use Illuminate\Console\Command;

/** Notes the products, prices and suppliers that changed by a road that tells nobody. It calls no server. */
class OdooTradeSweepCommand extends Command
{
    protected $signature = 'odoo:trade-sweep';

    protected $description = 'Notes what changed in the catalogue, the prices and the suppliers since Odoo last agreed to it';

    public function handle(TradeSweep $sweep): int
    {
        $noted = $sweep->run();
        $this->info("Noted: {$noted}");

        return self::SUCCESS;
    }
}
