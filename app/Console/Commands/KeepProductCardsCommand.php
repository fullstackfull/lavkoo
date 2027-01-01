<?php

namespace App\Console\Commands;

use App\Services\ProductCards\EqualBarcodes;
use App\Services\ProductCards\PlacesOfOffers;
use App\Services\ProductCards\ProductCards;
use Illuminate\Console\Command;

class KeepProductCardsCommand extends Command
{
    protected $signature = 'product-cards:keep {--find : also look for products of different sellers with one barcode and one brand}';

    protected $description = 'Works out again which offer of each shared card stands first, and with --find puts new pairs before a person. Does nothing while the shop has the feature off.';

    public function handle(ProductCards $cards, PlacesOfOffers $places, EqualBarcodes $barcodes): int
    {
        if (!$cards->areOn()) {
            $this->info('Shared cards are off.');

            return self::SUCCESS;
        }

        $this->info('Cards worked out again: ' . $places->refreshAll());
        if ($this->option('find')) {
            $this->info('New pairs that wait for a person: ' . $barcodes->lookFor());
        }

        return self::SUCCESS;
    }
}
