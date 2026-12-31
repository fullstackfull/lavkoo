<?php

namespace App\Console\Commands;

use App\Services\Advertising\ProductFeed;
use Illuminate\Console\Command;

class WriteProductFeed extends Command
{
    protected $signature = 'product-feed:write';
    protected $description = 'Writes the list of the goods that Google Merchant Center and the catalogue of Meta fetch, one file for each country and language';

    public function handle(ProductFeed $feed): int
    {
        foreach ($feed->write() as $name => $state) {
            $this->info("{$name}: {$state['goods']} written, " . array_sum($state['left_out']) . ' left out');
        }

        return self::SUCCESS;
    }
}
