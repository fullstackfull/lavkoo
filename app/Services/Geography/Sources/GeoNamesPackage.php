<?php

namespace App\Services\Geography\Sources;

use App\Services\Geography\Package\PackageWriter;
use Closure;
use RuntimeException;

/** Makes a package out of the files of GeoNames. Each country that is done is kept, so a run that was cut goes on with the next one. */
final class GeoNamesPackage
{
    public const SOURCE = 'geonames';

    public const POSTAL_SOURCE = 'geonames_postal';

    public function __construct(private readonly GeoNamesSorter $sorter, private readonly PackageWriter $writer)
    {
    }

    /**
     * @param string $files folder of the files of the source
     * @param list<string> $countries empty for every one there is
     * @param Closure(string, int): void|null $tell told of each country that is done
     * @return array<string, mixed> the manifest
     */
    public function make(string $files, string $work, string $target, string $version, string $takenOn, array $countries = [], ?string $onlyFileOf = null, ?Closure $tell = null): array
    {
        $about = $this->countryList("{$files}/countryInfo.txt");
        $sorted = $this->sorter->sort($files, $work, $onlyFileOf);
        $built = "{$work}/built";
        if (!is_dir($built) && !mkdir($built, 0750, true)) {
            throw new RuntimeException('The folder for the work cannot be made.');
        }

        $relations = null;
        $done = [];
        foreach ($sorted as $code => $places) {
            if (($countries !== [] && !in_array($code, $countries, true)) || !isset($about[$code])) {
                continue;
            }
            $note = "{$built}/{$code}.json";
            if (!is_file($note)) {
                $relations ??= $this->relations("{$files}/hierarchy.zip");
                $country = (new GeoNamesCountry($relations))->build(country: $code, work: $work, target: $built, about: $about[$code]);
                file_put_contents("{$note}.part", json_encode($about[$code] + $country));
                rename("{$note}.part", $note);
            }
            $done[$code] = json_decode((string) file_get_contents($note), true);
            $tell === null || $tell($code, $done[$code]['files']['places']['rows']);
        }
        if ($done === []) {
            throw new RuntimeException('None of the countries asked for is in the files.');
        }

        return $this->writer->write(
            path: $target,
            version: $version,
            sourceCode: self::SOURCE,
            countries: $done,
            sources: array_intersect_key(config('geography.sources'), array_flip([self::SOURCE, self::POSTAL_SOURCE])),
            takenOn: $takenOn,
        );
    }

    /** @return array<string, array<string, string>> */
    private function countryList(string $path): array
    {
        $countries = [];
        foreach (LinesOfAFile::of($path) as $line) {
            $part = explode("\t", $line);
            if ($line === '' || $line[0] === '#' || count($part) < 17 || (int) $part[16] === 0) {
                continue;
            }
            $countries[$part[0]] = [
                'ref' => $part[16], 'iso3' => $part[1], 'iso_numeric' => str_pad($part[2], 3, '0', STR_PAD_LEFT), 'name' => $part[4], 'languages' => $part[15],
                'calling_code' => $part[12], 'postal_format' => $part[13], 'postal_pattern' => $part[14],
            ];
        }

        return $countries;
    }

    /** @return array<int, int> child => parent, without the relations between divisions, which their codes say already */
    private function relations(string $path): array
    {
        $parents = [];
        foreach (LinesOfAFile::of($path, 'hierarchy.txt') as $line) {
            $part = explode("\t", $line);
            if (count($part) > 1 && strcasecmp($part[2] ?? '', 'ADM') !== 0 && !in_array(strtolower($part[2] ?? ''), ['cbsa', 'tourism', 'un m49 region', 'comarca', 'rgn', 'rgn-nuts', 'amt'], true)) {
                $parents[(int) $part[1]] ??= (int) $part[0];
            }
        }

        return $parents;
    }
}
