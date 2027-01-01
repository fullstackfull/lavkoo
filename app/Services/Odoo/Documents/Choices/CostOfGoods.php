<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\OdooDomain;
use App\Enums\OperationalCosts\CostComponent;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;

/** Goods that leave cost the company once. Where the stock of Odoo books that cost, the costs of the shop do not send it a second time. */
class CostOfGoods
{
    private const BOOKED_BY_THE_STOCK = [CostComponent::Cogs, CostComponent::SupplierCost];

    public function __construct(private readonly Scopes $scopes, private readonly PolicyBook $policies)
    {
    }

    public function isBookedByTheStock(?string $component, ?int $legalEntityId): bool
    {
        return in_array(CostComponent::tryFrom((string) $component), self::BOOKED_BY_THE_STOCK, true)
            && collect($this->scopes->openFor(OdooDomain::Invoicing))->contains(
                fn (OdooScope $scope): bool => $scope->legalEntityId === $legalEntityId
                    && $this->policies->setting($scope, OdooDomain::Invoicing, DocumentChoices::COST_OF_GOODS) === DocumentChoices::BY_THE_STOCK,
            );
    }
}
