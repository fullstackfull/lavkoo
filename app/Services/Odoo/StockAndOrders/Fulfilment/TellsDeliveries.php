<?php

namespace App\Services\Odoo\StockAndOrders\Fulfilment;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Policies;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Orders\SaleOfTheShop;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\Odoo\StockAndOrders\Support\StageOwners;
use App\Services\Odoo\StockAndOrders\Support\StepInOdoo;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\OperationalCosts\Support\Money;

/**
 * Where the shop ships: the number of the parcel goes to the delivery that Odoo made by itself when the sale was confirmed, and once the goods have left, that delivery is done there. None
 * is made from here, so there is never a second one.
 */
class TellsDeliveries implements TellsOdoo
{
    private const OPEN = ['draft', 'waiting', 'confirmed', 'assigned'];

    private const TRACKING = 'carrier_tracking_ref';

    public function __construct(
        private readonly SalesOfTheShop $sales,
        private readonly StageOwners $owners,
        private readonly MovesOfATransfer $moves,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly SetAside $aside,
        private readonly Policies $policies,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Fulfilment;
    }

    public function hears(): array
    {
        return [RecordsSales::MOVED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $sale = $this->sales->read($event->of);
        $there = $sale === null || $sale->ref->type !== $event->of->type ? null : $this->links->remoteOf($scope, $sale->ref, Refs::SALE);
        if ($there === null || $sale->isCancelled || !($sale->hasLeft || $sale->tracking !== null) || $this->owners->ofShipping($sale->productIds()) !== KeptBy::Shop) {
            return;
        }
        $hasTracking = $this->odoo->has($scope, Refs::PICKING, [self::TRACKING]);
        $open = iterator_to_array($this->odoo->all($scope, Refs::PICKING, [
            ['sale_id', '=', $there->id], ['picking_type_code', '=', 'outgoing'], ['state', 'in', self::OPEN],
        ], ['state', ...($hasTracking ? [self::TRACKING] : [])]), preserve_keys: false);

        foreach ($open as $delivery) {
            if ($hasTracking && $sale->tracking !== null && $delivery->values[self::TRACKING] !== $sale->tracking) {
                yield $this->naming(sale: $sale, delivery: $delivery->ref, version: $event->of->version);
            }
            if ($sale->hasLeft && $this->policies->allows($scope, self::sending())) {
                yield from $this->sendingOut(scope: $scope, sale: $sale, delivery: $delivery->ref, version: $event->of->version);
            }
        }
    }

    /** @return iterable<StepInOdoo> */
    private function sendingOut(OdooScope $scope, SaleOfTheShop $sale, RemoteRef $delivery, string $version): iterable
    {
        $subject = 'delivery:' . $delivery->id;
        foreach ($this->moves->of($scope, $delivery->id) as $move) {
            if (!Money::of($move['ready'])->equals($move['asked'])) {
                // The goods are gone from here and Odoo has not got them: its figure is wrong, and a part of a delivery would hide it.
                $this->aside->put(scope: $scope, subject: $subject, reason: 'left_here_short_there', facts: ['number' => $sale->number, 'product' => $move['product'], 'asked' => $move['asked'], 'ready' => $move['ready']]);

                return;
            }
        }
        yield StepInOdoo::press(
            name: StepsDeclared::SEND_DELIVERY, domain: OdooDomain::Fulfilment, on: $delivery, method: 'button_validate', of: self::parcel($sale, $delivery, $version), endsIn: ['done'],
        );
        $this->aside->clear($scope, $subject);
    }

    private function naming(SaleOfTheShop $sale, RemoteRef $delivery, string $version): StepInOdoo
    {
        $number = $sale->tracking;

        return new StepInOdoo(
            name: StepsDeclared::NAME_TRACKING, domain: OdooDomain::Fulfilment, model: Refs::PICKING, method: 'write', of: self::parcel($sale, $delivery, $version), mayFill: [self::TRACKING],
            values: [self::TRACKING => $number], foundBy: [['id', '=', $delivery->id]], is: static fn (RemoteRecord $found): bool => ($found->values[self::TRACKING] ?? null) === $number, on: $delivery,
        );
    }

    private static function parcel(SaleOfTheShop $sale, RemoteRef $delivery, string $version): LocalRef
    {
        return new LocalRef(type: $sale->ref->type, id: $sale->ref->id, line: 'P' . $delivery->id, version: $version);
    }

    private static function sending(): OdooOperation
    {
        return StepsDeclared::named(StepsDeclared::SEND_DELIVERY);
    }
}
