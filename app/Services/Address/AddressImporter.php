<?php

namespace App\Services\Address;

use App\Models\AddressCity;
use App\Models\AddressCityAlias;
use App\Models\AddressRegion;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Loads a region and city data file into the master lists, repeatably and without ever deleting anything.
 *
 * A file is `{"_meta": {"source": ..., "snapshot_date": ...}, "regions": [...]}` or `{"_meta": ..., "cities": [...]}`. Every row keeps
 * the id the source gave it (`ref`), so running the same file again changes nothing and a newer file updates the same rows: its
 * rank, coordinates and source date. An administrator's choices survive an import: whether a place is active, and (unless names are
 * explicitly refreshed) what it is called. Places that a newer file no longer lists are reported, never removed — an address or an
 * order may point at them.
 */
class AddressImporter
{
    private const CHUNK = 500;

    private const MAX_NAME_LENGTH = 191;

    private const MAX_REF_LENGTH = 64;

    private const MAX_CODE_LENGTH = 16;

    /** The sources whose files were written when there was one country, and so name none. */
    private const SAUDI_SOURCES = ['nad_snapshot_2022', 'spl_lookups_v3_1'];

    private const MAX_REGION_SORT = 65535;

    private const MAX_CITY_RANK = 4294967295;

    private const MAX_LATITUDE = 90;

    private const MAX_LONGITUDE = 180;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return array{regions: array<string, int>, cities: array<string, int>, aliases: array<string, int>, problems: list<string>, notes: list<string>, applied: bool}
     */
    public function import(?string $regionsPath, ?string $citiesPath, bool $apply, bool $refreshNames = false, ?string $aliasesPath = null): array
    {
        $report = ['regions' => $this->emptyCounts(), 'cities' => $this->emptyCounts(), 'aliases' => $this->emptyCounts(), 'problems' => [], 'notes' => [], 'applied' => $apply];

        $regionsFile = $regionsPath === null ? null : $this->read($regionsPath, 'regions');
        $citiesFile = $citiesPath === null ? null : $this->read($citiesPath, 'cities');
        $aliasesFile = $aliasesPath === null ? null : $this->read($aliasesPath, 'aliases');

        $run = function () use (&$report, $regionsFile, $citiesFile, $aliasesFile, $apply, $refreshNames): void {
            if ($regionsFile !== null) {
                [$report['regions'], $problems, $report['notes']] = $this->importRegions($regionsFile, $apply, $refreshNames);
                array_push($report['problems'], ...$problems);
            }
            if ($citiesFile !== null) {
                $announcedRegions = array_map(self::refOf(...), $regionsFile['regions'] ?? []);
                [$report['cities'], $problems] = $this->importCities($citiesFile, $apply, $refreshNames, $announcedRegions, $regionsFile);
                array_push($report['problems'], ...$problems);
            }
            if ($aliasesFile !== null) {
                $announcedCities = $citiesFile !== null && ($citiesFile['_meta']['source'] ?? null) === ($aliasesFile['_meta']['city_source'] ?? null)
                    ? array_map(self::refOf(...), $citiesFile['cities'])
                    : [];
                [$report['aliases'], $problems] = $this->importAliases($aliasesFile, $apply, $announcedCities);
                array_push($report['problems'], ...$problems);
            }
        };

        $apply ? DB::transaction($run) : $run();

        if ($apply) {
            $this->audit->record(action: 'address.imported', after: ['regions' => $report['regions'], 'cities' => $report['cities'], 'aliases' => $report['aliases']], context: [
                'regions_source' => $regionsFile['_meta']['source'] ?? null,
                'cities_source' => $citiesFile['_meta']['source'] ?? null,
                'aliases_source' => $aliasesFile['_meta']['source'] ?? null,
            ]);
            AddressSchema::flush();
        }

        return $report;
    }

