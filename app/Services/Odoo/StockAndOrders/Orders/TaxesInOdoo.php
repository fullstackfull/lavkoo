<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;

/**
 * Which taxes of Odoo the lines of a sale carry: our own tax where it was tied to one there, else what the tax part decided of the same sale, else what was decided here for a sale
 * without a recorded tax. A line that none of them answers stops the sale.
 */
class TaxesInOdoo
{
    public function __construct(private readonly LinkBook $links, private readonly TaxesOfADocument $decided, private readonly SalePolicy $policy)
    {
    }

    /** @return list<list<int>> by the place of the line in the sale */
    public function of(OdooScope $scope, SaleOfTheShop $sale): array
    {
        $decided = $held = null;
        $taxes = [];
        foreach ($sale->lines as $line) {
            $own = $line->taxes === null ? null : $this->tied($scope, $line->taxes);
            if ($own !== null) {
                $taxes[] = $own;
                continue;
            }
            if ($decided === null) {
                ['held' => $held, 'lines' => $decided] = $this->decided->of($scope, $sale->ref->type, $sale->ref->id);
            }
            $taxes[] = match ($line->kind) {
                SaleLine::GOODS => $decided[$line->key]['tax_ids'] ?? null,
                SaleLine::SHIPPING => $decided[OrderTaxes::SHIPPING_LINE]['tax_ids'] ?? null,
                default => self::ofTheGoodsUnder($line, $sale, $decided),
            } ?? $this->otherwise($scope, $line, $held);
        }

        return $taxes;
    }

    /**
     * @param list<int> $taxes
     * @return list<int>|null null where one of them was never tied
     */
    private function tied(OdooScope $scope, array $taxes): ?array
    {
        $there = array_map(fn (int $taxId): ?int => $this->links->remoteOf($scope, Refs::tax(id: $taxId), Refs::TAX)?->id, $taxes);

        return in_array(null, $there, true) ? null : $there;
    }

    /**
     * A discount of ours stands over all the goods that were taxed alike, so it carries what those goods carry. Where they do not carry the same, there is no one answer for it.
     *
     * @param array<string, array{tax_ids: list<int>}> $decided
     * @return list<int>|null
     */
    private static function ofTheGoodsUnder(SaleLine $discount, SaleOfTheShop $sale, array $decided): ?array
    {
        $goods = array_filter($sale->lines, static fn (SaleLine $line): bool => $line->kind === SaleLine::GOODS && $line->taxes === $discount->taxes);
        $taxes = array_unique(array_map(static fn (SaleLine $line): ?array => $decided[$line->key]['tax_ids'] ?? null, $goods), SORT_REGULAR);

        return count($taxes) === 1 ? reset($taxes) : null;
    }

    /** @return list<int> */
    private function otherwise(OdooScope $scope, SaleLine $line, ?string $held): array
    {
        if ($line->taxes !== null) {
            throw new OdooStoppedHere('tax_not_tied', $held ?? implode(', ', $line->taxes));
        }
        if ($this->policy->is($scope, SalePolicy::UNRECORDED_TAX, SalePolicy::NO_TAX)) {
            return [];
        }

        return [$this->policy->number($scope, SalePolicy::UNRECORDED_TAX) ?? throw new OdooStoppedHere('tax_not_recorded', $held ?? '')];
    }
}
