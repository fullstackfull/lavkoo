<?php

namespace App\Services\Theme;

use App\Models\Product;
use App\Services\ProductCards\OffersInLists;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What shoppers have been coming back to over the last days: the products by how many visitors opened them or put them in a basket, day by day.
 *
 * Read from the daily figures of the shop, which leave out robots and staff. Where too few products had too few visitors to call anything trending, the best
 * selling ones stand in, on the website and in the app alike.
 */
final class TrendingProducts
{
    public const KIND = 'trending';

    public const DAYS = 7;

    public const VISITORS_AT_LEAST = 3;

    public const PRODUCTS_AT_LEAST = 4;

    private const KEPT_FOR = 600;

    /** The same source with its products named, or the best selling ones. Any other source is given back as it is. */
    public function namedIn(ContentSource $source): ContentSource
    {
        if ($source->kind !== self::KIND) {
            return $source;
        }
        $ids = $this->ids();

        return count($ids) < self::PRODUCTS_AT_LEAST
            ? ContentSource::fromSettings(['source' => 'best_selling', 'limit' => $source->limit])
            : ContentSource::picked(ids: $ids, limit: $source->limit);
    }

    /** @return list<int> products on sale now, the most visited first */
    private function ids(): array
    {
        $visited = Cache::remember('theme_trending_products', self::KEPT_FOR, fn (): array => rescue(fn (): array => $this->mostVisited(), [], report: false));
        $onSale = Product::active()->whereIn('id', $visited)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        return app(OffersInLists::class)->firstOffersOf(productIds: array_values(array_intersect($visited, $onSale)));
    }

    /** @return list<int> */
    private function mostVisited(): array
    {
        $connection = config('analytics.connection');
        if (!Schema::connection($connection)->hasTable('analytics_daily')) {
            return [];
        }

        return DB::connection($connection)->table('analytics_daily')
            ->where('dimension', 'product')
            ->where('date', '>=', now()->subDays(self::DAYS)->toDateString())
            ->groupBy('dimension_key')
            ->havingRaw('SUM(visitors) >= ?', [self::VISITORS_AT_LEAST])
            ->orderByRaw('SUM(visitors) DESC')
            ->orderBy('dimension_key')
            ->limit(ContentSource::MAX_LIMIT * 3)
            ->pluck('dimension_key')
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter()
            ->values()
            ->all();
    }
}
