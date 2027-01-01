<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceNameKind;
use App\Services\Geography\Data\Place;
use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/** Builds places out of their rows: many at a time, in the order asked for, with their names and parents. */
#[Scoped]
final class PlaceReader
{
    /** The short vowels over Arabic letters and the unseen marks of direction that a source writes and nobody writes in an address. What the source wrote stays in the table. */
    private const MARKS_OF_READING = '/[\x{064B}-\x{0652}\x{0670}\x{0640}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** @var array<string, object|null> */
    private array $countries = [];

    /**
     * @param list<int> $ids
     * @return list<Place> without those of another country
     */
    public function places(array $ids, string $country): array
    {
        $rows = $ids === [] ? collect() : DB::table('geo_places')->whereIn('id', $ids)->where('country_code', $country)->get()->keyBy('id');
        $parentsOf = $rows->map(static fn (object $row): array => array_map(intval(...), array_values(array_filter(explode('/', $row->path)))));
        $parentIds = $parentsOf->flatten()->unique()->values()->all();
        $parents = $parentIds === [] ? collect() : DB::table('geo_places')->whereIn('id', $parentIds)->get(['id', 'level', 'name'])->keyBy('id');
        $names = $this->names([...$rows->keys()->all(), ...$parentIds], $country);
        $language = self::language();

        $places = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            if ($row === null) {
                continue;
            }
            $path = [];
            foreach ($parentsOf[$id] as $parentId) {
                if ($parents->has($parentId)) {
                    $path[] = ['id' => $parentId, 'level' => $parents[$parentId]->level, 'name' => $names[$parentId][$language] ?? $parents[$parentId]->name];
                }
            }
            $places[] = new Place(
                id: (int) $row->id,
                country: $row->country_code,
                level: $row->level,
                name: $names[$id][$language] ?? $row->name,
                names: ['' => $row->name] + ($names[$id] ?? []),
                parentId: $row->parent_id === null ? null : (int) $row->parent_id,
                path: $path,
                isSelectable: (bool) $row->is_selectable && $row->status === 'active',
                hasChildren: (bool) $row->has_children,
                status: $row->status,
                mergedIntoId: $row->merged_into_id === null ? null : (int) $row->merged_into_id,
            );
        }

        return $places;
    }

    public function placeOfTheCountry(string $country): ?int
    {
        $id = $this->country($country)?->place_id;

        return $id === null ? null : (int) $id;
    }

    /** The version of the release a country was last published from. */
    public function release(string $country): ?string
    {
        return $this->country($country)?->version;
    }

    public static function language(): string
    {
        return LanguageOfAFolder::of(app()->getLocale());
    }

    public function forget(): void
    {
        $this->countries = [];
    }

    /**
     * One name for each language: what a person wrote before what a source gave, a preferred one before the others.
     *
     * @param list<int> $ids
     * @return array<int, array<string, string>>
     */
    private function names(array $ids, string $country): array
    {
        if ($ids === []) {
            return [];
        }

        $spoken = array_map(static fn (string $code): string => strtolower(strtok($code, '-') ?: ''), explode(',', (string) $this->country($country)?->languages));
        $wanted = array_values(array_unique(array_filter(['ar', 'en', self::language(), ...array_slice($spoken, 0, 3)])));
        $names = [];
        $rows = DB::table('geo_place_names')->whereIn('place_id', array_values(array_unique($ids)))->whereIn('language', $wanted)
            ->where('is_refused', false)->whereNotIn('kind', [PlaceNameKind::Old->value, PlaceNameKind::Common->value])
            ->orderByRaw('case when written_by is null then 1 else 0 end')->orderByDesc('is_preferred')->orderBy('id')
            ->get(['place_id', 'language', 'name']);
        foreach ($rows as $row) {
            $names[(int) $row->place_id][$row->language] ??= preg_replace(self::MARKS_OF_READING, '', str_replace('ٱ', 'ا', $row->name));
        }

        return $names;
    }

    private function country(string $country): ?object
    {
        return $this->countries[$country] ??= DB::table('geo_countries as c')->leftJoin('geo_releases as r', 'r.id', '=', 'c.release_id')
            ->where('c.code', $country)->first(['c.place_id', 'c.languages', 'r.version']);
    }
}
