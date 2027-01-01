<?php

namespace App\Services\Odoo\StockAndOrders\Returns;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDelivery;
use App\Models\ReturnShipment;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Fulfilment\MovesOfATransfer;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\OperationalCosts\Support\Money;

/**
 * Goods that came back to the warehouse of Odoo. They close the open return of ours that is for exactly these units, and only where Odoo is the one who receives; whatever is not exactly
 * that waits for a person. No money is given back here.
 */
class ReturnsFromOdoo implements HearsOdoo
{
    private const BY = 'odoo';

    public function __construct(
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly MovesOfATransfer $moves,
        private readonly StockPlaces $places,
        private readonly ReturnLogisticsService $returns,
        private readonly SetAside $aside,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Returns;
    }

    public function model(): string
    {
        return Refs::PICKING;
    }

    public function fields(OdooScope $scope): array
    {
        return ['name', 'state'];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['picking_type_code', '=', 'incoming'], ['move_ids.origin_returned_move_id', '!=', false]];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->deliveryItReturns($scope, $this->moves->of($scope, $record->ref->id)) === null ? InboundResult::OutOfScope : InboundResult::Updated;
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $own = $this->links->localOf($scope, $record->ref, 'return');
        $moves = $this->moves->of($scope, $record->ref->id);
        $taken = $this->deliveryItReturns($scope, $moves);
        if ($taken === null && $own === null) {
            return InboundResult::OutOfScope;
        }

        $standing = OdooDelivery::query()->firstOrNew(['scope_id' => $scope->id, 'remote_id' => $record->ref->id]);
        $wasDone = $standing->done_at !== null;
        $isDone = $record->values['state'] === 'done';
        $standing->fill([
            'sale_type' => $taken?->sale_type, 'sale_id' => $taken?->sale_id, 'way' => OdooDelivery::BACK, 'number' => RemoteValue::text($record->values['name']), 'state' => $record->values['state'],
            'return_of' => $taken?->remote_id, 'return_shipment_id' => $own === null ? $standing->return_shipment_id : (int) $own->id, 'lines' => $moves, 'done_at' => $isDone ? $standing->done_at ?? now() : null,
        ])->save();
        if ($own !== null) {
            return InboundResult::Echo;
        }
        if ($isDone && !$wasDone) {
            $this->closeTheReturn(scope: $scope, transfer: $standing, moves: $moves);
        }

        return $standing->wasRecentlyCreated ? InboundResult::Created : InboundResult::Updated;
    }

    /** @param list<array<string, mixed>> $moves */
    private function closeTheReturn(OdooScope $scope, OdooDelivery $transfer, array $moves): void
    {
        $subject = 'transfer:' . $transfer->remote_id;
        foreach ($moves as $move) {
            $place = $move['product'] === null ? null : $this->places->feeding($move['product']);
            $units = (int) (float) $move['ready'];
            $waiting = $transfer->sale_type !== 'order' ? collect() : ReturnShipment::query()->withoutGlobalScopes()
                ->where(['order_id' => $transfer->sale_id, 'product_id' => $move['product'], 'qty' => $units])->whereIn('status', [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT])->get();
            $reason = match (true) {
                $place === null => 'return_on_no_shelf_of_ours',
                $place->receiving_owner !== KeptBy::Odoo => 'received_there_shop_receives',
                !Money::of($move['ready'])->equals($units), $waiting->count() !== 1 => 'return_without_a_case',
                default => null,
            };
            $result = $reason === null
                ? $this->returns->receive(rma: $waiting->first(), byType: self::BY, isFitForSale: $this->isForSale(scope: $scope, location: $move['to'], sellable: $place->remote_location_id, unfit: $place->remote_unfit_location_id))
                : ['ok' => false, 'reason' => $reason];
            if ($result['ok']) {
                $transfer->update(['return_shipment_id' => $waiting->first()->id]);

                continue;
            }
            $this->aside->put(scope: $scope, subject: $subject, reason: $reason ?? 'return_could_not_be_received', facts: [
                'transfer' => $transfer->number, 'order' => $transfer->sale_id, 'product' => $move['product'], 'units' => $move['ready'],
            ]);
        }
    }

    /** Only what lies on the shelf we sell from, and not on the shelf of the damaged that may be a part of it. */
    private function isForSale(OdooScope $scope, ?int $location, int $sellable, ?int $unfit): bool
    {
        $where = [['id', '=', $location], ['id', 'child_of', [$sellable]]];

        return $this->odoo->count($scope, 'stock.location', $unfit === null ? $where : [...$where, '!', ['id', 'child_of', [$unfit]]]) === 1;
    }

    /** @param list<array<string, mixed>> $moves */
    private function deliveryItReturns(OdooScope $scope, array $moves): ?OdooDelivery
    {
        $returned = array_values(array_unique(array_filter(array_column($moves, 'returns'))));
        foreach ($returned === [] ? [] : $this->odoo->all($scope, Refs::MOVE, [['id', 'in', $returned]], ['picking_id']) as $move) {
            $delivery = OdooDelivery::query()->where(['scope_id' => $scope->id, 'remote_id' => RemoteValue::id($move->values['picking_id']), 'way' => OdooDelivery::OUT])->first();
            if ($delivery !== null) {
                return $delivery;
            }
        }

        return null;
    }
}
