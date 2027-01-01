<?php

namespace App\Console\Commands;

use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Console\Command;

class OdooTellCommand extends Command
{
    protected $signature = 'odoo:tell {--limit=100 : the most events to work in one pass} {--seconds=50 : how long to go on taking new ones}';

    protected $description = 'Tell Odoo what happened in the shop, for every scope and domain that was opened. Nothing while the engine is off.';

    public function handle(TellingRun $run): int
    {
        foreach ($run->run(limit: (int) $this->option('limit'), seconds: (int) $this->option('seconds')) as $state => $count) {
            $this->line($state . ': ' . $count);
        }

        return self::SUCCESS;
    }
}
