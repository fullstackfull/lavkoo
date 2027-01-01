<?php

namespace App\Services\Geography\Sources;

use RuntimeException;

/**
 * Goes through the files of the world once and lays the places, their names and the postcodes of each country into files of their own. What is no place (a
 * mountain, a road, a building) is left where it is. The one thing held in memory is two bytes for each number of the source, which say whose country it is.
 */
final class GeoNamesSorter
{
    public const PLACE_COLUMNS = ['id', 'name', 'ascii', 'lat', 'lon', 'class', 'code', 'a1', 'a2', 'a3', 'a4', 'population'];

    /** Languages of the file of names that are no languages, and say nothing about where a parcel goes. */
    private const NO_NAMES = ['link' => 1, 'iata' => 1, 'icao' => 1, 'faac' => 1, 'tcid' => 1, 'phon' => 1, 'abbr' => 1];

    private const FLUSH_AT = 1 << 17;

    /** @var array<string, string> */
    private array $waiting = [];

    /** @return array<string, int> places by country */
    public function sort(string $files, string $work, ?string $country = null): array
    {
        $done = "{$work}/sorted.json";
        if (is_file($done)) {
            return json_decode((string) file_get_contents($done), true);
        }

        $this->emptyFolder($work);
        $one = $country === null ? null : strtoupper($country) . '.txt';
        $counts = [];
        $codes = [];
        $owner = '';
        foreach (LinesOfAFile::of("{$files}/allCountries.zip", $one ?? 'allCountries.txt') as $line) {
            $part = explode("\t", $line, 16);
            if (!isset($part[14]) || ($part[6] !== 'P' && $part[6] !== 'A') || strlen($part[8]) !== 2) {
                continue;
            }
            $code = $part[8];
            $codes[$code] ??= count($codes) + 1;
            $counts[$code] = ($counts[$code] ?? 0) + 1;
            $at = (int) $part[0] * 2;
            if (strlen($owner) <= $at + 1) {
                $owner = str_pad($owner, $at + 2_000_000, "\0");
            }
            $owner[$at] = chr($codes[$code] & 255);
            $owner[$at + 1] = chr($codes[$code] >> 8);
            $this->lay("{$work}/{$code}.places", implode("\t", [$part[0], $part[1], $part[2], $part[4], $part[5], $part[6], $part[7], $part[10], $part[11], $part[12], $part[13], $part[14]]));
        }
        if ($counts === []) {
            throw new RuntimeException('The file of places holds none.');
        }

        $byNumber = array_flip($codes);
        foreach (LinesOfAFile::of("{$files}/alternateNamesV2.zip", $one ?? 'alternateNamesV2.txt') as $line) {
            $part = explode("\t", $line);
            $at = (int) ($part[1] ?? 0) * 2;
            if (!isset($part[3], $owner[$at + 1]) || isset(self::NO_NAMES[$part[2]])) {
                continue;
            }
            $number = ord($owner[$at]) | (ord($owner[$at + 1]) << 8);
            if ($number !== 0) {
                $this->lay("{$work}/{$byNumber[$number]}.names", implode("\t", [
                    $part[1], $part[2], $part[3], $part[4] ?? '', $part[6] ?? '', $part[7] ?? '', $part[8] ?? '', $part[9] ?? '',
                ]));
            }
        }
        // A country without postcodes has no such file of its own.
        foreach ($one !== null && !is_file("{$files}/postal.zip") ? [] : LinesOfAFile::of("{$files}/postal.zip", $one ?? 'allCountries.txt') as $line) {
            $code = substr($line, 0, 2);
            if (isset($codes[$code]) && !in_array($code, config('geography.geonames.not_postcodes'), true)) {
                $this->lay("{$work}/{$code}.postal", $line);
            }
        }
        $this->flush();
        ksort($counts);
        file_put_contents($done, json_encode($counts));

        return $counts;
    }

    private function lay(string $path, string $line): void
    {
        $this->waiting[$path] = ($this->waiting[$path] ?? '') . $line . "\n";
        if (strlen($this->waiting[$path]) > self::FLUSH_AT) {
            $this->append($path, $this->waiting[$path]);
            $this->waiting[$path] = '';
        }
    }

    private function flush(): void
    {
        foreach ($this->waiting as $path => $text) {
            $this->append($path, $text);
        }
        $this->waiting = [];
    }

    private function append(string $path, string $text): void
    {
        if (file_put_contents($path, $text, FILE_APPEND) !== strlen($text)) {
            throw new RuntimeException('The disk is full, or the folder of the files cannot be written.');
        }
    }

    private function emptyFolder(string $work): void
    {
        if (!is_dir($work) && !mkdir($work, 0750, true) && !is_dir($work)) {
            throw new RuntimeException('The folder for the work cannot be made.');
        }
        foreach (glob("{$work}/*.{places,names,postal}", GLOB_BRACE) as $left) {
            unlink($left);
        }
    }
}
