<?php

namespace App\Services\Geography\Releases;

use App\Services\Geography\Package\Package;
use App\Services\Geography\Package\PlaceRow;

/** Says what two packages tell differently of a country, without the directory: how many places are new, gone or changed, and the first of each by name. */
final class PackageComparison
{
    private const SAMPLES = 20;

    /** @return array<string, array{same: int, new: int, changed: int, gone: int}|null> null where only one of the two has the country, or both say the same */
    public function countries(Package $first, Package $second): array
    {
        $differing = [];
        foreach (array_unique([...$first->countries(), ...$second->countries()]) as $country) {
            $isInBoth = $first->file($country, 'places') !== null && $second->file($country, 'places') !== null;
            if (!$isInBoth || $first->fingerprintOf($country) !== $second->fingerprintOf($country)) {
                $differing[$country] = $isInBoth ? array_diff_key($this->country($first, $second, $country), ['samples' => 1]) : null;
            }
        }
        ksort($differing);

        return $differing;
    }

    /** @return array{same: int, new: int, changed: int, gone: int, samples: array<string, list<array{ref: string, name: string}>>} */
    public function country(Package $first, Package $second, string $country): array
    {
        $before = [];
        foreach ($first->lines($country, 'places') as $line) {
            $before[$this->refOf($line)] = PlaceRow::fingerprint($line);
        }

        $counts = ['same' => 0, 'new' => 0, 'changed' => 0];
        $samples = ['new' => [], 'changed' => [], 'gone' => []];
        foreach ($second->lines($country, 'places') as $line) {
            $ref = $this->refOf($line);
            $what = !isset($before[$ref]) ? 'new' : ($before[$ref] === PlaceRow::fingerprint($line) ? 'same' : 'changed');
            unset($before[$ref]);
            $counts[$what]++;
            if ($what !== 'same' && count($samples[$what]) < self::SAMPLES) {
                $samples[$what][] = $this->sample($line);
            }
        }

        $gone = count($before);
        if ($gone > 0) {
            foreach ($first->lines($country, 'places') as $line) {
                if (isset($before[$this->refOf($line)]) && count($samples['gone']) < self::SAMPLES) {
                    $samples['gone'][] = $this->sample($line);
                }
            }
        }

        return $counts + ['gone' => $gone, 'samples' => $samples];
    }

    /** The number stands first in each line; reading it alone spares a country of a million places the rest. */
    private function refOf(string $line): string
    {
        return preg_match('/^\{"r":"([^"\\\\]*)"/', $line, $found) === 1 ? $found[1] : (string) (json_decode($line, true)['r'] ?? '');
    }

    /** @return array{ref: string, name: string} */
    private function sample(string $line): array
    {
        $row = json_decode($line, true);

        return ['ref' => (string) ($row['r'] ?? ''), 'name' => (string) ($row['n'] ?? '')];
    }
}
