<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\KeptBy;
use App\Models\OdooStockPlace;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;

/** Who does a stage of a sale, by the shelves its goods are sold from. What no shelf of Odoo feeds is counted, sent and taken back by the shop. Where the shelves do not agree, nobody does it by itself. */
class StageOwners
{
    public function __construct(private readonly StockPlaces $places)
    {
    }

    /** @param list<int> $productIds */
    public function ofShipping(array $productIds): KeptBy
    {
        return $this->ofStage(static fn (OdooStockPlace $place): KeptBy => $place->shipping_owner, $productIds);
    }

    /** @param list<int> $productIds */
    public function ofReceiving(array $productIds): KeptBy
    {
        return $this->ofStage(static fn (OdooStockPlace $place): KeptBy => $place->receiving_owner, $productIds);
    }

    /**
     * @param callable(OdooStockPlace): KeptBy $owner
     * @param list<int> $productIds
     */
    private function ofStage(callable $owner, array $productIds): KeptBy
    {
        $owners = [];
        foreach ($productIds as $productId) {
            $place = $this->places->feeding($productId);
            $owners[] = $place === null ? KeptBy::Shop : $owner($place);
        }

        return $owners !== [] && count(array_unique($owners, SORT_REGULAR)) === 1 ? $owners[0] : KeptBy::Undecided;
    }
}
