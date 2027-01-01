<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderCity;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\Matching\PlaceNames;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of a courier's city list, whether the courier's service was asked for it or a person handed over a file. It writes ONE list, the one of a country
 * or the platform-wide one, and never deletes a city: one the courier no longer has is marked as missing.
 */
final class ProviderCityListStore
{
    public const MAX_ID_LENGTH = 32;

    public const MAX_NAME_LENGTH = 191;

    private const CHUNK = 200;

    private const UPDATED_COLUMNS = [
        'name_ar', 'name_en', 'region_external_id', 'normalized_ar', 'normalized_en', 'raw', 'synced_at',
        'region_name_ar', 'region_name_en', 'prefix', 'is_selected', 'last_seen_at', 'missing_since',
    ];

    private const WIDENED_COLUMNS = ['external_ref', 'parent_ref', 'key_ar', 'key_en', 'names', 'fields', 'is_selectable', 'coverage', 'our_place_id', 'release_name'];

    public function __construct(private readonly ProviderCityCountry $lists, private readonly CarrierPlacesSwitch $places)
    {
    }

    /** One writer of a list at a time: the console, the weekly schedule, the admin button, a single-city discovery and a file all reach it. */
    public function lock(string $provider, string $list, int $seconds): Lock
    {
        return Cache::lock('provider-city-sync:' . $provider . ($list === ProviderCityCountry::PLATFORM_WIDE ? '' : ':' . $list), $seconds);
    }

    /**
     * One city as it is stored.
     *
     * @param array{external_id: string, name_ar: string|null, name_en: string|null, region_external_id: string|null, region_name_ar: string|null, region_name_en: string|null, prefix: string|null, is_selected: bool|null} $city
     * @param array<array-key, mixed> $source the record as it was received
     * @return array<string, mixed>
     */
    public static function row(string $provider, array $city, array $source, CarbonInterface $readAt): array
    {
        return ['provider' => $provider] + $city + [
            'normalized_ar' => $city['name_ar'] === null ? null : ArabicText::normalize($city['name_ar']),
            'normalized_en' => $city['name_en'] === null ? null : ArabicText::normalize($city['name_en']),
            'raw' => json_encode($source, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'synced_at' => $readAt,
            'last_seen_at' => $readAt,
            'missing_since' => null,
        ];
    }

    /**
     * Adds and updates cities of one list, in one transaction and in chunks. When the rows are known to be the whole list, every city of it is first marked
     * as missing, and the ones among the rows have the mark cleared by the update that follows.
     *
     * @param list<array<string, mixed>> $rows
     * @return int the cities written
     */
    public function write(string $provider, string $list, array $rows, bool $isTheWholeList, CarbonInterface $readAt): int
    {
        return $this->writeInParts(provider: $provider, list: $list, parts: array_chunk($rows, self::CHUNK), isTheWholeList: $isTheWholeList, readAt: $readAt);
    }

    /**
     * The same for a list too long to be held at once. What is not the whole list may also be told to add only what is not known yet, and then no city that
     * stands is changed by it.
     *
     * @param iterable<list<array<string, mixed>>> $parts
     * @return int the cities written
     */
    public function writeInParts(string $provider, string $list, iterable $parts, bool $isTheWholeList, CarbonInterface $readAt, bool $addsOnly = false): int
    {
        $ofThisList = $this->lists->applies() ? [ProviderCityCountry::COLUMN => $list] : [];
        $updated = [...self::UPDATED_COLUMNS, ...($this->places->listsAreWidened() ? self::WIDENED_COLUMNS : [])];

        $written = DB::transaction(function () use ($provider, $list, $parts, $ofThisList, $updated, $isTheWholeList, $readAt, $addsOnly): int {
            if ($isTheWholeList) {
                $this->lists->only(ProviderCity::query(), $list)->where('provider', $provider)->whereNull('missing_since')->update(['missing_since' => $readAt]);
            }

            $written = 0;
            foreach ($parts as $part) {
                $rows = array_map(fn (array $row): array => $ofThisList + $this->withItsKeys($row), $part);
                $addsOnly
                    ? $written += ProviderCity::insertOrIgnore($rows)
                    : ProviderCity::upsert($rows, ['provider', ...array_keys($ofThisList), 'external_id'], $updated);
                $written += $addsOnly ? 0 : count($rows);
            }

            return $written;
        });
        $this->lists->forget();

        return $written;
    }

    /**
     * What a row is found by among its rivals, and the id as it was sent. A row of a list that stood before says no more about itself than it did.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withItsKeys(array $row): array
    {
        return $this->places->listsAreWidened() ? $row + [
            'external_ref' => $row['external_id'],
            'parent_ref' => $row['region_external_id'] ?? null,
            'key_ar' => PlaceNames::wide($row['name_ar'] ?? null),
            'key_en' => PlaceNames::wide($row['name_en'] ?? null),
            'names' => null,
            'fields' => null,
            'is_selectable' => true,
            'coverage' => null,
            'our_place_id' => null,
            'release_name' => null,
        ] : $row;
    }
}
