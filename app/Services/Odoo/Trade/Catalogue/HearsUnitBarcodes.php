<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Product;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;

/** Packs of Odoo 19: a pack is a unit, and the article has a barcode for it. */
final class HearsUnitBarcodes extends HearsPacks
{
    public function model(): string
    {
        return 'product.uom';
    }

    public function fields(OdooScope $scope): array
    {
        return ['barcode', 'product_id', 'uom_id', 'company_id'];
    }

    protected function piecesIn(OdooScope $scope, RemoteRecord $record, Product $product): ?string
    {
        $unit = RemoteValue::id(record: $record, field: 'uom_id');

        return $unit === null ? null : $this->units->piecesOf(scope: $scope, shopUnit: (string) $product->unit, quantity: '1', from: $unit);
    }

    protected function nameOf(RemoteRecord $record): string
    {
        return RemoteValue::label(record: $record, field: 'uom_id') ?? '';
    }
}
