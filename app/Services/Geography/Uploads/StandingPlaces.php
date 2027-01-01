<?php

namespace App\Services\Geography\Uploads;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Directory\SelectablePlaces;
use Illuminate\Support\Facades\DB;

/** Finds the place of the directory a row of a file speaks of, only where there is one answer. Two of a name, or one far from where the file has it, are no answer. */
final class StandingPlaces
{
    private const FARTHEST_KM = 25.0;

    private const DIVISIONS = ['admin1', 'admin2', 'admin3', 'admin4', 'admin5'];

    /** @var array<string, list<object>> */
    private array $called = [];

    /** @var array<int, object|null> */
    private array $byNumber = [];

    public function byNumber(string $country, string $number): ?object
    {
        if (preg_match('/^\d{1,18}$/', $number) !== 1) {
            return null;
        }
        $place = $this->byNumber[(int) $number] ??= DB::table('geo_places')->where('id', (int) $number)->where('status', PlaceStatus::Active->value)->first(['id', 'country_code', 'level', 'name', 'path', 'parent_id']);

        return $place?->country_code === $country ? $place : null;
    }

    public function country(string $country): ?object
    {
        $number = DB::table('geo_countries')->where('code', $country)->value('place_id');

        return $number === null ? null : $this->byNumber($country, (string) $number);
    }

    public function division(string $country, string $name): ?object
    {
        $found = array_values(array_filter($this->called($country, $name), static fn (object $place): bool => in_array($place->level, self::DIVISIONS, true)));
        foreach (self::DIVISIONS as $level) {
            $ofTheLevel = array_values(array_filter($found, static fn (object $place): bool => $place->level === $level));
            if ($ofTheLevel !== []) {
                return count($ofTheLevel) === 1 ? $ofTheLevel[0] : null;
            }
        }

        return null;
    }

    public function town(string $country, string $name, ?object $under): ?object
    {
        $found = array_values(array_filter($this->called($country, $name), static fn (object $place): bool => $place->level === PlaceLevel::Locality->value
            && ($under === null || str_starts_with($place->path, "{$under->path}{$under->id}/"))));

        return count($found) === 1 ? $found[0] : null;
    }

    /** @param list<string> $names */
    public function same(string $country, PlaceLevel $level, int $parentId, array $names, ?float $latitude, ?float $longitude): ?object
    {
        $found = [];
        foreach ($names as $name) {
            foreach ($this->called($country, $name) as $place) {
                if ($place->level === $level->value && (int) $place->parent_id === $parentId) {
                    $found[$place->id] = $place;
                }
            }
        }
        $place = count($found) === 1 ? reset($found) : null;
        $isFar = $place !== null && $latitude !== null && $longitude !== null && $place->latitude !== null
            && SelectablePlaces::kilometres($latitude, $longitude, $place->latitude, $place->longitude) > self::FARTHEST_KM;

        return $isFar ? null : $place;
    }

    /** @return list<object> active places with exactly this name */
    private function called(string $country, string $name): array
    {
        $key = PlaceText::key($name);
        if ($key === '') {
            return [];
        }
        if (count($this->called) > 20000) {
            $this->called = [];
        }

        return $this->called["{$country}:{$key}"] ??= DB::table('geo_place_keys as k')->join('geo_places as p', 'p.id', '=', 'k.place_id')->where('k.country_code', $country)->where('k.search_key', $key)->where('k.is_whole', true)
            ->where('k.offered', '>', 0)->limit(200)->get(['p.id', 'p.country_code', 'p.level', 'p.name', 'p.path', 'p.parent_id', 'p.latitude', 'p.longitude'])->all();
    }
}
