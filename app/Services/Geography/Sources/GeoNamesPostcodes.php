<?php

namespace App\Services\Geography\Sources;

use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Package\PlaceRow;

/**
 * The postcodes of one country, and the places they belong to where that is certain: the same name, no division that says otherwise, near enough, and one place
 * only. What fits none or several is kept as a postcode with the name written beside it and is joined to nothing.
 */
final class GeoNamesPostcodes
{
    private const NEAR_ENOUGH = 60.0;

    /** @var array<string, array<string, string>> key of a name => number of a place => class, codes and point */
    private array $met = [];

    private array $counts = ['codes' => 0, 'lines' => 0, 'joined' => 0, 'not_found' => 0, 'several' => 0];

    private readonly bool $isPrefix;

    public function __construct(string $country, private readonly string $path)
    {
        $this->isPrefix = in_array($country, config('geography.geonames.postcodes_given_in_part'), true);
        foreach (is_file($path) ? LinesOfAFile::of($path) : [] as $line) {
            $this->met[PlaceText::key(explode("\t", $line, 4)[2] ?? '')] = [];
        }
        unset($this->met['']);
    }

    /**
     * @param list<string> $part
     * @param list<string|int> $keys
     */
    public function meet(string $ref, string $class, array $part, array $keys): void
    {
        foreach ($keys as $key) {
            if (isset($this->met[$key])) {
                $this->met[$key][$ref] = implode("\t", [$class, $part[7], $part[8], $part[3], $part[4]]);
            }
        }
    }

    /** @return array{path: string, rows: int, sha256: string}|null */
    public function write(string $target): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }

        $codes = [];
        foreach (LinesOfAFile::of($this->path) as $line) {
            $part = explode("\t", $line);
            if (count($part) < 7) {
                continue;
            }
            $key = PlaceText::postcode($part[1]);
            if ($key === '' || mb_strlen($part[1]) > 20) {
                continue;
            }
            $this->counts['lines']++;
            $ref = $this->placeOf($part);
            $codes[$key] ??= [$part[1], '', []];
            if ($ref !== null) {
                $codes[$key][2][$ref] = true;
            } elseif ($codes[$key][1] === '') {
                $codes[$key][1] = mb_substr($part[2], 0, 180);
            }
        }
        ksort($codes, SORT_STRING);
        $out = fopen("{$target}.part", 'wb');
        $hash = hash_init('sha256');
        foreach ($codes as [$code, $label, $refs]) {
            $line = PlaceRow::line(['z' => $code, 'e' => $this->isPrefix ? 1 : 0, 'n' => $label, 'r' => array_map(strval(...), array_keys($refs))]) . "\n";
            fwrite($out, $line);
            hash_update($hash, $line);
        }
        fclose($out);
        rename("{$target}.part", $target);
        $this->counts['codes'] = count($codes);
        $this->met = [];

        return ['path' => $target, 'rows' => count($codes), 'sha256' => hash_final($hash)];
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return array_filter($this->counts);
    }

    /** @param list<string> $part */
    private function placeOf(array $part): ?string
    {
        $fitting = [];
        foreach ($this->met[PlaceText::key($part[2])] ?? [] as $ref => $place) {
            [$class, $first, $second, $latitude, $longitude] = explode("\t", $place);
            $isElsewhere = ($part[4] !== '' && $first !== '' && $first !== '00' && $part[4] !== $first) || ($part[6] !== '' && $second !== '' && $part[6] !== $second);
            if (!$isElsewhere && $this->isNear($part[9] ?? '', $part[10] ?? '', $latitude, $longitude)) {
                $fitting[$class][] = (string) $ref;
            }
        }
        $fitting = $fitting['P'] ?? $fitting['A'] ?? [];
        $this->counts[match (count($fitting)) { 0 => 'not_found', 1 => 'joined', default => 'several' }]++;

        return count($fitting) === 1 ? $fitting[0] : null;
    }

    private function isNear(string $latitude, string $longitude, string $ofPlace, string $alongPlace): bool
    {
        if ($latitude === '' || $longitude === '') {
            return true;
        }
        $north = ((float) $latitude - (float) $ofPlace) * 111.2;
        $east = ((float) $longitude - (float) $alongPlace) * 111.2 * cos(deg2rad((float) $ofPlace));

        return sqrt($north ** 2 + $east ** 2) <= self::NEAR_ENOUGH;
    }
}
