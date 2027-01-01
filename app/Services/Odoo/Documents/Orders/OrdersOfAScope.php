<?php

namespace App\Services\Odoo\Documents\Orders;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\PaidOrderReader;

/** The orders whose documents are made from here. A sale of a marketplace belongs to the channels, and a ticket to the session of its till. */
class OrdersOfAScope
{
    public const SOLD_BY_THE_COMPANY = 'principal';

    public const BY_THE_SESSION = 'session';

    public function __construct(
        private readonly PaidOrderReader $orders,
        private readonly PolicyBook $policies,
    ) {
    }

    /** An order that has documents of its own. A ticket that was told in its day stays there, whatever the setting says later. */
    public function of(OdooScope $scope, int $orderId): ?PaidOrder
    {
        $order = $this->any(scope: $scope, orderId: $orderId);

        return $order !== null && $order->isATillSale && $this->isToldByItsDay(scope: $scope, orderId: $orderId) ? null : $order;
    }

    public function ticket(OdooScope $scope, int $orderId): ?PaidOrder
    {
        $order = $this->any(scope: $scope, orderId: $orderId);

        return $order?->isATillSale === true ? $order : null;
    }

    public function isToldByItsDay(OdooScope $scope, int $orderId): bool
    {
        return $this->policies->setting($scope, OdooDomain::Invoicing, 'tills') === self::BY_THE_SESSION
            || OdooDocument::query()->where(['scope_id' => $scope->id, 'kind' => DocumentKind::TillTicket->value, 'order_id' => $orderId])->exists();
    }

    private function any(OdooScope $scope, int $orderId): ?PaidOrder
    {
        $order = $this->orders->read(orderId: $orderId);
        if ($order === null || $order->isFromAMarketplace) {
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
