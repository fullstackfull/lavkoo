<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Data\CountryForm;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/** The template of a country: what the shop wrote for it, or the one that comes with the software, set against what the directory really holds. */
#[Scoped]
final class CountryForms implements DescribesCountries
{
    public const LISTED = 'listed';

    public const NOT_HERE = 'not_here';

    public const NONE = 'none';

    public const USES = ['required', 'optional', 'hidden'];

    private const EVERY_OTHER_COUNTRY = '*';

    /** @var array<string, array{levels: list<array<string, mixed>>, fields: list<array<string, mixed>>}>|null */
    private ?array $shipped = null;

    public function countries(?string $language = null): array
    {
        $language ??= PlaceReader::language();
        $rows = DB::table('geo_countries as c')->leftJoin('geo_places as p', 'p.id', '=', 'c.place_id')->orderBy('c.code')->get(['c.code', 'c.place_id', 'c.release_id', 'p.name']);
        $names = DB::table('geo_place_names')->whereIn('place_id', $rows->pluck('place_id')->filter()->all())->where('language', $language)
            ->where('is_refused', false)->whereNotIn('kind', ['old', 'common'])
            ->orderByRaw('case when written_by is null then 0 else 1 end')->orderBy('is_preferred')->orderByDesc('id')->pluck('name', 'place_id');

        return $rows->map(static fn (object $row): array => [
            'code' => $row->code,
            'name' => $names[$row->place_id] ?? $row->name ?? $row->code,
            'place_id' => $row->place_id === null ? null : (int) $row->place_id,
            'has_places' => $row->release_id !== null,
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function form(string $country): ?CountryForm
    {
        $country = strtoupper($country);
        $row = DB::table('geo_countries as c')->leftJoin('geo_releases as r', 'r.id', '=', 'c.release_id')->where('c.code', $country)->first(['c.*', 'r.version']);
        if ($row === null) {
            return null;
        }

        $template = $this->template($country);
        $named = array_column($template['levels'], null, 'code');
        $isItsOwn = $template['is_its_own'];
        $levels = [];
        foreach (PlaceLevel::codes() as $code) {
            $isThere = $code !== PlaceLevel::Country->value && DB::table('geo_places')->where('country_code', $country)->where('level', $code)->where('status', PlaceStatus::Active->value)->exists();
            if (!isset($named[$code]) && !($isThere && $code !== PlaceLevel::Area->value)) {
                continue;
            }
            // A country nobody described may or may not have the level; only what a template of its own names is known to be missing here.
            if (!$isThere && !$isItsOwn) {
                continue;
            }
            $levels[] = [
                'code' => $code,
                'names' => $named[$code]['names'] ?? $this->nameOfALevelNobodyNamed($code),
                'use' => $named[$code]['use'] ?? 'hidden',
                'state' => match (true) {
                    $isThere => self::LISTED,
                    (bool) ($named[$code]['does_not_exist'] ?? false) => self::NONE,
                    default => self::NOT_HERE,
                },
            ];
        }

        return new CountryForm(
            country: $country,
            levels: $levels,
            fields: $template['fields'],
            languages: array_values(array_filter(explode(',', (string) $row->languages))),
            callingCode: $row->calling_code,
            postalFormat: $row->postal_format,
            postalPattern: $row->postal_pattern,
            release: $row->version,
        );
    }

    /** @return array{levels: list<array<string, mixed>>, fields: list<array<string, mixed>>, is_its_own: bool} */
    public function template(string $country): array
    {
        $written = DB::table('geo_country_templates')->where('country_code', $country)->first();
        if ($written !== null) {
            return ['levels' => json_decode($written->levels, true), 'fields' => json_decode($written->fields, true), 'is_its_own' => true];
        }

        $shipped = $this->shipped();

        return ($shipped[$country] ?? $shipped[self::EVERY_OTHER_COUNTRY]) + ['is_its_own' => isset($shipped[$country])];
    }

    /** @return array<string, array{int, array{name: string, url: string, read_on: string}}> how many of a level there are and who says so; what a shop writes of its levels does not change it */
    public function knownCounts(string $country): array
    {
        $known = [];
        foreach ($this->shipped()[$country]['levels'] ?? [] as $level) {
            if (isset($level['known_count'], $level['known_from'])) {
                $known[$level['code']] = [(int) $level['known_count'], $level['known_from']];
            }
        }

        return $known;
    }

    /** @return array<string, string> */
    private function nameOfALevelNobodyNamed(string $code): array
    {
        return array_column($this->shipped()[self::EVERY_OTHER_COUNTRY]['levels'], 'names', 'code')[$code] ?? ['en' => $code];
    }

    /** @return array<string, array{levels: list<array<string, mixed>>, fields: list<array<string, mixed>>}> */
    private function shipped(): array
    {
        return $this->shipped ??= json_decode((string) file_get_contents(database_path('data/geography/templates.json')), true)['countries'];
    }
}
