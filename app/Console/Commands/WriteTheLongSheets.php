<?php

namespace App\Console\Commands;

use App\Services\Documents\LongSheets;
use Illuminate\Console\Command;

/** The net under the queue: a sheet no worker took is written here, and those whose days are over are taken away. */
class WriteTheLongSheets extends Command
{
    protected $signature = 'sheets:write';

    protected $description = 'Write the long lists of the panels that still wait, and take the old files away.';

    public function handle(LongSheets $sheets): int
    {
        if (!$sheets->areWrittenLater()) {
            $this->line('Long lists are written while their reader waits; nothing to do.');

            return self::SUCCESS;
        }

        $this->line("Written: {$sheets->writeTheWaiting()}. Taken away: {$sheets->forgetOld()}.");

        return self::SUCCESS;
    }
}
