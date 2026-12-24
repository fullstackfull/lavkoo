<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderCity;
use App\Services\Fulfillment\Support\ArabicText;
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

    public function __construct(private readonly ProviderCityCountry $lists)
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
        $ofThisList = $this->lists->applies() ? [ProviderCityCountry::COLUMN => $list] : [];

        DB::transaction(function () use ($provider, $list, $rows, $ofThisList, $isTheWholeList, $readAt): void {
            if ($isTheWholeList) {
                $this->lists->only(ProviderCity::query(), $list)->where('provider', $provider)->whereNull('missing_since')->update(['missing_since' => $readAt]);
            }
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                ProviderCity::upsert(
                    array_map(static fn (array $row): array => $ofThisList + $row, $chunk),
                    ['provider', ...array_keys($ofThisList), 'external_id'],
                    self::UPDATED_COLUMNS,
                );
            }
        });
        $this->lists->forget();

        return count($rows);
    }
}
