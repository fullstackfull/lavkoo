<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Carbon\CarbonImmutable;

/** Puts a sale into the fields of a `sale.order`. What is not tied, or not decided, stops it by its name: nothing is left out of a sale in silence. */
class WordsOfASale
{
    public function __construct(
        private readonly LinkBook $links,
        private readonly NamesReferences $references,
        private readonly ReadsOdoo $odoo,
        private readonly SalePolicy $policy,
    ) {
    }

    public function referenceOf(OdooScope $scope, SaleOfTheShop $sale): string
    {
        return $this->references->referenceOf($scope, $sale->ref);
    }

    /** @return array<string, mixed> */
    public function head(OdooScope $scope, SaleOfTheShop $sale): array
    {
        $address = $sale->addressId === null ? null : $this->links->remoteOf($scope, Refs::address(id: $sale->addressId), Refs::PARTNER)?->id;

        return array_filter([
            'company_id' => $scope->companyId,
            'partner_id' => $this->partnerOf($scope, $sale),
            'partner_shipping_id' => $address,
            'client_order_ref' => $this->referenceOf($scope, $sale),
            'origin' => SaleInOdoo::originOf($sale),
            'date_order' => $sale->placedAt === null ? null : CarbonImmutable::parse($sale->placedAt)->utc()->format('Y-m-d H:i:s'),
            'pricelist_id' => $this->policy->number($scope, SalePolicy::PRICE_LIST),
            'warehouse_id' => $this->policy->number($scope, SalePolicy::WAREHOUSE),
            'team_id' => $this->policy->number($scope, SalePolicy::TEAM),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @return list<array{0: int, 1: int, 2: array<string, mixed>}> */
    public function lines(OdooScope $scope, SaleOfTheShop $sale): array
    {
        $taxField = $this->odoo->has($scope, Refs::SALE_LINE, ['tax_ids']) ? 'tax_ids' : 'tax_id';

        return array_map(fn (SaleLine $line): array => [0, 0, [
            'product_id' => $this->productOf($scope, $line),
            'product_uom_qty' => $line->quantity,
            'price_unit' => (string) $line->unitPrice,
            // A price list of Odoo would take its own discount off our price.
            'discount' => 0,
            $taxField => [[6, 0, $this->taxesOf($scope, $line)]],
        ]], $sale->lines);
    }

    private function partnerOf(OdooScope $scope, SaleOfTheShop $sale): int
    {
        if ($sale->customerId !== null) {
            return $this->tied($scope, Refs::customer(id: $sale->customerId), Refs::PARTNER, 'customer_not_tied');
        }

        return $this->policy->number($scope, $sale->kind === SaleOfTheShop::OF_A_MARKETPLACE ? SalePolicy::MARKETPLACE_CUSTOMER : SalePolicy::GUEST) ?? throw new OdooStoppedHere('no_partner_decided');
    }

    private function productOf(OdooScope $scope, SaleLine $line): int
    {
        return match ($line->kind) {
            SaleLine::DISCOUNT => $this->policy->number($scope, SalePolicy::DISCOUNT_PRODUCT) ?? throw new OdooStoppedHere('no_discount_product_decided'),
            SaleLine::SHIPPING => $this->policy->number($scope, SalePolicy::SHIPPING_PRODUCT) ?? throw new OdooStoppedHere('no_shipping_product_decided'),
            default => $line->productId === null
                ? throw new OdooStoppedHere('line_without_a_product')
                : $this->tied($scope, Refs::product(id: $line->productId, variant: $line->variant), Refs::PRODUCT, 'product_not_tied'),
        };
    }

    /** @return list<int> */
    private function taxesOf(OdooScope $scope, SaleLine $line): array
    {
        if ($line->taxes !== null) {
            return array_map(fn (int $taxId): int => $this->tied($scope, Refs::tax(id: $taxId), Refs::TAX, 'tax_not_tied'), $line->taxes);
        }
        if ($this->policy->is($scope, SalePolicy::UNRECORDED_TAX, SalePolicy::NO_TAX)) {
            return [];
        }

        return [$this->policy->number($scope, SalePolicy::UNRECORDED_TAX) ?? throw new OdooStoppedHere('tax_not_recorded')];
    }

    private function tied(OdooScope $scope, LocalRef $local, string $model, string $otherwise): int
    {
        return $this->links->remoteOf($scope, $local, $model)?->id ?? throw new OdooStoppedHere($otherwise, $local->type . ' ' . $local->id);
    }
}
