<?php

namespace App\Console\Commands;

use App\Services\Geography\Package\Package;
use App\Services\Geography\Sources\PackageOfGeoNames;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class GeographyBuildCommand extends Command
{
    protected $signature = 'geography:build
        {--update= : one country (two letters), from its own small files}
        {--only=* : of the files of the world, these countries alone}
        {--from= : a folder that has the files of the source already}
        {--to= : where the package is written (default: the folder of the shop)}';

    protected $description = 'Make a package of reference data of places from the published files of GeoNames. It changes nothing in the directory';

    public function handle(PackageOfGeoNames $builder): int
    {
        $countries = 0;
        try {
            $path = $builder->build(
                country: $this->option('update') ? strtoupper($this->option('update')) : null,
                only: array_map(strtoupper(...), $this->option('only')),
                from: $this->option('from') ?: null,
                to: $this->option('to') ?: null,
                tell: function (string $country, int $rows) use (&$countries): void {
                    $countries++;
                    $this->line("{$country}: {$rows}", verbosity: 'v');
                },
            );
        } catch (InvalidArgumentException|RuntimeException $fault) {
            $this->error($fault->getMessage());

            return self::FAILURE;
        }

        $package = Package::open($path);
        $this->info("{$package->manifest['version']}: {$countries} countries, " . array_sum(array_map(static fn (array $about): int => $about['files']['places']['rows'], $package->manifest['countries'])) . ' places');
        $this->line($path);
        $this->line('sha256 ' . strtok((string) file_get_contents("{$path}.sha256"), ' '));

        return self::SUCCESS;
    }
}
