<?php

namespace App\Services\Geography\Releases;

use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Directory\ChosenLevels;
use App\Services\Geography\Directory\KeptByAPerson;
use App\Services\Geography\Directory\PlaceKeys;
use App\Services\Geography\Directory\PlaceNumbers;
use App\Services\Geography\Directory\PlaceTree;
use App\Services\Geography\Directory\PlaceUses;
use App\Services\Geography\Directory\PlaceWriter;
use App\Services\Geography\Directory\SelectablePlaces;
use App\Services\Geography\Package\Package;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Brings what was laid beside the directory into it, a whole country in one transaction: whoever searches meanwhile finds the country as it was, and after it
 * as it is. A place that is known keeps its number, and keeps whatever a person decided about it.
 */
final class CountryPublisher
{
    public const NOT_NAMED_ANY_MORE = 'not_in_release';

    /** @var array<string, array{0: int, 1: string}> number of a source => our number and the way to what is under it */
    private array $parents = [];

    /** @var array<int, true> */
    private array $recount = [];

    public function __construct(
        private readonly PlaceWriter $writer,
        private readonly PlaceNumbers $numbers,
        private readonly PlaceTree $tree,
        private readonly PlaceUses $uses,
        private readonly Sources $sources,
        private readonly ChosenLevels $chosen,
        private readonly SelectablePlaces $selectable,
        private readonly CountryCheck $check,
        private readonly CountryPostcodes $postcodes,
    ) {
    }

