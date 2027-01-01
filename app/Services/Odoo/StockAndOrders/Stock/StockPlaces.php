<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Models\InventoryLocation;
use App\Models\OdooStockPlace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which shelves Odoo counts, and of which products. One instance for a request or a job. */
class StockPlaces
{
    private ?bool $anyIsOpen = null;

    /** Asked before anything else, so that a shop where nothing is open does one small read and no more. */
    public function areInUse(): bool
    {
        return $this->anyIsOpen ??= Schema::hasTable('odoo_stock_places') && OdooStockPlace::query()->open()->exists();
    }

    public function forget(): void
    {
        $this->anyIsOpen = null;
    }

    /** @return Collection<int, OdooStockPlace> */
    public function open(?int $scopeId = null): Collection
    {
        return $this->areInUse()
            ? OdooStockPlace::query()->open()->when($scopeId !== null, static fn ($places) => $places->where('scope_id', $scopeId))->with('location')->orderBy('id')->get()
            : new Collection();
    }

    public function ofLocation(int $locationId): ?OdooStockPlace
    {
        return $this->areInUse() ? OdooStockPlace::query()->open()->where('location_id', $locationId)->first() : null;
    }

    /** The place the store sells this product from, or null where the store or a provider counts it. */
    public function feeding(int $productId): ?OdooStockPlace
    {
        return $this->areInUse()
            ? OdooStockPlace::query()->open()->whereIn('location_id', DB::table('inventory_location_balances as balances')
                ->join('inventory_locations as locations', 'locations.id', '=', 'balances.location_id')
                ->where('balances.product_id', $productId)
                ->where(['locations.source_of_truth' => InventoryLocation::TRUTH_ODOO, 'locations.storefront_sellable' => true, 'locations.is_active' => true])
                ->select('balances.location_id'))->orderBy('id')->first()
            : null;
    }
}
