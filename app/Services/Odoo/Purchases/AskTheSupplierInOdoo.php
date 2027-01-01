<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\SupplyRole;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Support\Money;

/**
 * The request to a supplier in Odoo: the purchase order that Odoo's own rule for goods sent straight to the customer made from the sale, and only where none is made there, one of ours.
 *
 * The rule may write the lines of several sales to one order for the same supplier, so what is tied is the line; the whole order is confirmed or cancelled from here only where
 * nothing of another sale stands in it.
 */
class AskTheSupplierInOdoo implements TellsOdoo
{
    /** Who makes the document over there, by the setting `purchase_order_made_by` of the domain. */
    private const BY_THE_RULE = 'odoo_rule';
    private const BY_US = 'shop';

    public function __construct(
        private readonly PlacesInOdoo $places,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Dropship;
    }

    public function hears(): array
    {
        return [ShopNews::REQUEST_READY, ShopNews::REQUEST_CALLED_OFF];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $order = DirectOrder::query()->with('lines')->find((int) $event->of->id);
        // What the shop only mediates is bought by the customer, not by us: there is nothing of it to write to our books as a purchase.
        if ($order === null || $order->role !== SupplyRole::BuysAndSells->value) {
            return;
        }
        if ($event->name === ShopNews::REQUEST_CALLED_OFF) {
            yield from $this->cancel($scope, $order);

            return;
        }
        if ($order->state === DirectOrderState::CalledOff->value) {
            return;
        }

        $document = $this->documentOf($scope, $order);
        if ($document === null) {
            yield $this->create($scope, $order);
            $document = $this->documentOf($scope, $order) ?? throw new OdooStoppedHere('request_not_found_after_it_was_made');
        }
        if ($this->places->isSet($scope, OdooDomain::Dropship, 'confirm_requests')) {
            if (!$this->isOnlyOurs($scope, $order, $document)) {
                throw new OdooStoppedHere('request_holds_another_sale');
            }
            yield PurchaseWrite::toTheDocument(name: PurchaseWrite::CONFIRM_REQUEST, of: $this->ref($order), on: $this->places->document($scope, $document), leaves: 'purchase');
        }
    }

    /** The purchase order the lines stand on, tied line by line as it is found. */
    private function documentOf(OdooScope $scope, DirectOrder $order): ?RemoteRef
    {
        $documents = [];
        foreach ($order->lines as $line) {
            $remote = $this->places->purchaseLine($scope, $order->id, $line->id);
            $found = $remote !== null
                ? $this->odoo->one($scope, $remote, ['order_id'])
                : $this->madeThereFor($scope, $order, $line);
            if ($found === null) {
                continue;
            }
            if ($remote === null) {
                $this->links->tie($scope, $this->ref($order, $line), $found->ref, ['quantity' => $line->quantity, 'unit_cost' => $line->unit_cost]);
            }
            $documents[(int) RemoteValue::id($found->values['order_id'] ?? null)] = true;
        }
        if ($documents === []) {
            return null;
        }
        if (count($documents) > 1) {
            throw new OdooStoppedHere('request_stands_on_two_documents');
        }

        return new RemoteRef(model: 'purchase.order', id: array_key_first($documents));
    }

    private function madeThereFor(OdooScope $scope, DirectOrder $order, DirectOrderLine $line): ?RemoteRecord
    {
        $supplier = $this->places->supplier($scope, $order->supplier_id);
        $soldAs = $this->links->remoteOf($scope, $this->saleRef($order, (string) $line->line_id), 'sale.order.line');
        if ($soldAs !== null && $this->odoo->has($scope, 'purchase.order.line', ['sale_line_id'])) {
            $asked = $this->standing($scope, $supplier, [['sale_line_id', '=', $soldAs->id]]);
            if ($asked !== null) {
                return $asked;
            }
        }

        // One of ours, from an attempt whose answer never came: its reference and its article say which line it is.
        $ours = [];
        foreach ($this->odoo->all($scope, 'purchase.order', [['origin', '=', $this->places->reference($scope, $this->ref($order))], ['company_id', '=', $scope->companyId], ['state', '!=', 'cancel']], ['origin']) as $document) {
            $ours[] = $document->ref->id;
        }

        return $ours === [] ? null : $this->standing($scope, $supplier, [['order_id', 'in', $ours], ['product_id', '=', $this->places->product($scope, $line->product_id)]]);
    }

    /** The one line that meets it on an order to this supplier that was not cancelled. More than one means that the supplier is asked twice over there, which a person looks at. */
    private function standing(OdooScope $scope, int $supplier, array $where): ?RemoteRecord
    {
        $found = [];
        foreach ($this->odoo->all($scope, 'purchase.order.line', $where, ['order_id', 'product_qty']) as $line) {
            $document = new RemoteRef(model: 'purchase.order', id: (int) RemoteValue::id($line->values['order_id'] ?? null));
            $values = $this->odoo->one($scope, $document, ['partner_id', 'state'])?->values ?? [];
            if (RemoteValue::id($values['partner_id'] ?? null) === $supplier && RemoteValue::text($values['state'] ?? null) !== 'cancel') {
                $found[] = $line;
            }
        }

        return count($found) > 1 ? throw new OdooStoppedHere('supplier_asked_twice_there') : ($found[0] ?? null);
    }

