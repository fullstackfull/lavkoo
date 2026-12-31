<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Services\Odoo\Data\OdooScope;

/** Goods moved. Odoo takes a quantity that came to nothing off its list, so the last unit leaves no other trace than this. */
class MovesFromOdoo extends HearsOfAShelf
{
    public function model(): string
    {
        return 'stock.move';
    }

    public function fields(OdooScope $scope): array
    {
        return ['product_id', 'state', 'write_date'];
    }

    public function where(OdooScope $scope): array
    {
        return ['|', ['location_id', 'child_of', $this->locationsOf($scope)], ['location_dest_id', 'child_of', $this->locationsOf($scope)], ['state', '!=', 'draft']];
    }
}
