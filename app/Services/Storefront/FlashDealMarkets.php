<?php

namespace App\Services\Storefront;

use App\Contracts\Repositories\FlashDealRepositoryInterface;
use App\Services\AuditLogger;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Which markets one deal runs in (a:234): a flash deal and a featured deal, which are two kinds of the one table, each shown one at a time.
 *
 * The mapping is not a column of the deal, so changing it fires neither the model's events nor the audit trail's: what the storefronts keep
 * of the deals and of the products in them is dropped here, and the change of markets leaves a line of its own.
 */
#[Singleton]
final class FlashDealMarkets extends SwitchedPromotionMarkets
{
    public function __construct(
        private readonly FlashDealRepositoryInterface $flashDealRepo,
        private readonly AuditLogger                  $audit,
    )
    {
    }

    protected function entityType(): string
    {
        return StorefrontVisibility::FLASH_DEAL;
    }

    protected function switchColumn(): string
    {
        return 'status';
    }

    protected function kindOf(Model $promotion): string
    {
        return (string) $promotion['deal_type'];
    }

    protected function liveOnesOfTheKindOf(Model $promotion): Collection
    {
        return $this->flashDealRepo->getListWhere(filters: ['deal_type' => $promotion['deal_type'], 'status' => 1], dataLimit: 'all');
    }

    protected function write(Model $promotion, bool $isLive): void
    {
        $this->flashDealRepo->update(id: $promotion['id'], data: [$this->switchColumn() => (int) $isLive]);
    }

    protected function theMarketsChanged(Model $promotion, array $before, array $after): void
    {
        cacheRemoveByType(type: 'products');
        $this->audit->record(
            action: 'promotion.flash_deal_markets_changed',
            subject: $promotion,
            before: ['markets' => $before],
            after: ['markets' => $after],
        );
    }
}
