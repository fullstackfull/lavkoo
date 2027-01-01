<?php

namespace App\Console\Commands\Odoo;

use App\Services\Odoo\Expenses\ExpenseContracts;
use Illuminate\Console\Command;

class WriteExpenseDraftsOfContracts extends Command
{
    protected $signature = 'expenses:contracts';

    protected $description = 'Writes one draft for each period of the contracts that come back. Safe to run as often as you like.';

    public function handle(ExpenseContracts $contracts): int
    {
        $this->info('Drafts written: ' . $contracts->run());

        return self::SUCCESS;
    }
}
