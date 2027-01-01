<?php

namespace App\Console\Commands;

use App\Services\Odoo\Engine\HearingRun;
use Illuminate\Console\Command;

class OdooHearCommand extends Command
{
    protected $signature = 'odoo:hear {--seconds=50 : how long to go on reading} {--now : read also what is not due yet}';

    protected $description = 'Take in what changed in Odoo, for every scope and domain that was opened. Nothing while the engine is off.';

    public function handle(HearingRun $run): int
    {
        foreach ($run->run(seconds: (int) $this->option('seconds'), evenIfNotDue: (bool) $this->option('now')) as $result => $count) {
            $this->line($result . ': ' . $count);
        }

        return self::SUCCESS;
    }
}
