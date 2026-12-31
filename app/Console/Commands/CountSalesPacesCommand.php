<?php

namespace App\Console\Commands;

use App\Services\Marketplace\Buying\CountsThePaces;
use Illuminate\Console\Command;

class CountSalesPacesCommand extends Command
{
    protected $signature = 'buying:count-paces';

    protected $description = 'Counts how fast the goods sell, for the orders the shop suggests. It orders nothing, and does nothing while the suggestions are off.';

    public function handle(CountsThePaces $paces): int
    {
        $counted = $paces->count();
        $this->info($counted === null ? 'The suggestions are off. Nothing was read.' : "{$counted} kinds counted.");

        return self::SUCCESS;
    }
}
