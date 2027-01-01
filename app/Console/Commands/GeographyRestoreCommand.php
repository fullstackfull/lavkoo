<?php

namespace App\Console\Commands;

use App\Services\Geography\Releases\AnotherRunException;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Sources\GeoNamesPackage;
use Illuminate\Console\Command;
use InvalidArgumentException;

class GeographyRestoreCommand extends Command
{
    protected $signature = 'geography:restore {country : two letters} {--source=' . GeoNamesPackage::SOURCE . ' : the source whose release is taken back}';

    protected $description = 'Take the places of a country back to the release before the one that stands. Places keep their numbers; nothing is deleted';

    public function handle(DirectoryReleases $releases): int
    {
        try {
            $state = $releases->restore(strtoupper($this->argument('country')), $this->option('source'));
        } catch (InvalidArgumentException|AnotherRunException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }
        $this->info(strtoupper($this->argument('country')) . ": {$state}");

        return self::SUCCESS;
    }
}
