<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\GoodsSource;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\SupplyAgreement;
use App\Models\SupplySource;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\WhoseSale;
use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Sales\SaleCostService;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The requests to suppliers to send goods straight to a customer: one for each supplier and sale, sent by one named side.
 *
 * Nothing here touches stock. A request is no purchase order of the warehouse, no unit of it is ever "on its way" to us, and its delivery is a row of `direct_deliveries` with
 * its cost, not a movement of stock and not a cost layer.
 */
class DirectOrders
{
    public function __construct(
        private readonly WhoseSale $whose,
        private readonly SourcesOfLines $sources,
        private readonly SupplierClaims $claims,
        private readonly SaleCostService $costs,
        private readonly ShopNews $news,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Makes the request to every supplier of a sale that was not asked yet. Asked ten times, or by two people at once, it makes each one once.
     *
     * @param array<string, string|null> $unitCosts what the supplier says a unit costs, by `type:id` of the line; a line without one has an unknown cost, not a cost of nothing
     * @return Collection<int, DirectOrder> the requests of the sale
     */
    public function prepare(SaleDocument $sale, ?int $adminId, array $unitCosts = [], ?string $currency = null): Collection
    {
        if ($sale->isCancelled()) {
            throw new SupplyRefusal('sale_was_cancelled');
        }
        $lines = collect($sale->lines)->keyBy(static fn (SaleLine $line): string => $line->targetType . ':' . $line->targetId);
        $sources = $this->sources->of(sale: $sale)->filter(static fn (SupplySource $source): bool => $source->source === GoodsSource::SupplierDirect->value)
            ->intersectByKeys($lines)->filter(static fn (SupplySource $source, string $key): bool => $lines[$key]->quantity > 0);

        foreach ($sources->groupBy('supplier_id', preserveKeys: true) as $ofOneSupplier) {
            $this->make($sale, $ofOneSupplier, $lines, $adminId, $unitCosts, $currency);
        }
        if ($sources->isNotEmpty()) {
            $this->costs->refresh(document: $sale);
        }

        return $this->of($sale);
    }

    /** @return Collection<int, DirectOrder> */
    public function of(SaleDocument $sale): Collection
    {
        return DirectOrder::query()->where('sale_type', $sale->subjectType)->where('sale_id', $sale->subjectId)->with(['lines', 'supplier'])->orderBy('id')->get();
    }

    /** The shop has asked the supplier. Only the side the agreement names does this: a request Odoo sends is not sent from here as well. */
    public function sent(DirectOrder $order, ?string $supplierNumber, ?int $adminId): DirectOrder
    {
        return $this->change($order, function (DirectOrder $held) use ($supplierNumber, $adminId): void {
            if ($held->request_sent_by !== 'shop') {
                throw new SupplyRefusal('odoo_sends_this');
            }
            if ($held->sent_at !== null) {
                return;
            }
            $this->mustBe($held, DirectOrderState::Draft);
            $held->forceFill(['state' => DirectOrderState::Sent->value, 'sent_at' => now(), 'supplier_order_number' => $supplierNumber ?: $held->supplier_order_number]);
            $this->note($held, 'request_sent', $adminId);
        });
    }

    /** Odoo says that the document it sent stands confirmed there. */
    public function sentByOdoo(DirectOrder $order, ?string $supplierNumber): DirectOrder
    {
        return $this->change($order, function (DirectOrder $held) use ($supplierNumber): void {
            if ($held->request_sent_by !== 'odoo' || $held->state !== DirectOrderState::WaitsForOdoo->value) {
                return;
            }
            $held->forceFill(['state' => DirectOrderState::Sent->value, 'sent_at' => now(), 'supplier_order_number' => $supplierNumber ?: $held->supplier_order_number]);
            $this->note($held, 'request_sent_by_odoo', null);
        });
    }

    public function accepted(DirectOrder $order, string $supplierNumber, ?int $adminId): DirectOrder
    {
        if (trim($supplierNumber) === '') {
            throw new SupplyRefusal('supplier_number_missing');
        }

        return $this->change($order, function (DirectOrder $held) use ($supplierNumber, $adminId): void {
            if ($held->accepted_at !== null && $held->supplier_order_number === trim($supplierNumber)) {
                return;
            }
            $this->mustBe($held, DirectOrderState::Sent, DirectOrderState::Accepted, DirectOrderState::Shipped, DirectOrderState::Delivered);
            $held->forceFill([
                'state' => $held->state === DirectOrderState::Sent->value ? DirectOrderState::Accepted->value : $held->state,
                'accepted_at' => $held->accepted_at ?? now(), 'supplier_order_number' => trim($supplierNumber),
            ]);
            $this->note($held, 'request_accepted', $adminId);
        });
    }

    /** What the supplier says a unit costs, before their bill comes. A cost that a bill already said is not changed by it. */
    public function costSaid(DirectOrderLine $line, string $unitCost, ?int $adminId): DirectOrderLine
    {
        $cost = Money::of($unitCost);
        if ($cost->isNegative()) {
            throw new SupplyRefusal('figure_negative');
        }
        $before = $line->unit_cost;
        $line->forceFill(['unit_cost' => $cost->toStorage()])->save();
        $this->audit->record(action: 'direct_supply.cost_said', subject: $line, before: ['unit_cost' => $before], after: ['unit_cost' => $line->unit_cost], context: ['by' => $adminId]);
        $this->refreshCosts($line->directOrder);

        return $line;
    }

    /**
     * Calls units off. Before the supplier was asked it is ours to do; after that it is done only when the supplier agreed, and until then what they are owed stands.
     *
     * @param array<int, string> $quantities by line of the request; an empty list means all that is left
     */
    public function callOff(DirectOrder $order, array $quantities, string $why, bool $supplierAgreed, ?int $adminId): DirectOrder
    {
        if (trim($why) === '') {
            throw new SupplyRefusal('reason_missing');
        }

        return $this->change($order, function (DirectOrder $held) use ($quantities, $why, $supplierAgreed, $adminId): void {
            if ($held->state === DirectOrderState::CalledOff->value) {
                return;
            }
            if (!DirectOrderState::from($held->state)->isBeforeTheRequest() && !$supplierAgreed) {
                throw new SupplyRefusal('supplier_did_not_agree');
            }
            $left = Money::zero();
            foreach ($held->lines()->lockForUpdate()->get() as $line) {
                $open = Money::of($line->quantity)->minus($line->quantity_called_off);
                $off = $quantities === [] ? $open->minus(DirectDeliveries::unitsOf($line, DirectDeliveries::SHIPPED)) : Money::of($quantities[$line->id] ?? 0);
                if ($off->isNegative() || $off->compareTo($open->minus(DirectDeliveries::unitsOf($line, DirectDeliveries::SHIPPED))) > 0) {
                    throw new SupplyRefusal('more_than_is_open');
                }
                if ($off->isPositive()) {
                    $line->forceFill(['quantity_called_off' => Money::of($line->quantity_called_off)->plus($off)->toStorage()])->save();
                    $this->claims->forWhatWasBilledAndCalledOff(line: $line, adminId: $adminId);
                }
                $left = $left->plus($open)->minus($off);
            }
            if ($left->isZero()) {
                $held->forceFill(['state' => DirectOrderState::CalledOff->value, 'once_key' => null, 'called_off_at' => now(), 'called_off_why' => $why]);
            }
            $this->note($held, 'request_called_off', $adminId, ['why' => $why]);
            $this->tell($held, ShopNews::REQUEST_CALLED_OFF);
        });
    }

    public function refreshCosts(DirectOrder $order): void
    {
        $sale = $this->whose->read(saleType: $order->sale_type, saleId: $order->sale_id);
        if ($sale !== null) {
            $this->costs->refresh(document: $sale);
        }
    }

    /**
     * @param Collection<string, SupplySource> $sources
     * @param Collection<string, SaleLine> $lines
     * @param array<string, string|null> $unitCosts
     */
    private function make(SaleDocument $sale, Collection $sources, Collection $lines, ?int $adminId, array $unitCosts, ?string $currency): void
    {
        $agreement = SupplyAgreement::query()->findOrFail($sources->first()->agreement_id);
        $whose = $this->whose->of(sale: $sale);
        $onceKey = OnceKey::of('direct-order', $agreement->supplier_id, $sale->subjectType, $sale->subjectId);

        DB::transaction(function () use ($sale, $sources, $lines, $adminId, $unitCosts, $currency, $agreement, $whose, $onceKey): void {
            // The unique key lets one of two people make it; the other one reads what was made.
            $isNew = DB::table('direct_orders')->insertOrIgnore([
                'reference' => 'DS-' . strtoupper(substr($onceKey, 0, 6)) . '-' . $sale->subjectId . '-' . $agreement->supplier_id . '-' . (DirectOrder::query()->where('sale_type', $sale->subjectType)->where('sale_id', $sale->subjectId)->where('supplier_id', $agreement->supplier_id)->count() + 1),
                'once_key' => $onceKey,
                'supplier_id' => $agreement->supplier_id,
                'agreement_id' => $agreement->id,
                'role' => $agreement->role,
                'sale_type' => $sale->subjectType,
                'sale_id' => $sale->subjectId,
                'order_id' => $sale->orderId,
                'external_order_mapping_id' => $sale->mappingId,
                'sales_channel' => $sale->salesChannel,
                'account_id' => $sale->accountId,
                'storefront_country' => $whose['country'],
                'legal_entity_id' => $whose['company'],
                'currency' => strtoupper($currency ?? $sale->currency),
                'request_sent_by' => $agreement->request_sent_by,
                'state' => ($agreement->request_sent_by === 'odoo' ? DirectOrderState::WaitsForOdoo : DirectOrderState::Draft)->value,
                'created_by' => $adminId,
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;
            $order = DirectOrder::query()->where('once_key', $onceKey)->lockForUpdate()->firstOrFail();
            // Read under the lock: a plain read here still sees the moment before the other person made them.
            $known = $order->lines()->lockForUpdate()->get()->keyBy(static fn (DirectOrderLine $line): string => $line->line_type . ':' . $line->line_id);
            $missing = $sources->diffKeys($known);
            if ($missing->isEmpty()) {
                return;
            }
            if (!DirectOrderState::from($order->state)->isBeforeTheRequest()) {
                throw new SupplyRefusal('supplier_was_asked');
            }
            foreach ($missing as $key => $source) {
                $order->lines()->create([
                    'supply_source_id' => $source->id,
                    'line_type' => $source->line_type,
                    'line_id' => $source->line_id,
                    'product_id' => $lines[$key]->productId,
                    'sku' => $lines[$key]->sku,
                    'quantity' => Money::of($lines[$key]->quantity)->toStorage(),
                    'unit_cost' => Money::ofNullable($unitCosts[$key] ?? null)?->toStorage(),
                    'currency' => $order->currency,
                ]);
            }
            if (!$isNew) {
                $order->increment('version');
            }
            $this->note($order, 'request_prepared', $adminId);
            $this->tell($order, ShopNews::REQUEST_READY);
        }, attempts: 3);
    }

    /** @param callable(DirectOrder): void $work */
    private function change(DirectOrder $order, callable $work): DirectOrder
    {
        $held = DB::transaction(static function () use ($order, $work): DirectOrder {
            $held = DirectOrder::query()->lockForUpdate()->findOrFail($order->id);
            $work($held);
            $held->save();

            return $held;
        }, attempts: 3);
        $this->refreshCosts($held);

        return $held;
    }

    private function mustBe(DirectOrder $order, DirectOrderState ...$states): void
    {
        if (!in_array(DirectOrderState::from($order->state), $states, true)) {
            throw new SupplyRefusal('not_at_this_stage');
        }
    }

    private function tell(DirectOrder $order, string $name): void
    {
        $this->news->tell(
            domain: OdooDomain::Dropship,
            name: $name,
            of: new LocalRef(type: 'direct_order', id: (string) $order->id, version: (string) $order->version . ($name === ShopNews::REQUEST_CALLED_OFF ? ':off:' . $order->lines()->sum('quantity_called_off') : '')),
            orderedBy: 'direct_order:' . $order->id,
            country: $order->storefront_country,
            company: $order->legal_entity_id,
            channel: $order->sales_channel,
        );
    }

    /** @param array<string, mixed> $with */
    private function note(DirectOrder $order, string $what, ?int $adminId, array $with = []): void
    {
        $this->audit->record(action: 'direct_supply.' . $what, subject: $order, context: ['direct_order_id' => $order->id, 'by' => $adminId] + $with);
    }
}
