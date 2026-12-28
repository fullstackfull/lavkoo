<?php

namespace App\Services\Commerce;

use App\Models\ExperienceCampaign;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the campaigns hang in the page of a shop, now and in the days to come, for the head of their list.
 *
 * It decides nothing: which of two campaigns in one place is seen is the answer of {@see CampaignResolver}, and is given here in the same
 * order (the higher priority, then the older one). Every campaign is in exactly one of the five states.
 */
final class CampaignCalendar
{
    public const LIVE = 'live';

    public const COMING = 'coming';

    public const PAUSED = 'paused';

    public const DRAFT = 'draft';

    public const OVER = 'over';

    public const ALL = [self::LIVE, self::COMING, self::PAUSED, self::DRAFT, self::OVER];

    private const DAYS_BEFORE = 9;

    private const DAYS_AT_LEAST = 38;

    private const DAYS_AT_MOST = 75;

    public static function stateOf(ExperienceCampaign $campaign): string
    {
        $isServable = in_array($campaign->status, ExperienceCampaign::SERVABLE_STATUSES, true);

        return match (true) {
            $campaign->isLive() => self::LIVE,
            $isServable && $campaign->ends_at?->isPast() => self::OVER,
            $isServable && $campaign->starts_at !== null => self::COMING,
            $campaign->status === ExperienceCampaign::STATUS_PAUSED, $isServable => self::PAUSED,
            $campaign->status === ExperienceCampaign::STATUS_DRAFT => self::DRAFT,
            default => self::OVER,
        };
    }

    /**
     * @param Collection<int, ExperienceCampaign> $campaigns
     * @return array<string, int>
     */
    public static function count(Collection $campaigns): array
    {
        return [...array_fill_keys(self::ALL, 0), ...$campaigns->countBy(self::stateOf(...))->all()];
    }

    /**
     * The campaign a customer sees in each place of a page at this moment.
     *
     * @param Collection<int, ExperienceCampaign> $campaigns those of one shop
     * @return array<string, array{campaign: ExperienceCampaign, section: array<string, mixed>}>
     */
    public static function seenNow(Collection $campaigns, string $page = 'home'): array
    {
        $seen = [];

        foreach (self::inTheirOrder(campaigns: $campaigns->where('page', $page)) as $campaign) {
            foreach ($campaign->isLive() ? $campaign->overrideRows() : [] as $row) {
                $seen[$row['slot'] ?? ''] ??= ['campaign' => $campaign, 'section' => $row['section'] ?? []];
            }
        }

        return array_intersect_key($seen, array_flip(CampaignRules::SLOTS));
    }

    /**
     * The days from a week ago to where the last campaign ends, and for each place of the page the campaigns that hang there or will, the one
     * that is seen above the ones it covers. A campaign that waits for a hand (a draft, a paused one) hangs nowhere.
     *
     * @param Collection<int, ExperienceCampaign> $campaigns those of one shop
     * @return array{from: Carbon, days: int, today: float, places: array<string, list<array{campaign: ExperienceCampaign, section: array<string, mixed>, state: string, from: float, to: float, isSeen: bool}>>}
     */
    public static function daysOf(Collection $campaigns, string $page = 'home'): array
    {
        $hung = $campaigns->where('page', $page)
            ->filter(static fn (ExperienceCampaign $campaign): bool => in_array(self::stateOf(campaign: $campaign), [self::LIVE, self::COMING], true));
        $from = now()->startOfDay()->subDays(self::DAYS_BEFORE);
        $last = $hung->max('ends_at');
        $days = (int) min(self::DAYS_AT_MOST, max(self::DAYS_AT_LEAST, $last ? ceil($from->diffInDays($last)) + 2 : 0));
        $at = static fn (?Carbon $moment, float $otherwise): float => $moment === null
            ? $otherwise
            : round(max(0, min(100, $from->diffInSeconds($moment, false) / ($days * 86400) * 100)), 2);
        $seen = self::seenNow(campaigns: $campaigns, page: $page);
        $places = array_fill_keys(CampaignRules::SLOTS, []);

        foreach (self::inTheirOrder(campaigns: $hung) as $campaign) {
            foreach ($campaign->overrideRows() as $row) {
                $slot = $row['slot'] ?? '';
                if (!isset($places[$slot])) {
                    continue;
                }
                $places[$slot][] = [
                    'campaign' => $campaign,
                    'section' => $row['section'] ?? [],
                    'state' => self::stateOf(campaign: $campaign),
                    'from' => $at($campaign->starts_at, 0.0),
                    'to' => $at($campaign->ends_at, 100.0),
                    'isSeen' => ($seen[$slot]['campaign']->id ?? null) === $campaign->id,
                ];
            }
        }

        return ['from' => $from, 'days' => $days, 'today' => $at(now(), 0.0), 'places' => $places];
    }

    /**
     * What a section of a campaign says and shows: a banner keeps it in its first block, the others in their own settings.
     *
     * @param array<string, mixed> $section
     * @return array<string, mixed>
     */
    public static function saidBy(array $section): array
    {
        $block = $section['blocks'][0]['settings'] ?? [];

        return [...($section['settings'] ?? []), ...array_filter(is_array($block) ? $block : [], static fn (mixed $value): bool => $value !== null && $value !== '')];
    }

    /** The address of the picture a section hangs, or null for one that hangs none. */
    public static function pictureOf(array $section): ?string
    {
        $image = self::saidBy(section: $section)['image'] ?? null;

        return is_string($image) && $image !== '' ? $image : null;
    }

    /**
     * @param Collection<int, ExperienceCampaign> $campaigns
     * @return Collection<int, ExperienceCampaign>
     */
    private static function inTheirOrder(Collection $campaigns): Collection
    {
        return $campaigns->sortBy([['priority', 'desc'], ['id', 'asc']]);
    }
}
