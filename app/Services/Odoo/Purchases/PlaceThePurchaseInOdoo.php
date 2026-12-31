<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\OperationalCosts\Support\Money;

/** A purchase order for our own shelves, written to Odoo as a request there that nobody has confirmed. The purchase order of a seller of the marketplace is not ours and is never told. */
class PlaceThePurchaseInOdoo implements TellsOdoo
{
    public function __construct(private readonly PlacesInOdoo $places)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Purchasing;
    }

    public function hears(): array
    {
        return [ShopNews::PURCHASE_ORDERED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $order = PurchaseOrder::query()->ownedBy(null)->with('items')->find((int) $event->of->id);
        if ($order === null || in_array($order->status, [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_CANCELED], true)) {
            return;
        }
        if (blank($order->currency)) {
            throw new OdooStoppedHere('currency_unknown');
        }
        $supplier = $this->places->supplier($scope, $order->supplier_id);
        $currency = $this->places->currency($scope, $order->currency);
        $local = new LocalRef(type: 'purchase_order', id: (string) $order->id, version: '1');
        $reference = $this->places->reference($scope, $local);
        $total = Money::sum($order->items->map(static fn (PurchaseOrderItem $item): Money => Money::of($item->unit_cost)->times($item->qty_ordered)));

        yield new PurchaseWrite(
            name: PurchaseWrite::PLACE_ORDER,
            of: $local,
            values: [
                'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'origin' => $reference,
                'picking_type_id' => (int) $this->places->required($scope, OdooDomain::Purchasing, 'receipt_operation_type'),
                'order_line' => $order->items->map(fn (PurchaseOrderItem $item): array => [0, 0, [
                    'product_id' => $this->places->product($scope, $item->product_id), 'product_qty' => (string) $item->qty_ordered, 'price_unit' => (string) Money::of($item->unit_cost),
                ]])->values()->all(),
            ],
            foundBy: [['origin', '=', $reference], ['company_id', '=', $scope->companyId], ['state', '!=', 'cancel']],
            same: ['origin' => $reference, 'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'amount_untaxed' => $total],
        );
    }
}
