<?php

namespace App\Services\Odoo\StockAndOrders\Panel;

use App\Models\InventoryLocation;
use App\Models\InventoryLocationBalance;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OdooDelivery;
use App\Models\OdooSetAside;
use App\Models\OdooStockHold;
use App\Models\OdooStockPlace;
use App\Models\Product;
use App\Services\Odoo\StockAndOrders\Stock\OfferOfOdooStock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What the pages of stock and orders show. It reads here only and never asks Odoo. */
class ShelfPages
{
    private const PER_PAGE = 30;

    public function isMigrated(): bool
    {
        return Schema::hasTable('odoo_scopes') && Schema::hasTable('odoo_stock_places');
    }

    /** @return Collection<int, string> the connections by number: company there, country and channel here */
    public function scopes(): Collection
    {
        return OdooScopeRow::query()->orderBy('id')->get()->mapWithKeys(static fn (OdooScopeRow $row): array => [
            $row->id => implode(' · ', array_filter([$row->company_name ?: '#' . $row->company_id, $row->storefront_country, $row->channel])),
        ]);
    }

    /** @return Collection<int, array{location: InventoryLocation, place: OdooStockPlace|null, products: int, late: int, held: int}> the shelves of the store itself */
    public function shelves(): Collection
    {
        $places = OdooStockPlace::query()->get()->keyBy('location_id');

        return InventoryLocation::query()->whereNull('provider')->orderBy('id')->get()->reject(static fn (InventoryLocation $location): bool => $location->isChannelOwned())->map(static function (InventoryLocation $location) use ($places): array {
            $place = $places->get($location->id);
            $balances = $place?->isOpen() ? InventoryLocationBalance::query()->where('location_id', $location->id)->whereNotNull('product_id') : null;

            return [
                'location' => $location,
                'place' => $place,
                'products' => $balances?->count() ?? 0,
                'late' => $balances === null ? 0 : (clone $balances)->where('source_synced_at', '<', now()->subMinutes((int) $place->longest_age_minutes))->count(),
                'held' => $place === null ? 0 : OdooStockHold::query()->where(['place_id' => $place->id, 'state' => OdooStockHold::HELD])->where('expires_at', '>', now())->count(),
            ];
        })->values();
    }

    /** What Odoo says lies on a shelf, and what of it may be sold. */
    public function contents(OdooStockPlace $place): LengthAwarePaginator
    {
        $balances = InventoryLocationBalance::query()->where('location_id', $place->location_id)->whereNotNull('product_id')->orderBy('product_id')->orderBy('variant_key')->paginate(self::PER_PAGE)->withQueryString();
        $names = Product::withoutGlobalScopes()->whereIn('id', $balances->pluck('product_id'))->pluck('name', 'id');

        return $balances->through(static fn (InventoryLocationBalance $balance): array => [
            'product' => $balance->product_id,
            'name' => $names[$balance->product_id] ?? $balance->sku,
            'variant' => $balance->variant_key,
            'available' => $balance->available,
            'reserved' => $balance->reserved,
            'unfit' => $balance->unfulfillable,
            'heard_at' => $balance->source_synced_at,
            'is_old' => $balance->available !== null && OfferOfOdooStock::isTooOld($place, $balance),
            'lots' => collect($balance->meta['lots'] ?? []),
        ]);
    }

    public function setAside(string $state): LengthAwarePaginator
    {
        return OdooSetAside::query()->where('state', $state)->latest('updated_at')->latest('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    public function waiting(): int
    {
        return OdooSetAside::query()->where('state', OdooSetAside::OPEN)->count();
    }

    public function deliveries(?string $number): LengthAwarePaginator
    {
        return OdooDelivery::query()->when($number !== null, static fn ($asked) => $asked->where(static fn ($any) => $any->where('number', $number)->orWhere('tracking_number', $number)->orWhere('sale_id', ctype_digit($number) ? (int) $number : 0)))
            ->latest('id')->paginate(self::PER_PAGE)->withQueryString();
    }
}
