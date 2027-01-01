<?php

namespace App\Services\Marketplace\Buying;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use App\Models\PurchaseTerm;
use App\Models\Supplier;
use App\Services\Marketplace\UnitsPromisedToOrders;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What runs out and how much of it to order, for the goods of the house or of one seller. The paces were counted at night; the shelf, the open orders and
 * what is on its way are read as they are now. Everything is asked once for the whole list.
 */
final readonly class WhatToOrder
{
    public function __construct(
        private BuyingRepositoryInterface $buying,
        private HowMuchToOrder $howMuch,
        private UnitsPromisedToOrders $promised,
    ) {
    }

    /**
     * Everything there is something to say about, what lasts the shortest first.
     *
     * @return Collection<int, array{kind: Kind, advice: Advice}>
     */
    public function lines(?int $sellerId = null, ?string $country = null, ?int $warehouseId = null, string $search = ''): Collection
    {
        return $this->kinds(sellerId: $sellerId, country: $country, warehouseId: $warehouseId, search: $search)
            ->map(fn (Kind $kind): array => ['kind' => $kind, 'advice' => $this->howMuch->of(kind: $kind)])
            ->filter(static fn (array $line): bool => $line['advice']->says !== Advice::ENOUGH)
            ->sortBy([
                static fn (array $one, array $other): int => ($one['advice']->daysLeft ?? PHP_INT_MAX) <=> ($other['advice']->daysLeft ?? PHP_INT_MAX),
                static fn (array $one, array $other): int => ($other['advice']->perDay ?? 0) <=> ($one['advice']->perDay ?? 0),
                static fn (array $one, array $other): int => $one['kind']->productId <=> $other['kind']->productId,
            ])->values();
    }

    /**
     * What is known of each kind, with nothing worked out from it yet.
     *
     * @param list<int>|null $onlyThese
     * @return Collection<int, Kind>
     */
    public function kinds(?int $sellerId = null, ?string $country = null, ?int $warehouseId = null, ?array $onlyThese = null, string $search = ''): Collection
    {
        $goods = $this->buying->goodsWorthALook(sellerId: $sellerId, country: $country, warehouseId: $warehouseId, onlyThese: $onlyThese, search: $search);
        if ($goods->isEmpty()) {
            return collect();
        }

        $ofEach = $this->kindsOf(goods: $goods);
        $theirs = $this->buying->goodsOf(sellerId: $sellerId)->when($onlyThese !== null, static fn (Builder $some) => $some->whereIn('products.id', $onlyThese));
        $this->sayHowTheySell(ofEach: $ofEach);
        $this->sayWhatIsKept(ofEach: $ofEach, goods: $theirs, markets: $goods->pluck('country', 'id')->all());
        $this->sayWhenTheyExpire(ofEach: $ofEach, goods: $theirs);
        $this->sayWhoSendsThem(ofEach: $ofEach, goods: $theirs, sellerId: $sellerId);
        foreach ($this->sayWhatIsOnItsWay(ofEach: $ofEach, goods: $theirs, sellerId: $sellerId) as $productId => [$coming, $drafted]) {
            $this->shareOut(kinds: $ofEach[$productId], coming: $coming, drafted: $drafted);
        }

        return collect($ofEach)->flatten(1);
    }

    /** @param Collection<int, object> $goods @return array<int, array<string, Kind>> by product and kind */
    private function kindsOf(Collection $goods): array
    {
        $ofEach = [];
        foreach ($goods as $product) {
            $kinds = KindsOfAProduct::of(shelf: $product);
            $isOne = count($kinds) < 2;
            foreach ($kinds ?: ['' => ['units' => (int) $product->current_stock, 'sku' => (string) $product->code]] as $variant => $shelf) {
                $ofEach[$product->id][(string) $variant] = new Kind(
                    productId: (int) $product->id,
                    variant: (string) $variant,
                    sku: $shelf['sku'] !== '' ? $shelf['sku'] : (string) $product->code,
                    stock: $isOne ? (int) $product->current_stock : $shelf['units'],
                    lowAt: $isOne && $product->low_at !== null ? (int) $product->low_at : null,
                    country: $product->country,
                );
            }
        }

        return $ofEach;
    }

    /** @param array<int, array<string, Kind>> $ofEach */
    private function sayHowTheySell(array $ofEach): void
    {
        foreach (DB::table('sales_paces')->orderBy('id')->cursor() as $pace) {
            $kind = $ofEach[$pace->product_id][$pace->variant] ?? null;
            if ($kind !== null) {
                [$kind->sold30, $kind->sold90, $kind->days30, $kind->days90] = [(int) $pace->sold_30, (int) $pace->sold_90, (int) $pace->days_30, (int) $pace->days_90];
            }
        }
    }

    /** @param array<int, array<string, Kind>> $ofEach @param array<int, ?string> $markets */
    private function sayWhatIsKept(array $ofEach, Builder $goods, array $markets): void
    {
        foreach ($this->buying->keptByOpenOrders(goods: $goods) as $kept) {
            if (isset($ofEach[$kept->product_id][$kept->variant])) {
                $ofEach[$kept->product_id][$kept->variant]->keptByOrders = (int) $kept->units;
            }
        }
        foreach ($this->promised->ofEach(marketOfEach: $markets) as $productId => $byKind) {
            foreach ($byKind as $variant => $units) {
                if (isset($ofEach[$productId][$variant])) {
                    $ofEach[$productId][$variant]->promised = $units;
                }
            }
        }
    }

    /** @param array<int, array<string, Kind>> $ofEach */
    private function sayWhenTheyExpire(array $ofEach, Builder $goods): void
    {
        $today = Carbon::today();
        foreach ($this->buying->datedBatches(goods: $goods) as $batch) {
            $kinds = $ofEach[$batch->product_id] ?? [];
            $kind = $kinds[(string) $batch->variant] ?? (count($kinds) === 1 ? reset($kinds) : null);
            if ($kind === null) {
                continue;
            }
            $expires = Carbon::parse($batch->expiry_date)->startOfDay();
            if ($batch->quantity > 0) {
                $kind->dated[] = ['units' => (int) $batch->quantity, 'days' => (int) $today->diffInDays($expires)];
            }
            $kind->keepsDays = max(0, (int) Carbon::parse($batch->created_at)->startOfDay()->diffInDays($expires));
        }
    }

    /** @param array<int, array<string, Kind>> $ofEach */
    private function sayWhoSendsThem(array $ofEach, Builder $goods, ?int $sellerId): void
    {
        $suppliers = Supplier::ownedBy($sellerId)->where('status', Supplier::STATUS_ACTIVE)->get(['id', 'delivery_days'])->keyBy('id');
        $terms = PurchaseTerm::query()->whereIn('supplier_id', $suppliers->keys())->orderBy('id')->get()->groupBy('product_id');

        foreach ($this->buying->lastOrdered(goods: $goods, sellerId: $sellerId) as $line) {
            foreach ($this->kindsMeantBy(line: $line, kinds: $ofEach[$line->product_id] ?? []) as $kind) {
                $kind->supplierId = $suppliers->has($line->supplier_id) ? (int) $line->supplier_id : $kind->supplierId;
                if ((float) $line->unit_cost > 0) {
                    [$kind->lastCost, $kind->lastCostMoney] = [(float) $line->unit_cost, $line->currency ?: null];
                }
            }
        }
        foreach (collect($ofEach)->flatten(1) as $kind) {
            $agreed = $terms[$kind->productId] ?? collect();
            $kind->supplierId = $agreed->firstWhere('is_usual', true)?->supplier_id ?? $kind->supplierId ?? $agreed->first()?->supplier_id;
            $kind->deliveryDays = $suppliers[$kind->supplierId]?->delivery_days ?? null;
            $term = $agreed->firstWhere('supplier_id', $kind->supplierId);
            [$kind->smallestOrder, $kind->cartonOf] = [$term?->smallest_order, $term?->carton_of];
        }
    }

    /**
     * @param array<int, array<string, Kind>> $ofEach
     * @return array<int, array{0: int, 1: int}> what is coming and what is drafted of a product whose order does not say which kind
     */
    private function sayWhatIsOnItsWay(array $ofEach, Builder $goods, ?int $sellerId): array
    {
        $withoutAKind = [];
        foreach ($this->buying->onTheWay(goods: $goods, sellerId: $sellerId) as $line) {
            $kinds = $ofEach[$line->product_id] ?? [];
            $meant = $this->kindsMeantBy(line: $line, kinds: $kinds);
            if (count($meant) === 1) {
                $kind = reset($meant);
                $kind->coming += (int) $line->coming;
                $kind->drafted += (int) $line->drafted;
            } elseif ($kinds !== []) {
                [$coming, $drafted] = $withoutAKind[$line->product_id] ?? [0, 0];
                $withoutAKind[$line->product_id] = [$coming + (int) $line->coming, $drafted + (int) $line->drafted];
            }
        }

        return $withoutAKind;
    }

    /** @param array<string, Kind> $kinds @return array<string, Kind> the one a line to a supplier names, by its name or its code, or all of them where it names none */
    private function kindsMeantBy(object $line, array $kinds): array
    {
        if (isset($kinds[(string) $line->variant])) {
            return [$kinds[(string) $line->variant]];
        }
        $byCode = blank($line->sku) ? [] : array_filter($kinds, static fn (Kind $kind): bool => $kind->sku === $line->sku);

        return count($byCode) === 1 ? $byCode : $kinds;
    }

    /** What comes without a kind is given to the kinds that need it most, each as much as it needs. @param array<string, Kind> $kinds */
    private function shareOut(array $kinds, int $coming, int $drafted): void
    {
        $needs = collect($kinds)->map(fn (Kind $kind): array => [$kind, $this->howMuch->of(kind: $kind)])
            ->filter(static fn (array $need): bool => $need[1]->number > 0)
            ->sortBy(static fn (array $need): int => $need[1]->daysLeft);

        foreach ($needs as [$kind, $advice]) {
            $kind->coming += $ofComing = min($coming, $advice->number);
            $kind->drafted += $ofDrafted = min($drafted, $advice->number - $ofComing);
            $coming -= $ofComing;
            $drafted -= $ofDrafted;
        }
    }
}
