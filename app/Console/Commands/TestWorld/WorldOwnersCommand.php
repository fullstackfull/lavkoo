<?php

namespace App\Console\Commands\TestWorld;

use App\Services\TestWorld\WhoOwnsEveryRow;
use Illuminate\Console\Command;

/** Writes down which market, company and money every row belongs to, to compare two moments: `world:owners > before`, the change, `world:owners > after`, `diff before after`. It only reads. */
class WorldOwnersCommand extends Command
{
    protected $signature = 'world:owners';

    protected $description = 'Read-only: how many rows of every table belong to which market, company and currency, with a fingerprint of which rows they are';

    public function handle(WhoOwnsEveryRow $owners): int
    {
        foreach ($owners->ask() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
