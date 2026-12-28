<?php

namespace App\Services\OperationalCosts\Reports;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;

/** The names of the products a report mentions, read in one query. A product that no longer exists simply has no name here; the caller shows its id. */
class ProductNames
{
    public function __construct(private readonly StaffCountryScope $scope)
    {
    }

    /**
     * The names one employee may read: an entry or an invoice carries no market and may mention goods of any, so for an employee of some countries the goods of the others
     * keep their number and have no name here. It asks the scope itself, because those pages do not bind it to the request.
     *
     * @param iterable<int|string|null> $productIds
     * @return array<int, string> name by product id
     */
    public function readBy(?Admin $admin, iterable $productIds): array
    {
        $names = $this->lookup($productIds);
        $countries = $names === [] ? null : $this->scope->countriesOf(admin: $admin);
        if ($countries === null) {
            return $names;
        }

        return array_intersect_key($names, DB::table('products')->whereIn('id', array_keys($names))->whereIn(StorefrontCatalog::COLUMN, $countries)->pluck('id', 'id')->all());
    }

    /**
     * @param iterable<int|string|null> $productIds
     * @return array<int, string> name by product id
     */
    public function lookup(iterable $productIds): array
    {
        $ids = [];
        foreach ($productIds as $productId) {
            if (is_numeric($productId)) {
                $ids[(int) $productId] = (int) $productId;
            }
        }
        if ($ids === []) {
            return [];
        }

        return DB::table('products')->whereIn('id', array_values($ids))->pluck('name', 'id')->map(static fn ($name): string => (string) $name)->all();
    }
}
