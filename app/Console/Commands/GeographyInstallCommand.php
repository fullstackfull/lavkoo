<?php

namespace App\Console\Commands;

use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Releases\AnotherRunException;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Releases\PackageShelf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GeographyInstallCommand extends Command
{
    protected $signature = 'geography:install
        {package : path of the package, or the version of a release that was begun}
        {--only=* : these countries alone (two letters)}
        {--check : only say what would change}
        {--approve : publish also a country that waits because many of its places are missing}
        {--seconds= : begin no further country after so many seconds}';

    protected $description = 'Bring a package of places into the directory, country by country. The same call again goes on where it stopped';

    public function handle(PackageShelf $shelf, DirectoryReleases $releases): int
    {
        if (!DirectorySchema::isThere()) {
            $this->error('The migrations of the directory of places have not run yet.');

            return self::FAILURE;
        }

        $tell = fn (string $country, string $state, array $counts, float $seconds) => $this->line(sprintf('%s %-9s %s %.1fs', $country, $state, $this->inWords($counts), $seconds));
        try {
            $package = $this->argument('package');
            $releaseId = is_file($package) ? $shelf->enter($package) : DB::table('geo_releases')->where('version', $package)->value('id');
            if ($releaseId === null) {
                throw new InvalidArgumentException('There is no such file and no such release.');
            }
            $countries = array_map(strtoupper(...), $this->option('only')) ?: null;
            if ($this->option('check')) {
                foreach ($countries ?? $shelf->open((int) $releaseId)->countries() as $country) {
                    $began = microtime(true);
                    $tell($country, 'checked', $releases->preview((int) $releaseId, $country), microtime(true) - $began);
                }

                return self::SUCCESS;
            }
            $states = $releases->install(
                releaseId: (int) $releaseId, countries: $countries, isApproved: (bool) $this->option('approve'), tell: $tell,
                seconds: $this->option('seconds') === null ? null : (int) $this->option('seconds'),
            );
        } catch (InvalidArgumentException|AnotherRunException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $sums = array_count_values($states);
        $this->info(implode(', ', array_map(static fn (string $state, int $many): string => "{$state}: {$many}", array_keys($sums), $sums)));

        return isset($sums['failed']) || isset($sums['held']) ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<string, mixed> $counts */
    private function inWords(array $counts): string
    {
        $apart = array_sum($counts['set_apart'] ?? []);

        return sprintf('new %d, changed %d, same %d, missing %d, set apart %d', $counts['new'] ?? 0, $counts['changed'] ?? 0, $counts['same'] ?? 0, $counts['missing'] ?? 0, $apart);
    }
}
