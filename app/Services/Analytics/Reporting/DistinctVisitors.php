<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\Support\AnalyticsPolicy;
use Illuminate\Support\Carbon;

/**
 * How many different people came in a period.
 *
 * The days that were rolled up each say how many came that day, and somebody who came on three of them is in three of those counts. Different people
 * are therefore counted from the visits themselves, for as long as these are kept; a period that began before that has no number, not a wrong one.
 */
final class DistinctVisitors
{
    private const COLUMN_OF_A_VISIT = [
        'source' => 'source', 'medium' => 'medium', 'campaign' => 'campaign', 'device' => 'device', 'os' => 'os', 'browser' => 'browser',
        'country' => 'country', 'language' => 'language', 'app_version' => 'app_version', 'landing_path' => 'landing_path', 'attribution_basis' => 'attribution_basis',
    ];

    private const EVENTS_OF_A_THING = [
        'product' => [AnalyticsEvent::PRODUCT_VIEWED, AnalyticsEvent::CART_ADDED],
        'category' => [AnalyticsEvent::CATEGORY_VIEWED],
        'shop' => [AnalyticsEvent::SHOP_VIEWED],
        'brand' => [AnalyticsEvent::BRAND_VIEWED],
        'banner' => [AnalyticsEvent::BANNER_CLICKED],
        'theme_section' => [AnalyticsEvent::SECTION_VIEWED],
        'search_term' => [AnalyticsEvent::SEARCH_PERFORMED],
        'search_no_results' => [AnalyticsEvent::SEARCH_NO_RESULTS],
    ];

    public function __construct(
        private readonly RealTraffic $traffic,
        private readonly AnalyticsPolicy $policy,
    ) {
    }

    public function between(string $from, string $to): ?int
    {
        return $this->isKept($from, 'session_days')
            ? (int) $this->traffic->sessions(...$this->days($from, $to))->distinct()->count('visitor_id')
            : null;
    }

    /**
     * @param list<string> $keys
     * @return array<string, int>|null key => different people, or null where that can no longer be counted
     */
    public function of(string $dimension, array $keys, string $from, string $to): ?array
    {
        $column = self::COLUMN_OF_A_VISIT[$dimension] ?? null;

        if ($column !== null && $this->isKept($from, 'session_days')) {
            $rows = $this->traffic->sessions(...$this->days($from, $to))->selectRaw("COALESCE(NULLIF({$column}, ''), '(not set)') dimension_key, COUNT(DISTINCT visitor_id) visitors");
        } elseif (isset(self::EVENTS_OF_A_THING[$dimension]) && $this->isKept($from, 'event_days')) {
            $rows = $this->traffic->events(...$this->days($from, $to))
                ->whereIn('name', self::EVENTS_OF_A_THING[$dimension])
                ->whereIn('entity_id', $keys)
                ->selectRaw("entity_id dimension_key, COUNT(DISTINCT NULLIF(visitor_id, '')) visitors");
        } else {
            return null;
        }

        return $rows->groupBy('dimension_key')->pluck('visitors', 'dimension_key')->map(static fn (mixed $people): int => (int) $people)->all();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function days(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    private function isKept(string $from, string $howLong): bool
    {
        $days = $this->policy->retentionDays($howLong);

        return $days <= 0 || Carbon::parse($from)->startOfDay()->gt(Carbon::today()->subDays($days));
    }
}
