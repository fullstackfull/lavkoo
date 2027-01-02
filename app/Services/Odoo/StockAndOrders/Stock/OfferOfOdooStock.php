<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Models\InventoryLocationBalance;
use App\Models\OdooStockPlace;
use App\Services\Fulfillment\StoreFigureWriter;
use Illuminate\Support\Facades\DB;

/**
 * What the store may sell of a product Odoo counts: the free units of the last figure, less ours that it does not show yet. Worked out whole every time and never added to or taken from,
 * so the same event ten times leaves the same number. A figure older than the place allows is not sold from; the figure itself is kept as it was heard.
 */
class OfferOfOdooStock
{
    public const REASON = 'odoo_stock';

    public function __construct(
        private readonly StockPlaces $places,
        private readonly UnitsOdooHasNotCounted $notCounted,
        private readonly StoreFigureWriter $writer,
    ) {
    }

    /** @return array{applied: int, refused: int} */
    public function rewrite(int $productId): array
    {
        $outcome = ['applied' => 0, 'refused' => 0];
        $place = $this->places->feeding(productId: $productId);
        if ($place === null) {
            return $outcome;
        }

        DB::transaction(function () use ($place, $productId, &$outcome): void {
            // The product before anything else is read: a sale holds it until it is written, and what is read after the wait has that sale in it.
            $locked = DB::table('products')->where('id', $productId)->lockForUpdate()->exists();
            $outcome = ['applied' => 0, 'refused' => 0];
            foreach ($locked ? InventoryLocationBalance::where(['location_id' => $place->location_id, 'product_id' => $productId])->orderBy('id')->get() : [] as $balance) {
                $available = $this->of(place: $place, balance: $balance);
                if ($available === null) {
                    continue;
                }
                $written = $this->writer->write(
                    product: DB::table('products')->where('id', $productId)->first(),
                    variantKey: (string) $balance->variant_key,
                    available: $available,
                    reason: self::REASON,
                );
                $outcome[$written === StoreFigureWriter::UNSUPPORTED ? 'refused' : 'applied']++;
            }
        }, attempts: 3);

        return $outcome;
    }

    /** Null while Odoo was never heard of this product: then the store keeps what it had. */
    public function of(OdooStockPlace $place, InventoryLocationBalance $balance): ?int
    {
        if ($balance->available === null) {
            return null;
        }
        if (self::isTooOld(place: $place, balance: $balance)) {
            return 0;
        }

        return max(0, $balance->available
            + $this->notCounted->heldForPayingCustomers(place: $place, productId: $balance->product_id, variantKey: (string) $balance->variant_key)
            - $this->notCounted->ofTheStore(place: $place, productId: $balance->product_id, variantKey: (string) $balance->variant_key)
            - $this->notCounted->ofTheChannels(place: $place, productId: $balance->product_id, variantKey: (string) $balance->variant_key));
    }

    public static function isTooOld(OdooStockPlace $place, InventoryLocationBalance $balance): bool
    {
        return $balance->source_synced_at === null || $balance->source_synced_at->lt(now()->subMinutes((int) $place->longest_age_minutes));
    }
}
