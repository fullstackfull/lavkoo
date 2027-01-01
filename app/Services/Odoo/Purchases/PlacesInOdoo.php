<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;

/** Finds the numbers over there that a document of a purchase is made of. Nothing is guessed: what is not tied, not set or not of the right kind holds the document back with its reason. */
class PlacesInOdoo
{
    public function __construct(
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly ReadsOdoo $odoo,
        private readonly NamesReferences $references,
    ) {
    }

    /** The one text that names a record of ours over there. The engine makes it. */
    public function reference(OdooScope $scope, LocalRef $local): string
    {
        return $this->references->referenceOf($scope, $local);
    }

    public function supplier(OdooScope $scope, int $supplierId): int
    {
        return $this->links->remoteOf($scope, new LocalRef(type: 'supplier', id: (string) $supplierId), 'res.partner')?->id ?? throw new OdooStoppedHere('supplier_not_tied');
    }

    public function product(OdooScope $scope, ?int $productId, string $variant = ''): int
    {
        $tied = $productId === null ? null : $this->links->remoteOf($scope, new LocalRef(type: 'product', id: (string) $productId, line: $variant), 'product.product');

        return $tied?->id ?? throw new OdooStoppedHere('product_not_tied');
    }

    public function currency(OdooScope $scope, string $code): int
    {
        foreach ($this->odoo->all($scope, 'res.currency', [['name', '=', $code], ['active', '=', true]], ['name']) as $currency) {
            return $currency->ref->id;
        }

        throw new OdooStoppedHere('currency_not_active');
    }

    /** The kind of movement that takes goods from the supplier to the customer. Any other kind would put them on a shelf, so its own code is read there before it is used. */
    public function dropshipOperation(OdooScope $scope): int
    {
        $id = (int) $this->policies->setting($scope, OdooDomain::Dropship, 'operation_type');
        if ($id < 1) {
            throw new OdooStoppedHere('dropship_operation_not_set');
        }
        $kind = $this->odoo->one($scope, new RemoteRef(model: 'stock.picking.type', id: $id), ['code', 'company_id']);
        if (RemoteValue::text($kind?->values['code'] ?? null) !== 'dropship') {
            throw new OdooStoppedHere('operation_is_not_dropship');
        }

        return $id;
    }

    /** The document of a purchase in Odoo that a line of a request stands on. */
    public function purchaseLine(OdooScope $scope, int $directOrderId, int $lineId): ?RemoteRef
    {
        return $this->links->remoteOf($scope, new LocalRef(type: 'direct_order', id: (string) $directOrderId, line: (string) $lineId), 'purchase.order.line');
    }

    /** A document as it stands there now, for what is done to it. */
    public function document(OdooScope $scope, RemoteRef $document): RemoteRecord
    {
        return $this->odoo->one($scope, $document, ['state', 'amount_total', 'currency_id']) ?? throw new OdooStoppedHere('document_gone_there');
    }

    public function required(OdooScope $scope, OdooDomain $domain, string $name): string
    {
        $value = $this->policies->setting($scope, $domain, $name);

        return blank($value) ? throw new OdooStoppedHere($name . '_not_set') : (string) $value;
    }

    public function isSet(OdooScope $scope, OdooDomain $domain, string $name): bool
    {
        return filter_var($this->policies->setting($scope, $domain, $name), FILTER_VALIDATE_BOOLEAN);
    }
}
