<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\DocumentWaits;

/** The partner a document of a customer is written to. A guest has the one the scope names for guests, and nobody is made from here. */
class CustomerThere
{
    public function __construct(private readonly LinkBook $links, private readonly PolicyBook $policies)
    {
    }

    public function of(OdooScope $scope, ?int $customerId): int
    {
        $partner = $customerId === null
            ? (int) $this->policies->setting($scope, OdooDomain::Invoicing, 'guest_partner')
            : (int) $this->links->remoteOf($scope, new LocalRef(type: 'customer', id: (string) $customerId), 'res.partner')?->id;

        return $partner > 0 ? $partner : throw new DocumentWaits(reason: DocumentWaits::CUSTOMER_NOT_TIED, about: $customerId === null ? 'guest' : (string) $customerId);
    }
}
