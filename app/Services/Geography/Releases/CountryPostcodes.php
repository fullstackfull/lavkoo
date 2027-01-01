<?php

namespace App\Services\Geography\Releases;

use App\Services\Geography\Directory\PlaceNumbers;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Directory\PlaceWriter;
use App\Services\Geography\Package\Package;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Keeps the postcodes of a country: a code belongs to several places and a place to several codes, and a code nobody could place stands with its name alone. */
final class CountryPostcodes
{
    public function __construct(private readonly PlaceWriter $writer, private readonly PlaceNumbers $numbers)
    {
    }

    public function publish(Package $package, string $country, int $releaseId, int $placesSourceId, int $sourceId): void
    {
        $some = [];
        foreach ($package->lines($country, 'postcodes') as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && is_string($row['z'] ?? null) && PlaceText::postcode($row['z']) !== '') {
                $some[] = $row;
            }
            if (count($some) === 1000) {
                $this->write($country, $some, $releaseId, $placesSourceId, $sourceId);
                $some = [];
            }
        }
        $this->write($country, $some, $releaseId, $placesSourceId, $sourceId);
        $this->removeWhatIsNotNamed($country, $releaseId, $sourceId);
    }

    /**
     * Codes that came with a place itself.
     *
     * @param array<int, list<string>> $codes our number of a place => its codes
     */
    public function join(string $country, array $codes, int $sourceId, int $releaseId): void
    {
        foreach (array_chunk($codes, 500, true) as $some) {
            $wanted = [];
            foreach ($some as $list) {
                foreach ($list as $code) {
                    $wanted[PlaceText::postcode($code)] ??= ['z' => $code];
                }
            }
            unset($wanted['']);
            $ids = $this->numbersOf($country, $wanted, false, $releaseId, $sourceId);
            DB::table('geo_place_postcodes')->whereIn('place_id', array_keys($some))->where('source_id', $sourceId)->delete();
            $links = [];
            foreach ($some as $placeId => $list) {
                foreach ($list as $code) {
                    $id = $ids[PlaceText::postcode($code)] ?? null;
                    if ($id !== null) {
                        $links["{$placeId}:{$id}"] = ['place_id' => $placeId, 'postcode_id' => $id, 'found_by' => 'source', 'source_id' => $sourceId];
                    }
                }
            }
            $this->writer->insert('geo_place_postcodes', array_values($links), skipWhatIsThere: true);
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private function write(string $country, array $rows, int $releaseId, int $placesSourceId, int $sourceId): void
    {
        foreach ([false, true] as $isPrefix) {
            $wanted = [];
            foreach ($rows as $row) {
                if (isset($row['e']) === $isPrefix) {
                    $wanted[PlaceText::postcode($row['z'])] = $row;
                }
            }
            if ($wanted === []) {
                continue;
            }
            $ids = $this->numbersOf($country, $wanted, $isPrefix, $releaseId, $sourceId);
            $refs = array_map(strval(...), array_merge(...array_values(array_map(static fn (array $row): array => $row['r'] ?? [], $wanted))));
            $places = [];
            foreach (array_chunk(array_values(array_unique($refs)), 1000) as $some) {
                $places += DB::table('geo_place_refs')->where('source_id', $placesSourceId)->whereIn('ref', $some)->where('country_code', $country)->where('record_type', 'place')->pluck('place_id', 'ref')->all();
            }
            DB::table('geo_place_postcodes')->whereIn('postcode_id', array_values($ids))->where('source_id', $sourceId)->delete();
            $links = [];
            foreach ($wanted as $key => $row) {
                foreach ($row['r'] ?? [] as $ref) {
                    if (isset($places[$ref])) {
                        $links[] = ['place_id' => $places[$ref], 'postcode_id' => $ids[$key], 'found_by' => 'name', 'source_id' => $sourceId];
                    }
                }
            }
            $this->writer->insert('geo_place_postcodes', $links, skipWhatIsThere: true);
        }
    }

    /**
     * @param array<string|int, array<string, mixed>> $wanted key of a code => its row
     * @return array<string|int, int>
     */
    private function numbersOf(string $country, array $wanted, bool $isPrefix, int $releaseId, int $sourceId): array
    {
        $ids = [];
        foreach (array_chunk(array_map(strval(...), array_keys($wanted)), 1000) as $keys) {
            $ids += DB::table('geo_postcodes')->where('country_code', $country)->whereIn('code_key', $keys)->where('is_prefix', $isPrefix)->pluck('id', 'code_key')->all();
        }
        DB::table('geo_postcodes')->whereIn('id', array_values($ids))->where('source_id', $sourceId)->update(['release_id' => $releaseId]);
        $new = array_diff_key($wanted, $ids);
        if ($new === []) {
            return $ids;
        }
        $next = $this->numbers->take(PlaceNumbers::POSTCODES, count($new));
        $rows = [];
        foreach ($new as $key => $row) {
            $rows[] = [
                'id' => $next, 'country_code' => $country, 'code' => mb_substr((string) $row['z'], 0, 20), 'code_key' => (string) $key, 'is_prefix' => $isPrefix,
                'label' => isset($row['n']) ? mb_substr((string) $row['n'], 0, 180) : null, 'source_id' => $sourceId, 'release_id' => $releaseId,
            ];
            $ids[$key] = $next++;
        }
        $this->writer->insert('geo_postcodes', $rows);

        return $ids;
    }

    /** A code the source dropped goes, unless a person or another source joined it to a place. */
    public function removeWhatIsNotNamed(string $country, ?int $releaseId, int $sourceId): void
    {
        do {
            $ids = DB::table('geo_postcodes as c')->where('c.country_code', $country)->where('c.source_id', $sourceId)->when($releaseId !== null, static fn (Builder $query) => $query->where('c.release_id', '<>', $releaseId))
                ->leftJoin('geo_place_postcodes as l', static fn (JoinClause $join) => $join->on('l.postcode_id', '=', 'c.id')->where('l.source_id', '<>', $sourceId))
                ->whereNull('l.postcode_id')->limit(1000)->pluck('c.id')->all();
            DB::table('geo_place_postcodes')->whereIn('postcode_id', $ids)->delete();
            DB::table('geo_postcodes')->whereIn('id', $ids)->delete();
        } while ($ids !== []);
    }
}
