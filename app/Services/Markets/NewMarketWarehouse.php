<?php

namespace App\Services\Markets;

use App\Models\InventoryLocation;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Makes the first warehouse of a market that was added from the panel, with its audit line. One that is there already is left as it is and writes none. */
final class NewMarketWarehouse
{
    public function __construct(
        private readonly InventoryLocationService $locations,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @throws InvalidArgumentException with the reason, when it cannot be made here */
    public function make(string $storefront, string $by): InventoryLocation
    {
        $code = strtoupper(trim($storefront));

        if (!MarketRegister::added($code)) {
            throw new InvalidArgumentException('This market was not added from the panel: its warehouse is made where it always was.');
        }

        return DB::transaction(function () use ($code, $by): InventoryLocation {
            $warehouse = $this->locations->ensureOwnWarehouseFor(market: $code)
                ?? throw new InvalidArgumentException('A warehouse cannot name its market yet: storefronts are off, or the migrations have not run.');

            if ($warehouse->wasRecentlyCreated) {
                $this->audit->recordOrFail(
                    action: 'storefront.warehouse.made',
                    subject: ['type' => 'inventory_location', 'id' => $warehouse->id],
                    after: ['code' => $warehouse->code, 'name' => $warehouse->name],
                    context: ['by' => trim($by)],
                    country: $code,
                );
            }

            return $warehouse;
        });
    }
}
