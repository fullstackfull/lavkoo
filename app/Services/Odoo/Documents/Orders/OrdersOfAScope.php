<?php

namespace App\Services\Odoo\Documents\Orders;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentSwitches;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\PaidOrderReader;

/** The orders whose documents are made from here. A sale of a marketplace belongs to the channels, and a ticket to the session of its till. */
class OrdersOfAScope
{
    public const SOLD_BY_THE_COMPANY = 'principal';

    public function __construct(
        private readonly PaidOrderReader $orders,
        private readonly PolicyBook $policies,
        private readonly DocumentSwitches $switches,
    ) {
    }

    public function of(OdooScope $scope, int $orderId): ?PaidOrder
    {
        $order = $this->orders->read(orderId: $orderId);
        if ($order === null || $order->isFromAMarketplace || ($order->isATillSale && $this->switches->isOn(ability: DocumentSwitches::TILL_SESSIONS, scope: $scope))) {
            return null;
        }
        if ($scope->legalEntityId !== null && $order->legalEntityId !== $scope->legalEntityId) {
            throw new DocumentWaits(reason: DocumentWaits::COMPANY_IS_ANOTHER);
        }
        if ($order->isOfASeller && $this->policies->setting($scope, OdooDomain::Invoicing, 'seller_sales') !== self::SOLD_BY_THE_COMPANY) {
            throw new DocumentWaits(reason: DocumentWaits::SELLER_POLICY_NOT_SET);
        }

        return $order;
    }
}
