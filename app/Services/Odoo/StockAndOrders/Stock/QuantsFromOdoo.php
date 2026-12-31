<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Services\Odoo\Data\OdooScope;

/** What stands or is promised at a location changed. */
class QuantsFromOdoo extends HearsOfAShelf
{
    public function model(): string
    {
        return 'stock.quant';
    }

    public function fields(OdooScope $scope): array
    {
        return ['product_id', 'write_date'];
    }

    public function where(OdooScope $scope): array
    {
        return [['location_id', 'child_of', $this->locationsOf($scope)], ['location_id.usage', '=', 'internal']];
    }
}
