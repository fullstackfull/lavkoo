<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\InventoryLocationBalance;
use App\Models\OdooStockPlace;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;

/**
 * Something moved on a shelf of Odoo. What the record itself says is not used as a figure: it only says which product to ask about again, so it may come late, twice or out of order.
 */
abstract class HearsOfAShelf implements HearsOdoo
{
    public function __construct(
        protected readonly StockPlaces $places,
        private readonly FiguresFromOdoo $figures,
        private readonly LinkBook $links,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Stock;
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return is_array($found = $this->shelfOf(scope: $scope, record: $record)) ? InboundResult::Updated : $found;
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $found = $this->shelfOf(scope: $scope, record: $record);
        if (!is_array($found)) {
            return $found;
        }
        [$place, $productId] = $found;
        $outcome = $this->figures->refresh(scope: $scope, place: $place, productIds: [$productId]);
        if ($outcome['moving'] > 0) {
            throw new OdooKeptMoving('odoo_kept_moving');
        }

        return $outcome['changed'] > 0 ? InboundResult::Updated : InboundResult::Unchanged;
    }

    /** @return list<int> */
    protected function locationsOf(OdooScope $scope): array
    {
        return $this->places->open(scopeId: $scope->id)->pluck('remote_location_id')->all();
    }

    /** @return array{0: OdooStockPlace, 1: int}|InboundResult the place and the product of ours, or why there is none */
    private function shelfOf(OdooScope $scope, RemoteRecord $record): array|InboundResult
    {
        $places = $this->places->open(scopeId: $scope->id);
        $remote = RemoteValue::id($record->values['product_id'] ?? null);
        if ($places->isEmpty() || $remote === null) {
            return InboundResult::OutOfScope;
        }
        $product = $this->links->localOf(scope: $scope, remote: new RemoteRef(model: Refs::PRODUCT, id: $remote), type: 'product');
        if ($product === null) {
            return InboundResult::NeedsTying;
        }
        $balance = InventoryLocationBalance::whereIn('location_id', $places->pluck('location_id'))->where(['product_id' => (int) $product->id, 'variant_key' => $product->line])->first();
        if ($balance === null) {
            return InboundResult::OutOfScope;
        }
        // Older than what was read already. Of the same second it may be the later one, so only an earlier one is passed over.
        if ($record->writtenAt !== null && $record->writtenAt < ($balance->meta['written_at'] ?? '')) {
            return InboundResult::Unchanged;
        }

        return [$places->firstWhere('location_id', $balance->location_id), (int) $product->id];
    }
}
