<?php

namespace App\Services\Odoo\StockAndOrders\Returns;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDelivery;
use App\Models\OdooStockPlace;
use App\Models\ReturnShipment;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\Policies;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\Odoo\StockAndOrders\Support\StepInOdoo;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Where the shop takes returns in: a transfer back from the customer, bound to the movement that took the goods there, onto the shelf when they are fit for sale and onto the shelf of the
 * others when they are not. Goods of no shelf of Odoo go back the way they left, as Odoo itself sends a delivery back.
 */
class TellsReturns implements TellsOdoo
{
    private const MOVE = ['name', 'product_id', 'product_uom_qty', 'location_id', 'location_dest_id', 'origin_returned_move_id', 'to_refund', 'sale_line_id'];

    public function __construct(
        private readonly SalesOfTheShop $sales,
        private readonly StockPlaces $places,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly NamesReferences $references,
        private readonly SetAside $aside,
        private readonly Policies $policies,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Returns;
    }

    public function hears(): array
    {
        return [RecordsReturns::RECEIVED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $return = ReturnShipment::query()->withoutGlobalScopes()->find((int) $event->of->id);
        $product = $return?->product_id;
        $place = $product === null ? null : $this->places->feeding($product);
        $sale = $return === null ? null : $this->links->remoteOf($scope, $this->sales->refOfOrder((int) $return->order_id), Refs::SALE);
        $cameFromOdoo = $return !== null && OdooDelivery::query()->where(['return_shipment_id' => $return->id, 'scope_id' => $scope->id])->exists() && $this->transferOf($scope, $return) === null;
        if ($product === null || $sale === null || $cameFromOdoo || ($place !== null && ($place->scope_id !== $scope->id || $place->receiving_owner !== KeptBy::Shop))) {
            return;
        }

        $subject = 'return:' . $return->id;
        try {
            if ($this->transferOf($scope, $return) === null) {
                yield $this->making(scope: $scope, return: $return, place: $place, sale: $sale);
            }
            $transfer = $this->transferOf($scope, $return) ?? throw new OdooStoppedHere('return_not_tied');
            if ($this->odoo->one($scope, $transfer, ['state'])?->values['state'] === 'draft') {
                yield StepInOdoo::press(name: StepsDeclared::CONFIRM_RETURN, domain: OdooDomain::Returns, on: $transfer, method: 'action_confirm', of: Refs::return(id: $return->id), endsIn: ['waiting', 'confirmed', 'assigned', 'done']);
            }
            if ($this->policies->allows($scope, StepsDeclared::named(StepsDeclared::RECEIVE_RETURN))) {
                yield StepInOdoo::press(name: StepsDeclared::RECEIVE_RETURN, domain: OdooDomain::Returns, on: $transfer, method: 'button_validate', of: Refs::return(id: $return->id), endsIn: ['done']);
            }
            $this->aside->clear($scope, $subject);
        } catch (ReturnWithoutADelivery) {
            $this->aside->put(scope: $scope, subject: $subject, reason: 'nothing_left_there_to_return', facts: ['number' => $return->reference, 'order' => $return->order_id, 'units' => $return->qty]);
        } catch (OdooStoppedHere $stopped) {
            $this->aside->put(scope: $scope, subject: $subject, reason: $stopped->reason, facts: ['number' => $return->reference, 'order' => $return->order_id]);

            throw $stopped;
        }
    }

    private function transferOf(OdooScope $scope, ReturnShipment $return): ?RemoteRef
    {
        return $this->links->remoteOf($scope, Refs::return(id: $return->id), Refs::PICKING);
    }

    private function making(OdooScope $scope, ReturnShipment $return, ?OdooStockPlace $place, RemoteRef $sale): StepInOdoo
    {
        $isFit = $return->status === ReturnShipment::STATUS_RESTOCKED;
        $variant = (string) DB::table('order_details')->where('id', $return->order_details_id)->value('variant');
        $product = $this->links->remoteOf($scope, Refs::product(id: $return->product_id, variant: $variant), Refs::PRODUCT) ?? throw new OdooStoppedHere('product_not_tied');
        $origin = $this->references->referenceOf($scope, Refs::return(id: $return->id));
        $line = $this->links->remoteOf($scope, Refs::order(id: $return->order_id, line: (string) $return->order_details_id), Refs::SALE_LINE);
        $taken = $this->moveThatTookThem(scope: $scope, sale: $sale, product: $product, units: (int) $return->qty, line: $line);
        $to = ($isFit ? ($place === null ? RemoteValue::id($taken->values['location_id']) : $place->remote_location_id) : $place?->remote_unfit_location_id) ?? throw new OdooStoppedHere('no_place_for_unfit_goods');
        $from = ($place === null ? RemoteValue::id($taken->values['location_dest_id']) : $place->remote_customer_location_id) ?? throw new OdooStoppedHere('no_location_of_customers');
        $type = ($place === null ? $this->kindOfReceipt($scope, $taken) : $place->remote_receipt_type_id) ?? throw new OdooStoppedHere('no_kind_of_receipt');
        $move = [
            'product_id' => $product->id, 'product_uom_qty' => (int) $return->qty, 'location_id' => $from, 'location_dest_id' => $to,
            // Without the line of the sale Odoo would go on counting these as delivered, and invoice them.
            'origin_returned_move_id' => $taken->ref->id, 'to_refund' => true, 'sale_line_id' => is_array($taken->values['sale_line_id']) ? $taken->values['sale_line_id'][0] : false,
        ] + ($this->odoo->has($scope, Refs::MOVE, ['name']) ? ['name' => $origin] : []);

        return new StepInOdoo(
            name: StepsDeclared::MAKE_RETURN, domain: OdooDomain::Returns, model: Refs::PICKING, method: 'create', of: Refs::return(id: $return->id),
            mayFill: ['company_id', 'picking_type_id', 'location_id', 'location_dest_id', 'origin', 'move_ids', ...array_map(static fn (string $field): string => 'move_ids.' . $field, self::MOVE)],
            values: ['company_id' => $scope->companyId, 'picking_type_id' => $type, 'location_id' => $from, 'location_dest_id' => $to, 'origin' => $origin, 'move_ids' => [[0, 0, $move]]],
            foundBy: [['origin', '=', $origin], ['state', '!=', 'cancel']], is: static fn (RemoteRecord $found): bool => ($found->values['origin'] ?? null) === $origin,
        );
    }

    private function kindOfReceipt(OdooScope $scope, RemoteRecord $taken): ?int
    {
        $sentAs = RemoteValue::id($taken->values['picking_type_id']);
        $kind = $sentAs === null ? null : $this->odoo->one($scope, new RemoteRef(model: Refs::PICKING_TYPE, id: $sentAs), ['return_picking_type_id']);

        return RemoteValue::id($kind?->values['return_picking_type_id'] ?? null);
    }

    /** The movement that brought so many of these to the customer, with enough of them not back yet. */
    private function moveThatTookThem(OdooScope $scope, RemoteRef $sale, RemoteRef $product, int $units, ?RemoteRef $line): RemoteRecord
    {
        $moves = $left = [];
        foreach ($this->odoo->all($scope, Refs::MOVE, [
            ['picking_id.sale_id', '=', $sale->id], ['picking_id.picking_type_code', '=', 'outgoing'], ['product_id', '=', $product->id], ['state', '=', 'done'],
        ], ['product_qty', 'sale_line_id', 'location_id', 'location_dest_id', 'picking_type_id']) as $move) {
            $moves[$move->ref->id] = $move;
            $left[$move->ref->id] = Money::of($move->values['product_qty']);
        }
        if ($left !== []) {
            foreach ($this->odoo->all($scope, Refs::MOVE, [['origin_returned_move_id', 'in', array_keys($left)], ['state', '!=', 'cancel']], ['origin_returned_move_id', 'product_qty']) as $back) {
                $left[$back->values['origin_returned_move_id'][0]] = $left[$back->values['origin_returned_move_id'][0]]->minus($back->values['product_qty']);
            }
        }
        // The same article may stand on two lines at two prices: what came back is of the one the customer names.
        $isOfTheLine = static fn (int $moveId): bool => $line !== null && RemoteValue::id($moves[$moveId]->values['sale_line_id']) === $line->id;
        uksort($left, static fn (int $one, int $other): int => [$isOfTheLine($other), $one] <=> [$isOfTheLine($one), $other]);
        foreach ($left as $moveId => $leftOfIt) {
            if ($leftOfIt->compareTo($units) >= 0) {
                return $moves[$moveId];
            }
        }

        throw new ReturnWithoutADelivery();
    }
}
