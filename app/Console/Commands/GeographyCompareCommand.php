<?php

namespace App\Console\Commands;

use App\Services\Geography\Package\Package;
use App\Services\Geography\Releases\PackageComparison;
use Illuminate\Console\Command;
use InvalidArgumentException;

class GeographyCompareCommand extends Command
{
    protected $signature = 'geography:compare {first : path of the older package} {second : path of the newer one} {--only= : one country, with the first places of each kind by name}';

    protected $description = 'Say what two packages of places tell differently. It changes nothing';

    public function handle(PackageComparison $comparison): int
    {
        try {
            $first = Package::open($this->argument('first'));
            $second = Package::open($this->argument('second'));
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        if ($this->option('only')) {
            $country = strtoupper($this->option('only'));
            $found = $comparison->country($first, $second, $country);
            $this->table(['country', 'new', 'changed', 'gone', 'same'], [[$country, $found['new'], $found['changed'], $found['gone'], $found['same']]]);
            foreach ($found['samples'] as $what => $places) {
                foreach ($places as $place) {
                    $this->line("{$what}  {$place['ref']}  {$place['name']}");
                }
            }

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($comparison->countries($first, $second) as $country => $counts) {
            $rows[] = $counts === null ? [$country, 'only in one of the two', '', '', ''] : [$country, $counts['new'], $counts['changed'], $counts['gone'], $counts['same']];
        }
        $rows === [] ? $this->info('Both say the same of every country.') : $this->table(['country', 'new', 'changed', 'gone', 'same'], $rows);

        return self::SUCCESS;
    }
}
