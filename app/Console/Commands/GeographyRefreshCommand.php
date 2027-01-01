<?php

namespace App\Console\Commands;

use App\Enums\Geography\DirectoryWorkKind;
use App\Services\Geography\GeographySwitch;
use App\Services\Geography\Works\DirectoryWorks;
use Illuminate\Console\Command;

class GeographyRefreshCommand extends Command
{
    protected $signature = 'geography:refresh';

    protected $description = 'Ask for a newer release of every country, where the shop switched that on. What changed goes in; a country that loses many places waits for a person';

    public function handle(GeographySwitch $switch, DirectoryWorks $works): int
    {
        if (!$switch->looksForNewReleases()) {
            $this->line('Newer releases are not looked for: the switch is off.');

            return self::SUCCESS;
        }
        $works->ask(DirectoryWorkKind::World);

        return self::SUCCESS;
    }
}
