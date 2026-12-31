<?php

namespace App\Console\Commands;

use App\Services\Advertising\AdEvents;
use App\Services\Advertising\AdSales;
use Illuminate\Console\Command;

class TellTheAdvertisersOfSales extends Command
{
    protected $signature = 'ads:tell-sales {--limit=200 : how many sales one run takes on}';
    protected $description = 'Tells the houses the shop advertises with of the sales that wait, under the event id the browser told them by';

    public function handle(AdEvents $events, AdSales $sales): int
    {
        if (!$events->areTold()) {
            $this->info('off');

            return self::SUCCESS;
        }
        $this->info('told ' . $sales->tellThoseThatWait(limit: max(1, (int) $this->option('limit'))));

        return self::SUCCESS;
    }
}
