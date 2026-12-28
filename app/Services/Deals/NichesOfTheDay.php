<?php

namespace App\Services\Deals;

use App\Models\DealOfTheDay;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\Storefront\FlashDealMarkets;
use Illuminate\Support\Collection;

/**
 * The niche of the day in every market: the deal of the day that stands in it, whether customers really see it, and the one that stood in it
 * before. A shop shows one deal of the day, the newest that is switched on, so a niche holds one.
 */
final class NichesOfTheDay
{
    /** How far back it is looked for what stood in a niche before. */
    private const LOOKED_BACK = 60;

    public function __construct(private readonly InventoryLocationMarket $productMarket, private readonly FlashDealMarkets $markets)
    {
    }

    /** @return Collection<string, array{market: ?string, deal: DealOfTheDay, isSeen: bool, before: ?DealOfTheDay}> */
    public function all(): Collection
    {
        $standing = DealOfTheDay::with(['product.seller.shop'])->where('status', 1)->latest('id')->get()
            ->unique(fn (DealOfTheDay $deal): string => $this->marketOf(deal: $deal));
        $seen = DealOfTheDay::running()->whereKey($standing->modelKeys())->pluck('id');
        $before = DealOfTheDay::with(['product'])->has('product')->where('status', 0)->latest('updated_at')->latest('id')->limit(self::LOOKED_BACK)->get()
            ->unique(fn (DealOfTheDay $deal): string => $this->marketOf(deal: $deal))
            ->keyBy(fn (DealOfTheDay $deal): string => $this->marketOf(deal: $deal));

        $order = array_flip($this->markets->choices());

        return $standing->sortBy(fn (DealOfTheDay $deal): int => $order[$this->marketOf(deal: $deal)] ?? count($order))->mapWithKeys(fn (DealOfTheDay $deal): array => [$this->marketOf(deal: $deal) => [
            'market' => $this->isOnePerMarket() ? $this->marketOf(deal: $deal) : null,
            'deal' => $deal,
            'isSeen' => $seen->contains($deal->id),
            'before' => $before->get($this->marketOf(deal: $deal)),
        ]]);
    }

    /** Whether every market has a niche of its own; else the shop has one. */
    public function isOnePerMarket(): bool
    {
        return $this->productMarket->sortsProducts();
    }

    public function marketOf(DealOfTheDay $deal): string
    {
        return $this->productMarket->marketOfProduct(productId: $deal->product_id);
    }
}
