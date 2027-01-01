<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Models\ChannelStockEvent;
use App\Models\InventoryLocationBalance;
use App\Models\OdooStockHold;
use App\Models\OdooStockPlace;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\SalesChannels\Inventory\Allocation\PoolMarket;
use App\Services\SalesChannels\Inventory\Outbox\StockEventNudge;
use App\Services\SalesChannels\Inventory\Outbox\StockEventOutbox;
use App\Services\SalesChannels\Inventory\PoolKey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Brings the figure of a shelf from Odoo into the balances the shop keeps already, together with which of our sales were in it, and lets the store and the marketplaces follow.
 * One figure and its evidence are written in one transaction, so a cut in the middle leaves the earlier pair.
 */
class FiguresFromOdoo
{
    private const AT_ONCE = 100;

    /** Of units that wait for a payment: no order yet, and the store takes them off by itself. */
    public const HOLD = 'hold';

    public function __construct(
        private readonly ShelvesOfOdoo $shelves,
        private readonly UnitsOdooHasNotCounted $notCounted,
        private readonly OfferOfOdooStock $offer,
        private readonly LinkBook $links,
        private readonly StockEventOutbox $channels,
        private readonly StockEventNudge $nudge,
        private readonly PoolMarket $market,
    ) {
    }

    /**
     * @param list<int>|null $productIds all of the place where null
     *
     * @return array{changed: int, unchanged: int, no_evidence: int, moving: int, untied: int}
     */
    public function refresh(OdooScope $scope, OdooStockPlace $place, ?array $productIds = null): array
    {
        $outcome = ['changed' => 0, 'unchanged' => 0, 'no_evidence' => 0, 'moving' => 0, 'untied' => 0];

        InventoryLocationBalance::where('location_id', $place->location_id)->whereNotNull('product_id')
            ->when($productIds !== null, static fn ($balances) => $balances->whereIn('product_id', $productIds))
            ->chunkById(self::AT_ONCE, function (Collection $balances) use ($scope, $place, &$outcome): void {
                $remote = $balances->mapWithKeys(fn (InventoryLocationBalance $balance): array => [
                    $balance->id => $this->links->remoteOf(scope: $scope, local: Refs::product(id: $balance->product_id, variant: (string) $balance->variant_key), model: Refs::PRODUCT)?->id,
                ]);
                $outcome['untied'] += $remote->whereNull()->count();
                $remote = $remote->filter();
                if ($remote->isEmpty()) {
                    return;
                }

                $askedAt = now();
                $sales = $this->salesInOdoo(scope: $scope, place: $place, productIds: $balances->pluck('product_id')->unique()->values()->all());
                $holds = OdooStockHold::where('place_id', $place->id)->whereNotNull('remote_id')->whereIn('state', [OdooStockHold::HELD, OdooStockHold::LETTING_GO])->get()->keyBy('remote_id');
                $figures = $this->shelves->read(scope: $scope, place: $place, products: $remote->unique()->values()->all(), sales: array_keys($sales), holds: $holds->keys()->all());
                if ($figures === null) {
                    $outcome['moving'] += $remote->count();

                    return;
                }

                foreach ($balances->whereIn('id', $remote->keys()) as $balance) {
                    $figure = $figures[$remote[$balance->id]];
                    if ($figure->free === null) {
                        $outcome['no_evidence']++;
                        continue;
                    }
                    $outcome[$this->keep(place: $place, balance: $balance, figure: $figure, sales: $sales, holds: $holds, askedAt: $askedAt) ? 'changed' : 'unchanged']++;
                }
            });

        if ($outcome['changed'] > 0) {
            $this->nudge->soon();
        }

        return $outcome;
    }