    /** The ref a row announces, or an empty one for a row that is not an object or whose ref is not a plain value: the row itself is reported later. */
    private static function refOf(mixed $row): string
    {
        return is_array($row) && is_scalar($row['ref'] ?? null) ? (string) $row['ref'] : '';
    }

    /** @return array<string, mixed> */
    private function read(string $path, string $listKey): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException("The file {$path} cannot be read.");
        }

        $document = json_decode((string) file_get_contents($path), true);
        $source = is_array($document) ? ($document['_meta']['source'] ?? null) : null;
        if (!is_array($document) || !is_array($document[$listKey] ?? null) || !is_string($source) || $source === '' || mb_strlen($source) > 40) {
            throw new InvalidArgumentException("{$path} is not a {$listKey} data file: it needs a `_meta.source` of at most 40 characters and a `{$listKey}` list.");
        }

        return $document;
    }

    /** @return array{0: array<string, int>, 1: list<string>, 2: list<string>} */
    private function importRegions(array $file, bool $apply, bool $refreshNames): array
    {
        $counts = $this->emptyCounts();
        $problems = [];
        $notes = [];
        $source = (string) $file['_meta']['source'];
        $snapshot = $this->snapshotDate($file);
        $now = now();
        $country = $this->countryOf($file);
        if (!isset($file['_meta']['country']) && !in_array($source, self::SAUDI_SOURCES, true)) {
            $notes[] = "the file of {$source} names no country and is read as {$country}: write `_meta.country`";
        }

        foreach ($file['regions'] as $position => $row) {
            $problem = $this->regionProblem($row) ?? $this->anotherCountry((string) $row['code'], $country);
            if ($problem !== null) {
                $counts['skipped']++;
                $problems[] = "region row {$position}: {$problem}";

                continue;
            }

            $ref = (string) $row['ref'];
            $code = (string) $row['code'];
            $nameAr = $this->name($row['name_ar']);
            $nameEn = $this->name($row['name_en']);

            $existing = AddressRegion::query()->where('country_code', $country)->where('source', $source)->where('source_ref', $ref)->first()
                ?? AddressRegion::query()->where('country_code', $country)->where('code', $code)->first();

            if ($existing === null) {
                $counts['created']++;
                if ($apply) {
                    AddressRegion::create([
                        'country_code' => $country, 'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn,
                        'normalized_ar' => AddressText::key($nameAr), 'normalized_en' => AddressText::key($nameEn),
                        'sort_order' => (int) ($row['sort'] ?? 0), 'is_active' => true,
                        'source' => $source, 'source_ref' => $ref, 'source_updated_at' => $snapshot ?? $now,
                    ]);
                }

                continue;
            }

            $changes = ['source' => $source, 'source_ref' => $ref, 'source_updated_at' => $snapshot ?? $existing->source_updated_at];
            if ($refreshNames) {
                $changes += ['name_ar' => $nameAr, 'name_en' => $nameEn, 'normalized_ar' => AddressText::key($nameAr), 'normalized_en' => AddressText::key($nameEn)];
            }
            $existing->fill($changes);
            if ($existing->isDirty()) {
                $counts['updated']++;
                if ($apply) {
                    $existing->save();
                }
            } else {
                $counts['unchanged']++;
            }
        }

        return [$counts, $problems, $notes];
    }

    /**
     * @param list<string> $announcedRegions region refs the regions file of the same run lists: on a dry run they do not exist yet
     * @param array<string, mixed>|null $regionsFile the regions file of the same run
     * @return array{0: array<string, int>, 1: list<string>}
     */
    private function importCities(array $file, bool $apply, bool $refreshNames, array $announcedRegions, ?array $regionsFile): array
    {
        $counts = $this->emptyCounts();
        $problems = [];
        $source = (string) $file['_meta']['source'];
        $snapshot = $this->snapshotDate($file);
        $now = now();

        [$regionIds, $uncertainRegions] = $this->regionsOfTheFile($file, $regionsFile);
        $standing = 0;
        $seen = [];
        $batch = [];
        $existing = collect();

        foreach ($file['cities'] as $position => $row) {
            if ($position % self::CHUNK === 0) {
                $refs = array_values(array_filter(array_map(self::refOf(...), array_slice($file['cities'], $position, self::CHUNK)), static fn (string $ref): bool => $ref !== ''));
                $existing = AddressCity::query()->where('source', $source)->whereIn('source_ref', $refs)->get()->keyBy('source_ref');
            }
            $problem = $this->cityProblem($row);
            if ($problem === null && isset($seen[(string) $row['ref']])) {
                $problem = "ref {$row['ref']} repeated";
            }
            if ($problem !== null) {
                $counts['skipped']++;
                $problems[] = "row {$position}: {$problem}";

                continue;
            }

            $ref = (string) $row['ref'];
            $nameAr = $this->name($row['ar']);
            $nameEn = $this->name($row['en']);
            $regionRef = (string) $row['region'];
            $regionId = $regionIds[$regionRef] ?? (!$apply && in_array($regionRef, $announcedRegions, true) ? 0 : null);
            $seen[$ref] = true;
            if ($regionId === null) {
                $counts['skipped']++;
                $problems[] = isset($uncertainRegions[$regionRef])
                    ? "ref {$ref}: region {$regionRef} is a region of more than one country: write `_meta.country`"
                    : "ref {$ref}: region {$regionRef} is not in the region list";
                $standing += $existing->has($ref) ? 1 : 0;

                continue;
            }

            $current = $existing->get($ref);
            $standing += $current === null ? 0 : 1;
            if ($current === null) {
                $counts['created']++;
                $batch[] = [
                    'region_id' => $regionId, 'name_ar' => $nameAr, 'name_en' => $nameEn,
                    'normalized_ar' => AddressText::key($nameAr), 'normalized_en' => AddressText::key($nameEn),
                    'latitude' => $row['lat'] ?? null, 'longitude' => $row['lon'] ?? null, 'sort_order' => max(0, (int) ($row['rank'] ?? 0)), 'is_active' => true,
                    'source' => $source, 'source_ref' => $ref, 'source_updated_at' => $snapshot ?? $now,
                    'created_at' => $now, 'updated_at' => $now,
                ];
                if ($apply && count($batch) >= self::CHUNK) {
                    AddressCity::query()->insert($batch);
                    $batch = [];
                }

                continue;
            }

            $current->fill([
                'latitude' => $row['lat'] ?? null, 'longitude' => $row['lon'] ?? null,
                'sort_order' => max(0, (int) ($row['rank'] ?? 0)), 'source_updated_at' => $snapshot ?? $current->source_updated_at,
            ]);
            if ($refreshNames) {
                $current->fill(['name_ar' => $nameAr, 'name_en' => $nameEn, 'normalized_ar' => AddressText::key($nameAr), 'normalized_en' => AddressText::key($nameEn)]);
            }
            if ($current->isDirty()) {
                $counts['updated']++;
                if ($apply) {
                    $current->save();
                }
            } else {
                $counts['unchanged']++;
            }
        }

        if ($apply && $batch !== []) {
            AddressCity::query()->insert($batch);
        }

        $counts['not_in_file'] = max(0, AddressCity::query()->where('source', $source)->count() - $standing - $counts['created'] * (int) $apply);

        return [$counts, $problems];
    }

    /**
     * Curated alternative spellings. An alias an administrator already pointed at another city is never overridden.
     *
     * @param list<string> $announcedCities refs of the cities file of the same run: on a dry run they do not exist yet
     * @return array{0: array<string, int>, 1: list<string>}
     */
    private function importAliases(array $file, bool $apply, array $announcedCities): array
    {
        $counts = $this->emptyCounts();
        $problems = [];
        $citySource = (string) ($file['_meta']['city_source'] ?? '');
        $cityIds = [];
        $plannedCityRefs = [];
        $aliasNamespace = app(CityAliasNamespace::class);

        foreach (array_values($file['aliases']) as $position => $row) {
            if ($position % self::CHUNK === 0) {
                $refs = array_map(static fn (mixed $alias): string => is_array($alias) && is_scalar($alias['city_ref'] ?? null) ? (string) $alias['city_ref'] : '', array_slice($file['aliases'], $position, self::CHUNK));
                $cityIds = AddressCity::query()->where('source', $citySource)->whereIn('source_ref', array_unique($refs))->pluck('id', 'source_ref')->all();
            }
            $alias = $this->name($row['alias'] ?? null);
            $key = AddressText::key($alias);
            $cityRef = (string) ($row['city_ref'] ?? '');
            $cityId = $cityIds[$cityRef] ?? (!$apply && in_array($cityRef, $announcedCities, true) ? 0 : null);

            if ($key === '' || $cityId === null) {
                $counts['skipped']++;
                $problems[] = $key === '' ? 'alias without a name' : "alias {$alias}: city {$cityRef} is not in the city list";

                continue;
            }

            // An alias belongs to the namespace of ITS CITY's country (H1-10), so a second country importing the same spelling of its own
            // city neither collides with the first nor is read for it. Every city of a one-country platform answers `''`, the default
            // storefront's namespace, which is where every alias already is.
            $namespace = $aliasNamespace->forCity($cityId ?: null);
            $existing = $aliasNamespace->narrow(AddressCityAlias::query(), $namespace)->where('normalized_alias', $key)->first();
            if ($existing === null && !array_key_exists($key, $plannedCityRefs)) {
                $counts['created']++;
                if ($apply) {
                    AddressCityAlias::create($aliasNamespace->stamp($namespace) + ['city_id' => $cityId, 'alias' => $alias, 'normalized_alias' => $key, 'source' => 'curated']);
                } else {
                    $plannedCityRefs[$key] = $cityRef;
                }
            } elseif ($existing !== null ? $existing->city_id === $cityId : $plannedCityRefs[$key] === $cityRef) {
                $counts['unchanged']++;
            } else {
                $counts['skipped']++;
                $problems[] = "alias {$alias}: already points at another city, kept";
            }
        }

        return [$counts, $problems];
    }

    /** @return array<string, int> */
    private function emptyCounts(): array
    {
        return ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'not_in_file' => 0];
    }

    private function name(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    }

    /**
     * The country a regions file is about: `_meta.country`, or Saudi Arabia when it names none.
     *
     * Saudi Arabia is the default because the only file that existed before the other five markets had their own was the Saudi one, and a
     * file written then must keep importing into exactly the country it imported into. A code that is not two letters is refused rather
     * than guessed, because a region written under the wrong country is a region every address of two markets can then match.
     */
    private function countryOf(array $file): string
    {
        $named = $file['_meta']['country'] ?? null;

        if ($named === null) {
            return 'SA';
        }

        $country = strtoupper(trim((string) $named));

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new InvalidArgumentException("`_meta.country` must be a two-letter country code; `{$named}` is not one.");
        }

        return $country;
    }

    /** A code of ISO 3166-2 says its country itself, so a file read as another one's is a mistake and not an import. */
    private function anotherCountry(string $code, string $country): ?string
    {
        return preg_match('/^([A-Z]{2})-/', $code, $found) === 1 && $found[1] !== $country ? "code {$code} is not one of {$country}" : null;
    }

    /**
     * A ref is a number of its SOURCE, so "1" may be a region of two countries. The regions are read within the country the cities file names; a file that names
     * none takes the country of the regions file beside it, and without one only a ref that means one region anywhere is believed.
     *
     * @return array{0: array<string, int>, 1: array<string, true>} the id of each ref, and the refs that mean more than one region
     */
    private function regionsOfTheFile(array $file, ?array $regionsFile): array
    {
        $country = isset($file['_meta']['country']) ? $this->countryOf($file) : ($regionsFile === null ? null : $this->countryOf($regionsFile));
        $source = (string) $file['_meta']['source'];
        $near = array_filter([$file['_meta']['region_source'] ?? null, $regionsFile['_meta']['source'] ?? null, $source], is_string(...));
        $ids = $uncertain = [];

        $regions = AddressRegion::query()->when($country !== null, static fn ($query) => $query->where('country_code', $country))->whereNotNull('source_ref')->orderBy('id')->get(['id', 'source', 'source_ref']);
        foreach ($regions->groupBy('source_ref') as $ref => $ofTheRef) {
            $nearest = $ofTheRef->whereIn('source', $near);
            $chosen = $ofTheRef->count() === 1 ? $ofTheRef : $nearest;
            if ($chosen->count() === 1) {
                $ids[(string) $ref] = (int) $chosen->first()->id;
            } else {
                $uncertain[(string) $ref] = true;
            }
        }

        return [$ids, $uncertain];
    }

    /** What keeps a row of the regions file from being stored (the same answer for a dry run and for the import), or null when it can be. */
    private function regionProblem(mixed $row): ?string
    {
        if (!is_array($row)) {
            return 'not an object';
        }

        return $this->identifierProblem(value: $row['ref'] ?? null, label: 'ref', maxLength: self::MAX_REF_LENGTH)
            ?? $this->identifierProblem(value: $row['code'] ?? null, label: 'code', maxLength: self::MAX_CODE_LENGTH)
            ?? $this->nameProblem($row['name_ar'] ?? null, 'name_ar')
            ?? $this->nameProblem($row['name_en'] ?? null, 'name_en')
            ?? $this->numberProblem(value: $row['sort'] ?? null, label: 'sort', max: self::MAX_REGION_SORT);
    }

    /** What keeps a row of the cities file from being stored, or null when it can be. */
    private function cityProblem(mixed $row): ?string
    {
        if (!is_array($row)) {
            return 'not an object';
        }

        return $this->identifierProblem(value: $row['ref'] ?? null, label: 'ref', maxLength: self::MAX_REF_LENGTH)
            ?? $this->identifierProblem(value: $row['region'] ?? null, label: 'region', maxLength: self::MAX_REF_LENGTH)
            ?? $this->nameProblem($row['ar'] ?? null, 'ar')
            ?? $this->nameProblem($row['en'] ?? null, 'en')
            ?? $this->numberProblem(value: $row['lat'] ?? null, label: 'lat', max: self::MAX_LATITUDE, min: -self::MAX_LATITUDE)
            ?? $this->numberProblem(value: $row['lon'] ?? null, label: 'lon', max: self::MAX_LONGITUDE, min: -self::MAX_LONGITUDE)
            ?? $this->numberProblem(value: $row['rank'] ?? null, label: 'rank', max: self::MAX_CITY_RANK);
    }

    private function identifierProblem(mixed $value, string $label, int $maxLength): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return "no {$label}";
        }

        $text = (string) $value;

        return $text === '' || mb_strlen($text) > $maxLength ? "{$label} is empty or longer than {$maxLength} characters" : null;
    }

    private function nameProblem(mixed $value, string $label): ?string
    {
        $name = $this->name($value);

        return $name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH || AddressText::key($name) === ''
            ? "{$label} is empty, longer than " . self::MAX_NAME_LENGTH . ' characters, or has no letter or digit'
            : null;
    }

    /** A number a column can hold; a value that is absent (null) is fine. */
    private function numberProblem(mixed $value, string $label, float|int $max, float|int $min = 0): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return "{$label} is not a number";
        }

        return $value < $min || $value > $max ? "{$label} is outside {$min} to {$max}" : null;
    }

    private function snapshotDate(array $file): ?Carbon
    {
        $date = $file['_meta']['snapshot_date'] ?? null;

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? Carbon::parse($date) : null;
    }
}
