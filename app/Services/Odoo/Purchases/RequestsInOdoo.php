<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Services\DirectSupply\DirectOrders;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;

/**
 * The lines of purchase orders over there that one of our requests stands on. A confirmed one says that the supplier was asked, where the agreement leaves the asking to Odoo; nothing
 * else about it changes anything here. A line that was cancelled there, or that asks for another number of units, is a difference a person looks at.
 */
class RequestsInOdoo implements HearsOdoo
{
    private const ASKED = ['purchase', 'done'];

    public function __construct(
        private readonly LinkBook $links,
        private readonly DirectOrders $orders,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Dropship;
    }

    public function model(): string
    {
        return 'purchase.order.line';
    }

    public function fields(OdooScope $scope): array
    {
        return ['order_id', 'product_id', 'product_qty', 'price_unit', 'currency_id', 'state', 'company_id'];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['order_id.picking_type_id.code', '=', 'dropship']];
    }

    public function alsoChangesWith(): array
    {
        return ['purchase.order:order_id'];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->judge($scope, $record)[0];
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        [$result, $line] = $this->judge($scope, $record);
        if ($result === InboundResult::Updated) {
            $this->orders->sentByOdoo(order: $line->directOrder, supplierNumber: null);
        }

        return $result;
    }

    /** @return array{0: InboundResult, 1: ?DirectOrderLine} */
    private function judge(OdooScope $scope, RemoteRecord $record): array
    {
        if (RemoteValue::id($record->values['company_id'] ?? null) !== $scope->companyId) {
            return [InboundResult::OutOfScope, null];
        }
        $local = $this->links->localOf($scope, new RemoteRef(model: $this->model(), id: $record->ref->id), 'direct_order');
        $line = $local === null ? null : DirectOrderLine::query()->with('directOrder')->where('direct_order_id', (int) $local->id)->find((int) $local->line);
        if ($line === null) {
            return [InboundResult::NeedsTying, null];
        }
        /** @var DirectOrder $order */
        $order = $line->directOrder;
        $state = RemoteValue::text($record->values['state'] ?? null);
        $isOff = $order->state === DirectOrderState::CalledOff->value;
        $wanted = Money::of($line->quantity)->minus($line->quantity_called_off);
        if (($state === 'cancel') !== $isOff || (!$isOff && !RemoteValue::same($wanted, $record->values['product_qty'] ?? null))) {
            return [InboundResult::Conflict, $line];
        }

        return [
            in_array($state, self::ASKED, true) && $order->request_sent_by === 'odoo' && $order->state === DirectOrderState::WaitsForOdoo->value ? InboundResult::Updated : InboundResult::Unchanged,
            $line,
        ];
    }
}