    /** @param array<int, LocalRef> $sales ours, by the number of the sale there */
    private function keep(OdooStockPlace $place, InventoryLocationBalance $balance, ShelfFigure $figure, array $sales, Collection $holds, \DateTimeInterface $askedAt): bool
    {
        $isNew = DB::transaction(function () use ($place, $balance, $figure, $sales, $holds, $askedAt): bool {
            DB::table('products')->where('id', $balance->product_id)->lockForUpdate()->value('id');
            $standing = InventoryLocationBalance::whereKey($balance->id)->lockForUpdate()->first();
            if ($standing === null || $standing->source_synced_at?->gt($askedAt)) {
                return false;    // somebody asked after us and was answered before us
            }

            $standing->forceFill([
                'available' => $figure->free, 'reserved' => $figure->reserved, 'unfulfillable' => $figure->unfit, 'total' => $figure->total,
                'quality' => InventoryLocationBalance::CONFIRMED, 'source_synced_at' => $askedAt, 'meta' => ['lots' => $figure->lots, 'written_at' => $figure->writtenAt] + ($standing->meta ?? []),
            ]);
            $moved = $standing->isDirty(['available', 'reserved', 'unfulfillable', 'total']);
            $standing->save();
            $moved = $this->keepTheEvidence(place: $place, balance: $balance, figure: $figure, sales: $sales, holds: $holds) || $moved;

            if ($moved) {
                $this->channels->record(
                    [new PoolKey(locationId: $place->location_id, productId: $balance->product_id, variantKey: (string) $balance->variant_key, market: $this->market->ofProduct($balance->product_id))],
                    ChannelStockEvent::PROVIDER_FIGURE,
                    subjectType: 'product',
                    subjectId: $balance->product_id,
                );
            }

            return $moved;
        }, attempts: 3);

        // After the commit, the one of whoever called as well: a transaction that has read already does not see the sales written since.
        DB::afterCommit(fn () => $this->offer->rewrite(productId: $balance->product_id));

        return $isNew;
    }

    private function keepTheEvidence(OdooStockPlace $place, InventoryLocationBalance $balance, ShelfFigure $figure, array $sales, Collection $holds): bool
    {
        $key = ['place_id' => $place->id, 'product_id' => $balance->product_id, 'variant_key' => (string) $balance->variant_key];
        $rows = [];
        foreach ($figure->counted as $remoteId => $units) {
            if ($units['units'] < 1) {
                continue;
            }
            $sale = $remoteId > 0 ? $sales[$remoteId] ?? null : $this->saleOfTheHold(hold: $holds[-$remoteId], productId: $balance->product_id);
            if ($sale === null) {
                continue;
            }
            $same = $sale->type . ':' . $sale->id;
            $rows[$same] = $key + [
                'sale_type' => $sale->type, 'sale_id' => (int) $sale->id,
                'units' => ($rows[$same]['units'] ?? 0) + $units['units'],
                'has_left' => $units['left'] >= $units['units'], 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        $table = static fn () => DB::table('odoo_counted_units')->where($key);
        $before = $table()->where('has_left', false)->get(['sale_type', 'sale_id', 'units'])->mapWithKeys(static fn (object $row): array => [$row->sale_type . ':' . $row->sale_id => (int) $row->units])->sortKeys()->all();
        $table()->where('has_left', false)->delete();
        foreach (array_chunk(array_values($rows), 200) as $some) {
            DB::table('odoo_counted_units')->upsert($some, ['place_id', 'product_id', 'variant_key', 'sale_type', 'sale_id'], ['units', 'has_left', 'updated_at']);
        }

        return $before !== collect($rows)->map(static fn (array $row): int => $row['units'])->sortKeys()->all();
    }

    /** The order the customer placed with the held units, or the hold itself while they are still paying. */
    private function saleOfTheHold(OdooStockHold $hold, int $productId): LocalRef
    {
        $orderId = $hold->placed_orders === null ? null : DB::table('order_details')->whereIn('order_id', $hold->placed_orders)->where('product_id', $productId)->value('order_id');

        return new LocalRef(type: $orderId === null ? self::HOLD : UnitsOdooHasNotCounted::STORE, id: (string) ($orderId ?? $hold->id));
    }

    /** @return array<int, LocalRef> */
    private function salesInOdoo(OdooScope $scope, OdooStockPlace $place, array $productIds): array
    {
        $sales = [];
        foreach ([UnitsOdooHasNotCounted::STORE, UnitsOdooHasNotCounted::CHANNEL] as $type) {
            foreach ($this->notCounted->salesToLookFor(place: $place, type: $type, productIds: $productIds) as $id) {
                $local = new LocalRef(type: $type, id: (string) $id);
                $remote = $this->links->remoteOf(scope: $scope, local: $local, model: Refs::SALE);
                if ($remote !== null) {
                    $sales[$remote->id] = $local;
                }
            }
        }

        return $sales;
    }
}