    /**
     * @param array<string, mixed> $about what the package says of the country itself
     * @param array<string, int> $counts
     */
    public function publish(Package $package, string $country, int $releaseId, int $sourceId, bool $isWhole, array $about, array $counts, ReleaseProblems $problems): void
    {
        $this->parents = [];
        $this->recount = [];
        $this->giveNumbers($country, $counts[CountryCheck::NEW]);
        $nothingMoved = $counts[CountryCheck::NEW] + $counts[CountryCheck::CHANGED] + $counts['missing'] === 0;

        DB::transaction(function () use ($package, $country, $releaseId, $sourceId, $isWhole, $about, $nothingMoved, $problems): void {
            DB::table('geo_countries')->insertOrIgnore(['code' => $country, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('geo_countries')->where('code', $country)->lockForUpdate()->first();
            if (!$nothingMoved) {
                $codes = $this->writeRows($country, $releaseId, $sourceId, $problems);
                if ($isWhole) {
                    $this->putAwayWhatIsMissing($country, $releaseId, $sourceId);
                }
                $this->tree->noteChildren(...array_keys($this->recount));
                if ($this->chosen->hasDivisions($country)) {
                    $this->selectable->settle($country);
                }
                $this->postcodes->join($country, $codes, $sourceId, $releaseId);
            }
            if ($package->file($country, 'postcodes') !== null) {
                $this->postcodes->publish($package, $country, $releaseId, $sourceId, $this->sources->number('geonames_postal', $package->manifest['sources']['geonames_postal'] ?? null));
            }
            $this->writeCountry($country, $releaseId, $sourceId, $about, $isWhole);
        });
        $this->parents = [];
    }

    /** Numbers are taken before the transaction, so that nobody who adds a place by hand waits for an import to end. */
    private function giveNumbers(string $country, int $new): void
    {
        if ($new === 0) {
            return;
        }
        $staged = static fn () => DB::table('geo_staged_places')->where('country_code', $country);
        $last = (int) $staged()->max('position');
        if (!$staged()->where('change', '<>', CountryCheck::NEW)->exists() && $last - $new < 1000) {
            $first = $this->numbers->take(PlaceNumbers::PLACES, $last);
            $staged()->update(['place_id' => DB::raw(($first - 1) . ' + position')]);

            return;
        }

        $next = $this->numbers->take(PlaceNumbers::PLACES, $new);
        $after = -1;
        do {
            $positions = $staged()->where('change', CountryCheck::NEW)->where('position', '>', $after)->orderBy('position')->limit(1000)->pluck('position');
            foreach ($positions as $position) {
                $staged()->where('position', $position)->update(['place_id' => $next++]);
            }
            $after = (int) $positions->last();
        } while ($positions->count() === 1000);
    }

    /** @return array<int, list<string>> postcodes that came with the places themselves, by our number */
    private function writeRows(string $country, int $releaseId, int $sourceId, ReleaseProblems $problems): array
    {
        $codes = [];
        foreach ([CountryCheck::NEW, CountryCheck::CHANGED] as $change) {
            $after = -1;
            do {
                $rows = DB::table('geo_staged_places')->where('country_code', $country)->where('change', $change)->where('position', '>', $after)
                    ->orderBy('position')->limit((int) config('geography.install.chunk'))->get(['position', 'ref', 'parent_ref', 'level', 'fingerprint', 'place_id', 'facts']);
                $after = (int) ($rows->last()->position ?? 0);
                $rows = $rows->map(static function (object $row): object {
                    $row->facts = json_decode($row->facts, true);

                    return $row;
                });
                $this->findParents($country, $rows);
                $change === CountryCheck::NEW
                    ? $this->insert($country, $rows, $releaseId, $sourceId, $problems)
                    : $this->change($country, $rows, $releaseId, $sourceId, $problems);
                foreach ($rows as $row) {
                    if (isset($row->facts['z'])) {
                        $codes[(int) $row->place_id] = $row->facts['z'];
                    }
                }
            } while ($rows->count() === (int) config('geography.install.chunk'));
        }

        return $codes;
    }

    /** @param Collection<int, object> $rows */
    private function insert(string $country, Collection $rows, int $releaseId, int $sourceId, ReleaseProblems $problems): void
    {
        $now = now()->toDateTimeString();
        $places = $names = $keys = $refs = [];
        $above = $this->askedFor($rows);
        foreach ($rows as $row) {
            $facts = $row->facts;
            $joined = isset($facts['m']) ? (int) $facts['m'] : null;
            if ($joined !== null) {
                $this->joinTo($country, $joined, $row, $sourceId, $problems);
                continue;
            }
            $way = $this->way($row);
            if ($way === null) {
                $problems->add('parent_missing', $row->ref, $row->parent_ref);
                continue;
            }
            $id = (int) $row->place_id;
            $places[] = ['id' => $id, 'country_code' => $country, 'parent_id' => $way[0], 'path' => $way[1]] + $this->columns($facts, $country, $sourceId)
                + ['has_children' => !empty($facts['c']), 'source_id' => $sourceId, 'release_id' => $releaseId, 'created_at' => $now, 'updated_at' => $now];
            if (!empty($facts['c']) || isset($above[$row->ref])) {
                $this->parents[$row->ref] = [$id, "{$way[1]}{$id}/"];
            }
            array_push($names, ...$this->names($id, $facts, $sourceId));
            array_push($refs, ...$this->refs($id, $country, $row, $sourceId));
            $place = $places[count($places) - 1];
            array_push($keys, ...PlaceKeys::rows(
                placeId: $id, country: $country, status: $place['status'], isSelectable: $place['is_selectable'], weight: $place['weight'],
                names: [$facts['n'], ...array_column($facts['t'] ?? [], 1)],
            ));
            if (empty($facts['c']) && $way[0] !== null) {
                $this->recount[$way[0]] = true;
            }
        }
        $this->writer->insert('geo_places', $places);
        $this->writer->insert('geo_place_names', $names);
        $this->writer->insert('geo_place_keys', $keys);
        $this->writer->insert('geo_place_refs', $refs, skipWhatIsThere: true);
    }

    /** @param Collection<int, object> $rows */
    private function change(string $country, Collection $rows, int $releaseId, int $sourceId, ReleaseProblems $problems): void
    {
        $ids = $rows->pluck('place_id')->map(static fn (mixed $number): int => (int) $number)->all();
        $standing = DB::table('geo_places')->whereIn('id', $ids)->get()->keyBy('id');
        [$rows, $joined] = $rows->partition(static fn (object $row): bool => $standing[$row->place_id]->source_id == $sourceId);
        foreach ($joined as $row) {
            $this->joinTo($country, (int) $row->place_id, $row, $sourceId, $problems);
        }
        $ids = $rows->pluck('place_id')->map(static fn (mixed $number): int => (int) $number)->all();
        $refused = DB::table('geo_place_names')->whereIn('place_id', $ids)->where('is_refused', true)->get(['place_id', 'name'])->groupBy('place_id')->map(static fn (Collection $some): array => $some->pluck('name')->all());
        $used = $this->uses->used($rows->filter(function (object $row) use ($standing): bool {
            $way = $this->way($row);

            return $way === null || $way[0] != $standing[$row->place_id]->parent_id || $row->level !== $standing[$row->place_id]->level;
        })->pluck('place_id')->map(static fn (mixed $number): int => (int) $number)->values()->all());

        $names = $refs = $changes = [];
        $above = $this->askedFor($rows);
        foreach ($rows as $row) {
            $id = (int) $row->place_id;
            $place = $standing[$id];
            $facts = $row->facts;
            $way = $this->way($row);
            $written = $this->columns($facts, $country, $sourceId);
            $mayMove = $way !== null && !isset($used[$id]);
            if ($mayMove) {
                $written += ['parent_id' => $way[0], 'path' => $way[1]];
            } else {
                $problems->add($way === null ? 'parent_missing' : 'moved_and_in_use', $row->ref, $place->name);
                unset($written['level'], $written['is_selectable']);
                $row->fingerprint = null;
            }
            $written = array_diff_key($written, array_flip($this->columnsKept(KeptByAPerson::read($place->kept))));
            if ($place->status === PlaceStatus::Merged->value) {
                unset($written['status'], $written['status_reason']);
            }

            $changed = array_filter($written, static fn (mixed $value, string $column): bool => $value != $place->{$column}, ARRAY_FILTER_USE_BOTH);
            if ($changed !== []) {
                DB::table('geo_places')->where('id', $id)->update($changed + ['release_id' => $releaseId, 'updated_at' => now()]);
            }
            $told = array_intersect_key($changed, array_flip(['name', 'level', 'parent_id', 'status']));
            if ($told !== []) {
                $changes[] = [
                    'place_id' => $id, 'country_code' => $country, 'action' => 'release', 'before' => json_encode(array_intersect_key((array) $place, $told), JSON_UNESCAPED_UNICODE),
                    'after' => json_encode($told, JSON_UNESCAPED_UNICODE), 'release_id' => $releaseId, 'created_at' => now(),
                ];
            }
            if (array_key_exists('parent_id', $changed) || array_key_exists('status', $changed)) {
                $this->recount += array_fill_keys(array_filter([(int) $place->parent_id, (int) ($changed['parent_id'] ?? 0)]), true);
            }
            if (isset($changed['path']) && $this->tree->carryAlong($id, $country, $place->path, $changed['path']) > 0) {
                $this->parents = [];
                $this->findParents($country, $rows);
                $standing = DB::table('geo_places')->whereIn('id', $ids)->get()->keyBy('id');
            }
            if (!empty($facts['c']) || isset($above[$row->ref])) {
                $this->parents[$row->ref] = [$id, ($changed['path'] ?? $place->path) . "{$id}/"];
            }
            array_push($names, ...array_values(array_filter($this->names($id, $facts, $sourceId), static fn (array $name): bool => !in_array($name['name'], $refused[$id] ?? [], true))));
            array_push($refs, ...$this->refs($id, $country, $row, $sourceId));
        }
        DB::table('geo_place_names')->whereIn('place_id', $ids)->where('source_id', $sourceId)->whereNull('written_by')->where('is_refused', false)->delete();
        $this->writer->insert('geo_place_names', $names);
        DB::table('geo_place_refs')->whereIn('place_id', $ids)->where('source_id', $sourceId)->delete();
        $this->writer->insert('geo_place_refs', $refs, skipWhatIsThere: true);
        $this->writer->insert('geo_place_changes', $changes);
        $this->writer->rebuildKeys(...$ids);
    }

    /** A row of a further source that a person or a proof led to a place we have: its names and its number are added, and nothing of the place is changed. */
    private function joinTo(string $country, int $placeId, object $row, int $sourceId, ReleaseProblems $problems): void
    {
        $refused = DB::table('geo_places')->where('id', $placeId)->where('country_code', $country)->where('status', '<>', PlaceStatus::Merged->value)->doesntExist();
        if ($refused) {
            $problems->add('place_to_join_missing', $row->ref, (string) $placeId);

            return;
        }
        $row->place_id = $placeId;
        DB::table('geo_staged_places')->where('country_code', $country)->where('position', $row->position)->update(['place_id' => $placeId]);
        $facts = $row->facts;
        if (isset($facts['a'])) {
            $this->parents[$row->ref] = [$placeId, DB::table('geo_places')->where('id', $placeId)->value('path') . "{$placeId}/"];

            return;
        }
        $facts['t'] = [['', $facts['n'], 'variant'], ...($facts['t'] ?? [])];
        DB::table('geo_place_names')->where('place_id', $placeId)->where('source_id', $sourceId)->whereNull('written_by')->where('is_refused', false)->delete();
        DB::table('geo_place_refs')->where('place_id', $placeId)->where('source_id', $sourceId)->where('ref', $row->ref)->delete();
        $standing = DB::table('geo_place_names')->where('place_id', $placeId)->pluck('name')->push(DB::table('geo_places')->where('id', $placeId)->value('name'))->all();
        $this->writer->insert('geo_place_names', array_values(array_filter($this->names($placeId, $facts, $sourceId), static fn (array $name): bool => !in_array($name['name'], $standing, true))));
        $this->writer->insert('geo_place_refs', $this->refs($placeId, $country, $row, $sourceId, 'joined'), skipWhatIsThere: true);
        $this->writer->rebuildKeys($placeId);
        $this->parents[$row->ref] = [$placeId, DB::table('geo_places')->where('id', $placeId)->value('path') . "{$placeId}/"];
    }

    /** Takes back everything one source gave a country. Its places are put away and keep their numbers; what it added to the places of others is gone. */
    public function withdraw(string $country, int $releaseId, int $sourceId): void
    {
        $this->recount = [];
        DB::transaction(function () use ($country, $releaseId, $sourceId): void {
            $this->putAwayWhatIsMissing($country, $releaseId, $sourceId);
            do {
                $joined = DB::table('geo_place_refs as r')->join('geo_places as p', 'p.id', '=', 'r.place_id')->where('p.country_code', $country)->where('r.source_id', $sourceId)
                    ->where('p.source_id', '<>', $sourceId)->distinct()->limit(500)->pluck('p.id')->all();
                DB::table('geo_place_names')->whereIn('place_id', $joined)->where('source_id', $sourceId)->whereNull('written_by')->delete();
                DB::table('geo_place_refs')->whereIn('place_id', $joined)->where('source_id', $sourceId)->delete();
                $this->writer->rebuildKeys(...$joined);
            } while ($joined !== []);
            $this->postcodes->removeWhatIsNotNamed($country, null, $sourceId);
            $this->tree->noteChildren(...array_keys($this->recount));
        });
    }

    private function putAwayWhatIsMissing(string $country, int $releaseId, int $sourceId): void
    {
        do {
            $rows = $this->check->missing($country, $sourceId)->limit(500)->get(['p.id', 'p.parent_id', 'p.status', 'p.kept']);
            $ids = $rows->pluck('id')->all();
            DB::table('geo_place_refs')->whereIn('place_id', $ids)->where('source_id', $sourceId)->update(['missing_since' => $releaseId]);
            $put = $rows->filter(static fn (object $row): bool => $row->status === PlaceStatus::Active->value && !in_array(KeptByAPerson::STATUS, KeptByAPerson::read($row->kept), true));
            DB::table('geo_places')->whereIn('id', $put->pluck('id')->all())->update(['status' => PlaceStatus::Held->value, 'status_reason' => self::NOT_NAMED_ANY_MORE, 'release_id' => $releaseId, 'updated_at' => now()]);
            DB::table('geo_place_keys')->whereIn('place_id', $put->pluck('id')->all())->update(['offered' => PlaceKeys::NOT_OFFERED]);
            $this->writer->insert('geo_place_changes', $put->map(static fn (object $row): array => [
                'place_id' => $row->id, 'country_code' => $country, 'action' => self::NOT_NAMED_ANY_MORE, 'before' => json_encode(['status' => $row->status]),
                'after' => json_encode(['status' => PlaceStatus::Held->value]), 'release_id' => $releaseId, 'created_at' => now(),
            ])->values()->all());
            $this->recount += array_fill_keys($put->pluck('parent_id')->filter()->map(static fn (mixed $number): int => (int) $number)->all(), true);
        } while ($rows->count() === 500);
    }

    /** @param Collection<int, object> $rows */
    private function findParents(string $country, Collection $rows): void
    {
        $unknown = array_diff($rows->pluck('parent_ref')->filter()->unique()->map(static fn (mixed $ref): string => (string) $ref)->all(), array_map(strval(...), array_keys($this->parents)));
        if ($unknown === []) {
            return;
        }
        $found = DB::table('geo_staged_places as s')->join('geo_places as p', 'p.id', '=', 's.place_id')->where('s.country_code', $country)->whereIn('s.ref', array_values($unknown))->get(['s.ref', 'p.id', 'p.path']);
        foreach ($found as $row) {
            $this->parents[$row->ref] = [(int) $row->id, "{$row->path}{$row->id}/"];
        }
    }

    /**
     * The mark `c` speaks of places in use alone; a place of old may lie under one that has no other.
     *
     * @param Collection<int, object> $rows
     * @return array<string, int>
     */
    private function askedFor(Collection $rows): array
    {
        return array_flip($rows->pluck('parent_ref')->filter()->all());
    }

    /** @return array{0: int|null, 1: string}|null null where the parent is not in the directory */
    private function way(object $row): ?array
    {
        return $row->parent_ref === null ? [null, '/'] : ($this->parents[$row->parent_ref] ?? null);
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function columns(array $facts, string $country, int $sourceId): array
    {
        $hasPoint = isset($facts['y'], $facts['x']);

        return [
            'level' => $facts['l'], 'kind' => isset($facts['k']) ? mb_substr((string) $facts['k'], 0, 12) : null, 'name' => $facts['n'],
            'latitude' => $hasPoint ? (float) $facts['y'] : null, 'longitude' => $hasPoint ? (float) $facts['x'] : null, 'coordinates_source_id' => $hasPoint ? $sourceId : null,
            'population' => isset($facts['p']) ? max(0, (int) $facts['p']) : null, 'weight' => max(0, min(255, (int) ($facts['w'] ?? 0))),
            'status' => ($facts['s'] ?? 'active') === PlaceStatus::Historic->value ? PlaceStatus::Historic->value : PlaceStatus::Active->value, 'status_reason' => null,
            'is_selectable' => $this->chosen->isChosen($country, $facts['l']),
        ];
    }

    /**
     * @param list<string> $kept
     * @return list<string>
     */
    private function columnsKept(array $kept): array
    {
        $columns = [];
        foreach ($kept as $what) {
            array_push($columns, ...match ($what) {
                KeptByAPerson::NAME => ['name'],
                KeptByAPerson::LEVEL => ['level', 'is_selectable'],
                KeptByAPerson::PARENT => ['parent_id', 'path'],
                KeptByAPerson::STATUS => ['status', 'status_reason'],
                KeptByAPerson::POINT => ['latitude', 'longitude', 'coordinates_source_id'],
                KeptByAPerson::CHOICE => ['is_selectable'],
                default => [],
            });
        }

        return $columns;
    }

    /**
     * @param array<string, mixed> $facts
     * @return list<array<string, mixed>>
     */
    private function names(int $placeId, array $facts, int $sourceId): array
    {
        $rows = [];
        foreach ($facts['t'] ?? [] as $name) {
            $rows[] = [
                'place_id' => $placeId, 'language' => (string) $name[0], 'name' => (string) $name[1], 'kind' => (string) $name[2], 'is_preferred' => (bool) ($name[3] ?? false),
                'used_from' => ($name[4] ?? '') ?: null, 'used_to' => ($name[5] ?? '') ?: null, 'source_id' => $sourceId,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function refs(int $placeId, string $country, object $row, int $sourceId, ?string $evidence = null): array
    {
        $rows = [[
            'source_id' => $sourceId, 'country_code' => $country, 'ref' => $row->ref, 'place_id' => $placeId, 'record_type' => 'place', 'fingerprint' => $row->fingerprint, 'evidence' => $evidence, 'missing_since' => null,
        ]];
        foreach ($row->facts['i'] ?? [] as [$of, $ref]) {
            $rows[] = [
                'source_id' => $sourceId, 'country_code' => $country, 'ref' => mb_substr("{$of}:{$ref}", 0, 64), 'place_id' => $placeId, 'record_type' => mb_substr((string) $of, 0, 16), 'fingerprint' => null, 'evidence' => null, 'missing_since' => null,
            ];
        }

        return $rows;
    }

    /** @param array<string, mixed> $about */
    private function writeCountry(string $country, int $releaseId, int $sourceId, array $about, bool $isWhole): void
    {
        if (!$isWhole) {
            return;
        }
        $placeId = DB::table('geo_places')->where('country_code', $country)->where('level', 'country')->where('source_id', $sourceId)->orderBy('id')->value('id');
        DB::table('geo_countries')->where('code', $country)->update(array_filter([
            'place_id' => $placeId,
            'iso3' => isset($about['iso3']) ? mb_substr($about['iso3'], 0, 3) : null,
            'iso_numeric' => isset($about['iso_numeric']) ? mb_substr($about['iso_numeric'], 0, 3) : null,
            'languages' => isset($about['languages']) ? mb_substr($about['languages'], 0, 191) : null,
            'calling_code' => isset($about['calling_code']) ? mb_substr($about['calling_code'], 0, 32) : null,
            'postal_format' => isset($about['postal_format']) ? mb_substr($about['postal_format'], 0, 120) : null,
            'postal_pattern' => isset($about['postal_pattern']) ? mb_substr($about['postal_pattern'], 0, 500) : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '') + ['release_id' => $releaseId, 'released_at' => now(), 'updated_at' => now()]);
    }
}
