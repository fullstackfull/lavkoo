<?php

namespace App\Services\Storefront;

use App\Contracts\Repositories\BannerRepositoryInterface;
use App\Services\AuditLogger;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Which markets one banner is shown in (a:234), for Banner Setup and for the other doors that write a banner's row.
 *
 * The mapping is not a column of the banner, so changing it fires neither the model's events nor the audit trail's: the banner caches of
 * every storefront are dropped here, and the change of markets leaves a line of its own.
 */
#[Singleton]
final class BannerMarkets extends SwitchedPromotionMarkets
{
    /** The one type a storefront shows a single banner of: its welcome popup. */
    private const SHOWN_ONE_AT_A_TIME = 'Popup Banner';

    public function __construct(
        private readonly BannerRepositoryInterface $bannerRepo,
        private readonly AuditLogger               $audit,
    )
    {
    }

    protected function entityType(): string
    {
        return StorefrontVisibility::BANNER;
    }

    protected function switchColumn(): string
    {
        return 'published';
    }

    protected function kindOf(Model $promotion): string
    {
        return (string) $promotion['banner_type'];
    }

    protected function liveOnesOfTheKindOf(Model $promotion): Collection
    {
        return $promotion['banner_type'] === self::SHOWN_ONE_AT_A_TIME
            ? $this->bannerRepo->getListWhere(filters: ['banner_type' => self::SHOWN_ONE_AT_A_TIME, 'published' => 1], dataLimit: 'all')
            : collect();
    }

    protected function write(Model $promotion, bool $isLive): void
    {
        $this->bannerRepo->update(id: $promotion['id'], data: [$this->switchColumn() => (int) $isLive]);
    }

    protected function theMarketsChanged(Model $promotion, array $before, array $after): void
    {
        cacheRemoveByType(type: 'banners');
        $this->audit->record(
            action: 'promotion.banner_markets_changed',
            subject: $promotion,
            before: ['markets' => $before],
            after: ['markets' => $after],
        );
    }
}
