<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Models\Currency;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontResolver;

/** Reads a sale that began in Odoo, line by line, and refuses by name whatever this shop would have to guess. */
class ReadsOrdersOfOdoo
{
    public function __construct(
        private readonly ReadsOdoo $odoo,
        private readonly LinkBook $links,
        private readonly SalePolicy $policy,
        private readonly StockPlaces $places,
        private readonly OrderStorefrontSnapshot $orders,
    ) {
    }

    /** @throws SaleInDoubt */
    public function read(OdooScope $scope, RemoteRecord $sale): OrderThatBeganInOdoo
    {
        $partner = RemoteValue::id($sale->values['partner_id']);
        $customer = $partner === null ? null : $this->links->localOf($scope, new RemoteRef(model: Refs::PARTNER, id: $partner), 'customer');
        if ($customer === null) {
            throw new SaleInDoubt('customer_not_tied');
        }
        if ($scope->storefrontCountry === '') {
            throw new SaleInDoubt('no_market_named');
        }
        $ofTheMarket = $this->orders->currencyToBeRecorded(country: $scope->storefrontCountry);
        // Where an order records no market it is read as one of the default storefront.
        if ($ofTheMarket === null && $scope->storefrontCountry !== StorefrontResolver::fromConfig()->defaultCountry()) {
            throw new SaleInDoubt('market_not_recorded');
        }
        $ours = $ofTheMarket ?? Currency::find(getWebConfig(name: 'system_default_currency'))?->code;
        if ($ours === null || RemoteValue::name($sale->values['currency_id']) !== $ours) {
            throw new SaleInDoubt('currency_differs');
        }

        $lines = [];
        [$discount, $shipping, $tax] = [Money::zero(), Money::zero(), Money::zero()];
        foreach ($this->odoo->all($scope, Refs::SALE_LINE, [['order_id', '=', $sale->ref->id], ['display_type', '=', false]], ['product_id', 'product_uom_qty', 'price_subtotal', 'price_tax', $this->unitField($scope)]) as $line) {
            $remote = (int) RemoteValue::id($line->values['product_id']);
            $net = Money::of($line->values['price_subtotal']);
            $tax = $tax->plus($line->values['price_tax']);
            if ($remote === $this->policy->number($scope, SalePolicy::SHIPPING_PRODUCT)) {
                $shipping = $shipping->plus($net);
            } elseif ($remote === $this->policy->number($scope, SalePolicy::DISCOUNT_PRODUCT)) {
                $discount = $discount->minus($net);
            } else {
                $lines[] = $this->goods(scope: $scope, line: $line, remote: $remote, net: $net);
            }
        }
        $total = Money::of($sale->values['amount_total']);
        $sum = Money::sum(array_map(static fn (array $line): Money => $line['price']->times($line['units']), $lines))->minus($discount)->plus($shipping)->plus($tax);
        if ($lines === []) {
            throw new SaleInDoubt('no_goods');
        }
        if (!$sum->round(3)->equals($total->round(3))) {
            throw new SaleInDoubt('total_differs');
        }
        $address = RemoteValue::id($sale->values['partner_shipping_id']);
        $address = $address === null ? null : $this->links->localOf($scope, new RemoteRef(model: Refs::PARTNER, id: $address), 'customer_address');

        return new OrderThatBeganInOdoo(
            number: (string) RemoteValue::text($sale->values['name']), customerId: (int) $customer->id, addressId: $address === null ? null : (int) $address->id, country: $scope->storefrontCountry, currency: $ours,
            lines: $lines, discount: $discount, shipping: $shipping, tax: $tax, total: $total,
        );
    }

    /** @return array{there: int, product: int, variant: string, units: int, price: Money, tax: Money} */
    private function goods(OdooScope $scope, RemoteRecord $line, int $remote, Money $net): array
    {
        $product = $this->links->localOf($scope, new RemoteRef(model: Refs::PRODUCT, id: $remote), 'product');
        $units = Money::of($line->values['product_uom_qty']);
        $ownUnit = fn (): ?int => RemoteValue::id($this->odoo->one($scope, new RemoteRef(model: Refs::PRODUCT, id: $remote), ['uom_id'])?->values['uom_id'] ?? null);
        $reason = match (true) {
            $product === null => 'product_not_tied',
            !$units->isPositive(), !$units->equals((int) $units->toFloat()), $ownUnit() !== RemoteValue::id($line->values[$this->unitField($scope)]) => 'not_whole_units',
            // Only there are the units Odoo reserved for it known to be off what we sell.
            $this->places->feeding((int) $product->id)?->scope_id !== $scope->id => 'not_on_a_shelf_of_odoo',
            default => null,
        };
        if ($reason !== null) {
            throw new SaleInDoubt($reason);
        }

        return ['there' => $line->ref->id, 'product' => (int) $product->id, 'variant' => $product->line, 'units' => (int) $units->toFloat(), 'price' => $net->dividedBy($units), 'tax' => Money::of($line->values['price_tax'])];
    }

    private function unitField(OdooScope $scope): string
    {
        return $this->odoo->has($scope, Refs::SALE_LINE, ['product_uom_id']) ? 'product_uom_id' : 'product_uom';
    }
}
