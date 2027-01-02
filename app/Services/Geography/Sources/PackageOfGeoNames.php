<?php

namespace App\Services\Geography\Sources;

use App\Services\Geography\Package\Package;
use App\Services\Geography\Releases\OneAtATime;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

/**
 * From the published files to a package on this server: fetched once, sorted, built. Each of the three goes on where a run before it was cut, and the files of
 * the source go as soon as the package stands.
 */
final class PackageOfGeoNames
{
    /** Raised when the same files are sorted into other places or names than before. */
    private const SORTED_AS = 2;

    public function __construct(private readonly GeoNamesFiles $files, private readonly GeoNamesPackage $package, private readonly OneAtATime $lock)
    {
    }

    /**
     * @param string|null $country one country from its own small files, or null for the world
     * @param list<string> $only of the world, these countries alone
     * @param string|null $from a folder that has the files already; it is read and left as it is
     * @param Closure(string, int): void|null $tell
     * @return string the path of the package
     */
    public function build(?string $country = null, array $only = [], ?string $from = null, ?string $to = null, ?Closure $tell = null): string
    {
        foreach (array_filter([$country, ...$only]) as $code) {
            if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
                throw new InvalidArgumentException('A country is written with the two letters of its code.');
            }
        }

        return $this->lock->run(fn (): string => $this->make($country, $only, $from, $to, $tell), 'building');
    }

    /** @param list<string> $only */
    private function make(?string $country, array $only, ?string $from, ?string $to, ?Closure $tell): string
    {
        $what = $country ?? ($only === [] ? 'world' : implode('-', array_slice($only, 0, 9)));
        $work = config('geography.directory') . "/work/{$what}";
        File::ensureDirectoryExists($work, 0750);
        if ($country === null && disk_free_space($work) < (int) config('geography.free_bytes_for_the_world')) {
            throw new RuntimeException('The files of the world and the work on them need six gigabytes of free space on this server.');
        }

        $files = $from ?? "{$work}/files";
        if ($from === null) {
            $known = $this->files->fetch($files, $country);
            $takenOn = Carbon::parse($known['allCountries.zip']['modified'] ?? 'now')->toDateString();
        } else {
            $takenOn = Carbon::createFromTimestamp((int) filemtime("{$from}/allCountries.zip"))->toDateString();
        }

        $version = "geonames-{$what}-{$takenOn}-{$this->markOf($files)}";
        $target = $to ?? config('geography.directory') . "/incoming/{$version}.zip";
        File::ensureDirectoryExists(dirname($target), 0750);
        $this->package->make(files: $files, work: "{$work}/sorted", target: $target, version: $version, takenOn: $takenOn, countries: $country === null ? $only : [$country], onlyFileOf: $country, tell: $tell);
        Package::open($target);
        File::deleteDirectory($work);

        return $target;
    }

    /** The source writes its files anew each night, and a few of them within a day: another content is another version, the same content is the same one. */
    private function markOf(string $files): string
    {
        $names = array_keys(config('geography.geonames.files'));

        return substr(hash('sha256', self::SORTED_AS . implode(' ', array_map(static fn (string $name): string => is_file("{$files}/{$name}") ? hash_file('sha256', "{$files}/{$name}") : '-', $names))), 0, 6);
    }
}
