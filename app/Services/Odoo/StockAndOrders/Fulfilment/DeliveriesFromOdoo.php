<?php

namespace App\Services\Odoo\StockAndOrders\Fulfilment;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDelivery;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\StockAndOrders\Orders\SaleOfTheShop;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\Odoo\StockAndOrders\Support\StageOwners;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The deliveries Odoo made for our sales: each part of a split one, and what waits for more goods, as a row of its own. The number of the parcel is written on the order; the order is not
 * moved, no carrier is asked and no customer is written to.
 */
class DeliveriesFromOdoo implements HearsOdoo
{
    /** Said of an event for the part that makes the documents. */
    public const DELIVERED = 'fulfilment.delivered';

    private const OF_A_CARRIER = ['carrier_tracking_ref', 'carrier_id'];

    private const LONGEST_TRACKING = 191;

    public function __construct(
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly MovesOfATransfer $moves,
        private readonly SalesOfTheShop $sales,
        private readonly StageOwners $owners,
        private readonly SetAside $aside,
        private readonly ShopOutbox $outbox,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Fulfilment;
    }

    public function model(): string
    {
        return Refs::PICKING;
    }

    public function fields(OdooScope $scope): array
    {
        // The two of the carrier come with Odoo's own delivery module.
        $carrier = array_filter(self::OF_A_CARRIER, fn (string $field): bool => $this->odoo->has($scope, Refs::PICKING, [$field]));

        return ['name', 'state', 'sale_id', 'backorder_id', 'date_done', ...array_values($carrier)];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['picking_type_code', '=', 'outgoing'], ['sale_id', '!=', false]];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return match (true) {
            $this->saleOf($scope, $record) === null => InboundResult::OutOfScope,
            $this->standing($scope, $record)->exists => InboundResult::Updated,
            default => InboundResult::Created,
        };
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $of = $this->saleOf($scope, $record);
        if ($of === null) {
            return InboundResult::OutOfScope;
        }
        $delivery = $this->standing($scope, $record);
        $wasDone = $delivery->done_at !== null;
        $isDone = $record->values['state'] === 'done';
        $delivery->fill([
            'sale_type' => $of->type, 'sale_id' => (int) $of->id, 'way' => OdooDelivery::OUT, 'number' => RemoteValue::text($record->values['name']), 'state' => $record->values['state'],
            'backorder_of' => RemoteValue::id($record->values['backorder_id']), 'carrier' => RemoteValue::name($record->values['carrier_id'] ?? null),
            'tracking_number' => RemoteValue::text($record->values['carrier_tracking_ref'] ?? null), 'lines' => $this->moves->of($scope, $record->ref->id),
            'done_at' => $isDone ? $delivery->done_at ?? self::momentOf($record->values['date_done'] ?? null) : null,
        ]);
        $isNew = !$delivery->exists;
        if (!$isNew && !$delivery->isDirty()) {
            return InboundResult::Unchanged;
        }
        $delivery->save();

        $sale = $this->sales->read($of);
        if ($sale !== null) {
            $this->followOn(scope: $scope, sale: $sale, delivery: $delivery, hasJustLeft: $isDone && !$wasDone);
        }

        return $isNew ? InboundResult::Created : InboundResult::Updated;
    }

    private function followOn(OdooScope $scope, SaleOfTheShop $sale, OdooDelivery $delivery, bool $hasJustLeft): void
    {
        if (in_array($delivery->state, ['assigned', 'done'], true)) {
            $this->aside->clear(scope: $scope, subject: $sale->subject(), reason: 'not_all_reserved');
        }
        $owner = $this->owners->ofShipping($sale->productIds());
        if ($owner === KeptBy::Odoo) {
            $this->nameTheParcels(sale: $sale);
        }
        if (!$hasJustLeft) {
            return;
        }
        $this->outbox->record(new ShopEvent(
            domain: OdooDomain::Fulfilment, name: self::DELIVERED, of: new LocalRef(type: $sale->ref->type, id: $sale->ref->id, version: 'P' . $delivery->remote_id), orderedBy: $sale->subject(),
            storefrontCountry: $sale->country, legalEntityId: $sale->legalEntityId, channel: $sale->channel, facts: ['delivery' => $delivery->id],
        ));
        $reason = match (true) {
            $sale->isCancelled => 'left_there_cancelled_here',
            $owner === KeptBy::Odoo && $sale->orderId !== null && $this->isSentFromHereToo($sale->orderId) => 'sent_from_both_sides',
            default => null,
        };
        if ($reason !== null) {
            $this->aside->put(scope: $scope, subject: 'delivery:' . $delivery->remote_id, reason: $reason, facts: ['number' => $sale->number, 'transfer' => $delivery->number]);
        }
    }

    /** Every parcel of the sale that has a number, on the order. A number that somebody here typed, or a courier of ours gave, is not written over. */
    private function nameTheParcels(SaleOfTheShop $sale): void
    {
        if ($sale->ref->type !== 'order') {
            return;
        }
        $parcels = OdooDelivery::query()->where(['sale_type' => $sale->ref->type, 'sale_id' => (int) $sale->ref->id, 'way' => OdooDelivery::OUT])->whereNotNull('tracking_number')->where('state', '!=', 'cancel')->orderBy('remote_id')->get();
        $numbers = $parcels->pluck('tracking_number')->unique()->implode(', ');
        if ($numbers === '' || mb_strlen($numbers) > self::LONGEST_TRACKING || $numbers === $sale->tracking) {
            return;
        }
        $isOfOdoo = $sale->tracking === null || $parcels->pluck('tracking_number')->intersect(explode(', ', $sale->tracking))->isNotEmpty();
        if ($isOfOdoo) {
            // Past the model and its observers: nobody is told of it, the customer neither.
            DB::table('orders')->where('id', $sale->ref->id)->update(['third_party_delivery_tracking_id' => $numbers, 'delivery_service_name' => $parcels->last()->carrier]);
        }
    }

    private function isSentFromHereToo(int $orderId): bool
    {
        return DB::table('provider_fulfillments')->where('order_id', $orderId)->whereNotIn('status', ['cancelled', 'failed', 'dry_run', 'returned'])->exists();
    }

    private function saleOf(OdooScope $scope, RemoteRecord $record): ?LocalRef
    {
        $remoteId = RemoteValue::id($record->values['sale_id']);
        $remote = $remoteId === null ? null : new RemoteRef(model: Refs::SALE, id: $remoteId);

        return $remote === null ? null : $this->links->localOf($scope, $remote, 'order') ?? $this->links->localOf($scope, $remote, 'channel_order');
    }

    private function standing(OdooScope $scope, RemoteRecord $record): OdooDelivery
    {
        return OdooDelivery::query()->firstOrNew(['scope_id' => $scope->id, 'remote_id' => $record->ref->id]);
    }

    private static function momentOf(mixed $moment): CarbonImmutable
    {
        return is_string($moment) ? CarbonImmutable::parse($moment, 'UTC')->setTimezone(config('app.timezone')) : CarbonImmutable::now();
    }
}
