<?php

namespace App\Console\Commands;

use App\Services\Geography\GeographySwitch;
use App\Services\Geography\Works\DirectoryWorks;
use Illuminate\Console\Command;

class GeographyGoOnCommand extends Command
{
    protected $signature = 'geography:go-on {--seconds= : begin no further work after so many seconds}';

    protected $description = 'Do what was asked of the directory of places in the panel. A second call while one is at work does nothing';

    public function handle(GeographySwitch $switch, DirectoryWorks $works): int
    {
        if (!$switch->isOn()) {
            $this->line('The directory of places is switched off.');

            return self::SUCCESS;
        }
        $this->line($works->goOn($this->option('seconds') === null ? null : (int) $this->option('seconds')) . ' works were done.');

        return self::SUCCESS;
    }
}
