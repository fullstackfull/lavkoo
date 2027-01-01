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
        $ofGroups = $held = null;
        $taxes = [];
        foreach ($sale->lines as $line) {
            $own = $line->taxes === null ? null : $this->tied($scope, $line->taxes);
            if ($own !== null) {
                $taxes[] = $own;
                continue;
            }
            if ($ofGroups === null) {
                ['held' => $held, 'lines' => $decided] = $this->decided->of($scope, $sale->ref->type, $sale->ref->id);
                $ofGroups = $held === null ? self::byGroup($sale, $decided) : [];
            }
            $taxes[] = ($line->kind === SaleLine::SHIPPING ? $ofGroups[SaleLine::SHIPPING] ?? null : $ofGroups[self::group($line)] ?? null) ?? $this->otherwise($scope, $line, $held);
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
     * A discount of ours stands over all the goods that were taxed alike, so it carries what those goods carry.
     *
     * @param array<string, array{tax_ids: list<int>}> $decided
     * @return array<string, list<int>|null>
     */
    private static function byGroup(SaleOfTheShop $sale, array $decided): array
    {
        $groups = isset($decided[OrderTaxes::SHIPPING_LINE]) ? [SaleLine::SHIPPING => $decided[OrderTaxes::SHIPPING_LINE]['tax_ids']] : [];
        foreach ($sale->lines as $line) {
            if ($line->kind !== SaleLine::GOODS) {
                continue;
            }
            $group = self::group($line);
            $taxes = $decided[$line->of]['tax_ids'] ?? null;
            $groups[$group] = !array_key_exists($group, $groups) || $groups[$group] === $taxes ? $taxes : null;
        }

        return $groups;
    }

    private static function group(SaleLine $line): string
    {
        return (string) json_encode($line->taxes);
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
