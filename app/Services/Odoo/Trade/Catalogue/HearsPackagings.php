<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Product;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;

/** Packs of Odoo 17 and 18. */
final class HearsPackagings extends HearsPacks
{
    public function model(): string
    {
        return 'product.packaging';
    }

    public function fields(OdooScope $scope): array
    {
        return ['name', 'qty', 'barcode', 'product_id', 'product_uom_id', 'company_id'];
    }

    protected function piecesIn(OdooScope $scope, RemoteRecord $record, Product $product): ?string
    {
        $quantity = RemoteValue::amount(record: $record, field: 'qty');
        $unit = RemoteValue::id(record: $record, field: 'product_uom_id');

        return $quantity === null || $unit === null || bccomp($quantity, '0', 6) !== 1 ? null : $this->units->piecesOf(scope: $scope, shopUnit: (string) $product->unit, quantity: $quantity, from: $unit);
    }

    protected function nameOf(RemoteRecord $record): string
    {
        return RemoteValue::text(record: $record, field: 'name') ?? '';
    }
}