    private function create(OdooScope $scope, DirectOrder $order): PurchaseWrite
    {
        $madeBy = $this->places->required($scope, OdooDomain::Dropship, 'purchase_order_made_by');
        if ($madeBy !== self::BY_US) {
            throw new OdooStoppedHere($madeBy === self::BY_THE_RULE ? 'waits_for_the_rule_of_odoo' : 'purchase_order_made_by_not_set');
        }
        $sale = $this->links->remoteOf($scope, $this->saleRef($order), 'sale.order') ?? throw new OdooStoppedHere('sale_not_there_yet');
        $sendTo = RemoteValue::id($this->odoo->one($scope, $sale, ['partner_shipping_id'])?->values['partner_shipping_id'] ?? null) ?? throw new OdooStoppedHere('customer_address_not_there');
        $supplier = $this->places->supplier($scope, $order->supplier_id);
        $currency = $this->places->currency($scope, $order->currency);
        $reference = $this->places->reference($scope, $this->ref($order));
        $lines = [];
        $total = Money::zero();
        foreach ($order->lines as $line) {
            $units = Money::of($line->quantity)->minus($line->quantity_called_off);
            if (!$units->isPositive()) {
                continue;
            }
            $cost = $line->unit_cost ?? throw new OdooStoppedHere('supplier_cost_unknown');
            // Without the line of the sale the goods would go out for nobody's order, and the one that the rule of Odoo made for it could not be found.
            $soldAs = $this->links->remoteOf($scope, $this->saleRef($order, (string) $line->line_id), 'sale.order.line') ?? throw new OdooStoppedHere('sale_line_not_there_yet');
            $lines[] = [0, 0, ['product_id' => $this->places->product($scope, $line->product_id), 'product_qty' => (string) $units, 'price_unit' => (string) Money::of($cost), 'sale_line_id' => $soldAs->id]];
            $total = $total->plus($units->times($cost));
        }

        return new PurchaseWrite(
            name: PurchaseWrite::ASK_SUPPLIER,
            of: $this->ref($order),
            values: array_filter([
                'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'picking_type_id' => $this->places->dropshipOperation($scope), 'dest_address_id' => $sendTo,
                'origin' => $reference, 'partner_ref' => $order->supplier_order_number, 'order_line' => $lines,
            ], static fn (mixed $value): bool => $value !== null),
            foundBy: [['origin', '=', $reference], ['company_id', '=', $scope->companyId], ['state', '!=', 'cancel']],
            same: ['origin' => $reference, 'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'amount_untaxed' => $total],
        );
    }

    /** @return iterable<PurchaseWrite> */
    private function cancel(OdooScope $scope, DirectOrder $order): iterable
    {
        $remote = $order->lines->map(fn (DirectOrderLine $line): ?RemoteRef => $this->places->purchaseLine($scope, $order->id, $line->id))->filter()->first();
        if ($remote === null) {
            return;
        }
        $document = new RemoteRef(model: 'purchase.order', id: (int) RemoteValue::id($this->odoo->one($scope, $remote, ['order_id'])?->values['order_id'] ?? null));
        // Fewer units than were asked for, or an order that other sales share, is changed there by a person: cancelling it whole would take away what is still wanted.
        if ($order->state !== DirectOrderState::CalledOff->value || !$this->isOnlyOurs($scope, $order, $document)) {
            throw new OdooStoppedHere('a_person_changes_it_there');
        }
        yield PurchaseWrite::toTheDocument(name: PurchaseWrite::CANCEL_REQUEST, of: $this->ref($order), on: $this->places->document($scope, $document), leaves: 'cancel');
    }

    private function isOnlyOurs(OdooScope $scope, DirectOrder $order, RemoteRef $document): bool
    {
        $ours = $order->lines->map(fn (DirectOrderLine $line): ?int => $this->places->purchaseLine($scope, $order->id, $line->id)?->id)->filter()->all();
        foreach ($this->odoo->all($scope, 'purchase.order.line', [['order_id', '=', $document->id], ['display_type', '=', false]], ['order_id']) as $line) {
            if (!in_array($line->ref->id, $ours, true)) {
                return false;
            }
        }

        return true;
    }

    private function ref(DirectOrder $order, ?DirectOrderLine $line = null): LocalRef
    {
        return new LocalRef(type: 'direct_order', id: (string) $order->id, line: (string) $line?->id, version: (string) $order->version);
    }

    private function saleRef(DirectOrder $order, string $line = ''): LocalRef
    {
        return new LocalRef(type: $order->sale_type === SaleDocument::SUBJECT_CHANNEL_ORDER ? 'channel_order' : 'order', id: (string) $order->sale_id, line: $line);
    }
}
