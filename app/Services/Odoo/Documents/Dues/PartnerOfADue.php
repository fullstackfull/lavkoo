<?php

namespace App\Services\Odoo\Documents\Dues;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\DocumentWaits;

/** The contact in Odoo of a seller or a creator, and only in the books of the company that owes or is owed. */
class PartnerOfADue
{
    public function __construct(private readonly LinkBook $links)
    {
    }

    public function of(OdooScope $scope, LocalRef $partner, ?int $legalEntityId): int
    {
        if ($scope->legalEntityId !== null && $legalEntityId !== $scope->legalEntityId) {
            throw new DocumentWaits(reason: $legalEntityId === null ? DocumentWaits::COMPANY_NOT_NAMED : DocumentWaits::COMPANY_IS_ANOTHER);
        }

        return $this->links->remoteOf($scope, $partner, 'res.partner')?->id
            ?? throw new DocumentWaits(reason: $partner->type === 'creator' ? DocumentWaits::CREATOR_NOT_TIED : DocumentWaits::SELLER_NOT_TIED, about: $partner->id);
    }
}
