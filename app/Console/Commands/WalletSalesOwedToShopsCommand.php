<?php

namespace App\Console\Commands;

use App\Services\Settlement\WalletSalesOwedToShops;
use Illuminate\Console\Command;

/** Lists what the platform owes shops for counter sales paid from a customer's wallet that were never recorded as owed. It reads and changes nothing. */
class WalletSalesOwedToShopsCommand extends Command
{
    protected $signature = 'pos:wallet-sales-owed {--seller= : only this shop}';

    protected $description = "List, per shop and per currency, what is owed for sales at a shop's till paid from a customer's wallet. Read only";

    public function handle(WalletSalesOwedToShops $owed): int
    {
        $rows = $owed->rows(sellerId: $this->option('seller'));

        if ($rows->isEmpty()) {
            $this->line('No such sale is waiting to be looked at.');

            return self::SUCCESS;
        }

        $this->table(
            ['shop', 'currency', 'sales', 'not delivered yet', 'paid by customers', 'commission', 'refunded', 'refunds taken from the shop', 'owed to the shop'],
            $rows->all(),
        );
        $this->line('Nothing was written. Each row is one currency, and what is owed in two currencies is two amounts.');

        return self::SUCCESS;
    }
}
