<?php

namespace App\Services\Geography\Releases;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Directory\PlaceWriter;
use App\Services\Geography\Package\Package;
use App\Services\Geography\Package\PlaceRow;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lays the rows of one country beside the directory, and sets apart what cannot be a place. The directory is not touched. Staging the same country again begins
 * from nothing, so a run that was cut leaves no halves behind.
 */
final class CountryStage
{
    private const MAX_NAMES = 2000;

    public function __construct(private readonly PlaceWriter $writer)
    {
    }

    public function stage(Package $package, string $country, ReleaseProblems $problems): int
    {
        $this->clear($country);
        $rows = [];
        $read = 0;
        foreach ($package->lines($country, 'places') as $position => $line) {
            $row = json_decode($line, true);
            $problem = $this->problemOf($row);
            if ($problem !== null) {
                $problems->add($problem, is_array($row) && is_scalar($row['r'] ?? null) ? (string) $row['r'] : null, is_array($row) && is_scalar($row['n'] ?? null) ? (string) $row['n'] : null);
                continue;
            }
            $rows[] = [
                'country_code' => $country, 'position' => $position, 'ref' => (string) $row['r'], 'parent_ref' => isset($row['u']) ? (string) $row['u'] : null,
                'level' => $row['l'], 'fingerprint' => PlaceRow::fingerprint($line), 'facts' => $line,
            ];
            if (count($rows) === 1000) {
                $this->writer->insert('geo_staged_places', $rows);
                $read += count($rows);
                $rows = [];
            }
        }
        $this->writer->insert('geo_staged_places', $rows);
        $read += count($rows);

        return $read - $this->setApartDoubles($country, $problems) - $this->setApartOrphans($country, $problems);
    }

    public function clear(string $country): void
    {
        if (!DB::table('geo_staged_places')->where('country_code', '<>', $country)->exists() && DB::transactionLevel() === 0) {
            DB::table('geo_staged_places')->truncate();

            return;
        }
        DB::table('geo_staged_places')->where('country_code', $country)->delete();
    }

    private function problemOf(mixed $row): ?string
    {
        if (!is_array($row) || !is_scalar($row['r'] ?? null)) {
            return 'not_a_place';
        }
        $level = is_string($row['l'] ?? null) ? PlaceLevel::tryFrom($row['l']) : null;

        return match (true) {
            (string) $row['r'] === '' || mb_strlen((string) $row['r']) > PlaceRow::MAX_REF => 'bad_number',
            $level === null => 'unknown_level',
            !isset($row['m']) && ($level === PlaceLevel::Country) !== !isset($row['u']) => 'no_parent',
            !is_string($row['n'] ?? null) || mb_strlen($row['n']) > PlaceRow::MAX_NAME || PlaceText::key($row['n']) === '' => 'no_name',
            !$this->isPoint($row['y'] ?? null, $row['x'] ?? null) => 'bad_point',
            !is_array($row['t'] ?? []) || count($row['t'] ?? []) > self::MAX_NAMES || !is_array($row['i'] ?? []) || !is_array($row['z'] ?? []) => 'bad_names',
            default => null,
        };
    }

    private function isPoint(mixed $latitude, mixed $longitude): bool
    {
        if ($latitude === null && $longitude === null) {
            return true;
        }

        return (is_int($latitude ?? 0) || is_float($latitude)) && (is_int($longitude ?? 0) || is_float($longitude)) && abs($latitude ?? 0) <= 90 && abs($longitude ?? 0) <= 180;
    }

    /** Of two rows with one number the first stays. */
    private function setApartDoubles(string $country, ReleaseProblems $problems): int
    {
        $doubles = DB::table('geo_staged_places')->where('country_code', $country)->groupBy('ref')->havingRaw('count(*) > 1')->pluck('ref')->all();
        $apart = 0;
        foreach (array_chunk($doubles, 500) as $some) {
            $positions = [];
            foreach (DB::table('geo_staged_places')->where('country_code', $country)->whereIn('ref', $some)->orderBy('position')->get(['ref', 'position'])->groupBy('ref') as $ref => $rows) {
                foreach ($rows->skip(1) as $row) {
                    $positions[] = $row->position;
                    $problems->add('double', (string) $ref, null);
                }
            }
            $apart += DB::table('geo_staged_places')->where('country_code', $country)->whereIn('position', $positions)->delete();
        }

        return $apart;
    }

    /**
     * A row whose parent is not before it has none: it is missing, was set apart itself, or the two go round in a ring. Read once from the first row to the last,
     * because one question over a country of a million rows would compare each with all.
     */
    private function setApartOrphans(string $country, ReleaseProblems $problems): int
    {
        $staged = static fn (): Builder => DB::table('geo_staged_places')->where('country_code', $country);
        $positions = [];
        $apart = 0;
        $after = -1;
        do {
            $rows = $staged()->where('position', '>', $after)->orderBy('position')->limit(1000)->get(['position', 'ref', 'parent_ref']);
            $after = (int) ($rows->last()->position ?? 0);
            $unknown = array_values(array_filter(array_map(strval(...), $rows->pluck('parent_ref')->filter()->unique()->all()), static fn (string $ref): bool => !isset($positions[$ref])));
            $positions += array_fill_keys($unknown, PHP_INT_MAX);
            foreach ($staged()->whereIn('ref', $unknown)->get(['ref', 'position']) as $parent) {
                $positions[$parent->ref] = (int) $parent->position;
            }
            $orphans = $rows->filter(static function (object $row) use (&$positions): bool {
                $isOrphan = $row->parent_ref !== null && $positions[$row->parent_ref] >= (int) $row->position;
                if ($isOrphan) {
                    $positions[$row->ref] = PHP_INT_MAX;
                }

                return $isOrphan;
            });
            foreach ($orphans as $orphan) {
                $problems->add('parent_missing', $orphan->ref, $orphan->parent_ref);
            }
            $apart += $orphans->isEmpty() ? 0 : $staged()->whereIn('position', $orphans->pluck('position')->all())->delete();
        } while ($rows->count() === 1000);

        return $apart;
    }
}
