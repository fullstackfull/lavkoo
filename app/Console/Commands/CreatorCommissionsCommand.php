<?php

namespace App\Console\Commands;

use App\Services\Profiles\Commission\CommissionRound;
use Illuminate\Console\Command;

class CreatorCommissionsCommand extends Command
{
    protected $signature = 'creators:commissions';

    protected $description = 'Holds what the people of the shop earn against their orders and reports what differs. It pays nobody, and does nothing while the shop has it off.';

    public function handle(CommissionRound $round): int
    {
        $did = $round->run();
        if ($did === null) {
            $this->info('Commissions are off. Nothing was read.');

            return self::SUCCESS;
        }
        $this->info(sprintf(
            '%d orders: %d lines written, %d closed, %d open again, %d given back, %d counted again, %d ready.',
            $did['orders'], $did['written'], $did['cancelled'], $did['reopened'], $did['refunded'], $did['counted'], $did['ready'],
        ));
        foreach ($did['differences'] as $difference) {
            $this->warn($difference);
        }

        return self::SUCCESS;
    }
}
