<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** Finds the numbers over there that a document of a purchase is made of. Nothing is guessed: what is not tied, not set or not of the right kind holds the document back with its reason. */
class PlacesInOdoo
{
    public function __construct(
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly ReadsOdoo $odoo,
    ) {
    }

    /** The one text that names a record of ours in a scope, whichever shop of the owner wrote it. */
    public function reference(OdooScope $scope, LocalRef $local): string
    {
        return implode(':', [$scope->installation, $scope->id, $local->type, $local->id]);
    }

    public function supplier(OdooScope $scope, int $supplierId): int
    {
        return $this->links->remoteOf($scope, new LocalRef(type: 'supplier', id: (string) $supplierId), 'res.partner')?->id ?? throw new NotYet('supplier_not_tied');
    }

    public function product(OdooScope $scope, ?int $productId, string $variant = ''): int
    {
        $tied = $productId === null ? null : $this->links->remoteOf($scope, new LocalRef(type: 'product', id: (string) $productId, line: $variant), 'product.product');

        return $tied?->id ?? throw new NotYet('product_not_tied');
    }

    public function currency(OdooScope $scope, string $code): int
    {
        foreach ($this->odoo->all($scope, 'res.currency', [['name', '=', $code], ['active', '=', true]], ['name']) as $currency) {
            return $currency->ref->id;
        }

        throw new NotYet('currency_not_active');
    }

    /** The kind of movement that takes goods from the supplier to the customer. Any other kind would put them on a shelf, so its own code is read there before it is used. */
    public function dropshipOperation(OdooScope $scope): int
    {
        $id = (int) $this->policies->setting($scope, OdooDomain::Dropship, 'operation_type');
        if ($id < 1) {
            throw new NotYet('dropship_operation_not_set');
        }
        $kind = $this->odoo->one($scope, new RemoteRef(model: 'stock.picking.type', id: $id), ['code', 'company_id']);
        if (RemoteValue::text($kind?->values['code'] ?? null) !== 'dropship') {
            throw new NotYet('operation_is_not_dropship');
        }

        return $id;
    }

    /** The document of a purchase in Odoo that a line of a request stands on. */
    public function purchaseLine(OdooScope $scope, int $directOrderId, int $lineId): ?RemoteRef
    {
        return $this->links->remoteOf($scope, new LocalRef(type: 'direct_order', id: (string) $directOrderId, line: (string) $lineId), 'purchase.order.line');
    }

    /** The one record that meets all of it, null for none, and held back for more than one. @param list<string> $fields */
    public function onlyOne(OdooScope $scope, string $model, array $where, array $fields, string $ifMore): ?RemoteRecord
    {
        $found = null;
        foreach ($this->odoo->all($scope, $model, $where, $fields) as $record) {
            if ($found !== null) {
                throw new NotYet($ifMore);
            }
            $found = $record;
        }

        return $found;
    }

    public function required(OdooScope $scope, OdooDomain $domain, string $name): string
    {
        $value = $this->policies->setting($scope, $domain, $name);

        return blank($value) ? throw new NotYet($name . '_not_set') : (string) $value;
    }

    public function isSet(OdooScope $scope, OdooDomain $domain, string $name): bool
    {
        return filter_var($this->policies->setting($scope, $domain, $name), FILTER_VALIDATE_BOOLEAN);
    }
}
