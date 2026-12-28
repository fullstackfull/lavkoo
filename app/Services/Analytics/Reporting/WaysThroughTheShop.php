<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;

/**
 * Which ways the visits walk: the kinds of page of each visit in their order, one after the other, and how many visits walked the same. A page that was opened twice in a row is
 * one step, and a way is told up to its sixth. Only the newest visits are read, because the pages of a whole year are too many to walk through while somebody waits.
 */
final class WaysThroughTheShop
{
    public const VISITS = 3000;

    private const STEPS = 6;

    private const STARTS = [
        'home' => '#^/$#',
        'product' => '#^/(product|p)/#',
        'cart' => '#^/shop-cart#',
        'checkout' => '#^/checkout-(details|shipping|payment)#',
        'ordered' => '#^/(checkout-complete|order-placed)#',
        'shop' => '#^/(vendor-shop|vendors|shop/)#',
        'list' => '#^/(products|latest-products|brands|categories|flash-deals|discounted-products|top-rated|best-selling)#',
        'account' => '#^/(customer|user-|account-|wishlists|track-order|chat|loyalty|wallet|refer-earn|support-ticket)#',
        'reading' => '#^/(blog|app/blog|business-page|about|contact|helpTopic|terms|privacy)#',
    ];

    public function __construct(private readonly RealTraffic $traffic)
    {
    }

    /** @return array{visits: int, ways: list<array{steps: list<string>, visits: int, share: float}>} */
    public function of(Window $window, int $most = 7): array
    {
        $visits = $this->traffic->sessionsOf($window)->where('pageviews', '>', 0)->orderByDesc('started_at')->limit(self::VISITS)->pluck('id');
        $walked = [];

        foreach ($visits->chunk(500) as $some) {
            $this->traffic->connection()->table('analytics_events')
                ->whereIn('session_id', $some->all())
                ->where('name', AnalyticsEvent::PAGE_VIEWED)
                ->orderBy('occurred_at')->orderBy('id')
                ->get(['session_id', 'path'])
                ->each(function (object $page) use (&$walked): void {
                    $kind = self::kindOf((string) $page->path);
                    $steps = $walked[$page->session_id] ?? [];

                    if (end($steps) !== $kind && count($steps) < self::STEPS) {
                        $walked[$page->session_id][] = $kind;
                    }
                });
        }

        $ways = array_count_values(array_map(static fn (array $steps): string => implode('>', $steps), $walked));
        arsort($ways);
        $told = [];

        foreach (array_slice($ways, 0, $most, true) as $way => $count) {
            $told[] = ['steps' => explode('>', $way), 'visits' => $count, 'share' => round(100 * $count / count($walked), 1)];
        }

        return ['visits' => count($walked), 'ways' => $told];
    }

    public static function kindOf(string $path): string
    {
        foreach (self::STARTS as $kind => $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return $kind;
            }
        }

        return 'other';
    }
}
