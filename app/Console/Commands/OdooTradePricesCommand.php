<?php

namespace App\Console\Commands;

use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Trade\Prices\PricesThatAreDue;
use Illuminate\Console\Command;

/** Begins and ends the prices of Odoo that have days. */
class OdooTradePricesCommand extends Command
{
    protected $signature = 'odoo:trade-prices';

    protected $description = 'Puts the prices of Odoo in force on their first day and takes them off after their last';

    public function handle(): int
    {
        $changed = app()->bound(Scopes::class) ? app(PricesThatAreDue::class)->take() : 0;
        $this->info("Changed: {$changed}");

        return self::SUCCESS;
    }
}
