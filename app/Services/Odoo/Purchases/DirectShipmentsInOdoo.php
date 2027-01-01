<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectDelivery;
use App\Models\DirectOrderLine;
use App\Services\DirectSupply\DirectDeliveries;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use Carbon\CarbonImmutable;

/**
 * What Odoo says was sent from a supplier straight to a customer, for the requests Odoo itself sent. Where we asked the supplier, their own parcel tells it, and what stands over
 * there is only a second telling of the same units. It is kept as something that was said, with its cost: it starts no shipment, tells no customer and touches no stock.
 */
class DirectShipmentsInOdoo implements HearsOdoo
{
    private const TOLD_BY = 'odoo';

    public function __construct(
        private readonly LinkBook $links,
        private readonly DirectDeliveries $deliveries,
        private readonly DirectOrders $orders,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Dropship;
    }

    public function model(): string
    {
        return 'stock.move';
    }

    public function fields(OdooScope $scope): array
    {
        return ['purchase_line_id', 'state', 'quantity', 'date', 'origin_returned_move_id', 'company_id'];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['state', '=', 'done'], ['purchase_line_id', '!=', false], ['picking_id.picking_type_id.code', '=', 'dropship']];
    }

    public function alsoChangesWith(): array
    {
        return ['stock.move.line:move_id'];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->judge($scope, $record)[0];
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        [$result, $line, $kind] = $this->judge($scope, $record);
        if ($result !== InboundResult::Created) {
            return $result;
        }
        $quantity = (string) RemoteValue::money($record->values['quantity'] ?? null);
        try {
            if ($kind === DirectDeliveries::RETURNED) {
                // Odoo keeps no sign of a delivery at the door for such a shipment; what came back had arrived.
                $this->tell($line, DirectDeliveries::DELIVERED, $quantity, $record);
            }
            $this->tell($line, $kind, $quantity, $record);
        } catch (SupplyRefusal) {
            return InboundResult::Conflict;
        }
        $this->orders->refreshCosts(order: $line->directOrder);

        return $result;
    }

    private function tell(DirectOrderLine $line, string $kind, string $quantity, RemoteRecord $record): void
    {
        $this->deliveries->tell(
            line: $line, kind: $kind, quantity: $quantity, reference: 'stock.move:' . $record->ref->id, toldBy: self::TOLD_BY, adminId: null,
            happenedAt: CarbonImmutable::parse(RemoteValue::text($record->values['date'] ?? null) ?: 'now', 'UTC'),
        );
    }

    /** @return array{0: InboundResult, 1: ?DirectOrderLine, 2: string} */
    private function judge(OdooScope $scope, RemoteRecord $record): array
    {
        $kind = RemoteValue::id($record->values['origin_returned_move_id'] ?? null) === null ? DirectDeliveries::SHIPPED : DirectDeliveries::RETURNED;
        if (RemoteValue::id($record->values['company_id'] ?? null) !== $scope->companyId || RemoteValue::text($record->values['state'] ?? null) !== 'done') {
            return [InboundResult::OutOfScope, null, $kind];
        }
        $asked = RemoteValue::id($record->values['purchase_line_id'] ?? null);
        $local = $asked === null ? null : $this->links->localOf($scope, new RemoteRef(model: 'purchase.order.line', id: $asked), 'direct_order');
        $line = $local === null ? null : DirectOrderLine::query()->with('directOrder')->where('direct_order_id', (int) $local->id)->find((int) $local->line);
        if ($line === null) {
            return [InboundResult::NeedsTying, null, $kind];
        }
        $isTold = DirectDelivery::query()->where('once_key', OnceKey::of('direct-delivery', $line->id, $kind, 'stock.move:' . $record->ref->id))->exists();
        if ($isTold || $line->directOrder->request_sent_by !== 'odoo') {
            return [InboundResult::Unchanged, $line, $kind];
        }

        return [DirectOrderState::from($line->directOrder->state)->isBeforeTheRequest() ? InboundResult::Conflict : InboundResult::Created, $line, $kind];
    }
}
