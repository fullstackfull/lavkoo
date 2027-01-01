<?php

namespace App\Services\Odoo\StockAndOrders\Panel;

use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use Illuminate\Support\Facades\Cache;

/** The places, operations and price lists of a company in Odoo by name, for a person to choose from. They are read when that person asks, and no page waits for them. */
class NamesInOdoo
{
    private const KEPT_FOR_DAYS = 30;

    private const LISTS = [
        'locations' => ['stock.location', [['usage', '=', 'internal']], 'complete_name'],
        'customer_locations' => ['stock.location', [['usage', '=', 'customer']], 'complete_name'],
        'deliveries' => ['stock.picking.type', [['code', '=', 'outgoing']], 'name'],
        'receipts' => ['stock.picking.type', [['code', '=', 'incoming']], 'name'],
        'warehouses' => ['stock.warehouse', [], 'name'],
        'price_lists' => ['product.pricelist', [], 'name'],
        'teams' => ['crm.team', [], 'name'],
        'services' => [Refs::PRODUCT, [['type', '=', 'service']], 'display_name'],
    ];

    public function __construct(private readonly ReadsOdoo $odoo)
    {
    }

    public function read(OdooScope $scope): void
    {
        $lists = [];
        foreach (self::LISTS as $list => [$model, $where, $name]) {
            $lists[$list] = [];
            if (!$this->odoo->has($scope, $model, [$name])) {
                continue;
            }
            foreach ($this->odoo->all($scope, $model, $where, [$name]) as $record) {
                $lists[$list][$record->ref->id] = (string) RemoteValue::text($record->values[$name]);
            }
        }
        Cache::put(self::key($scope), $lists, now()->addDays(self::KEPT_FOR_DAYS));
    }

    /** @return array<string, array<int, string>> by list, then by number; empty until somebody asked */
    public function of(?OdooScope $scope): array
    {
        return ($scope === null ? null : Cache::get(self::key($scope))) ?? array_fill_keys(array_keys(self::LISTS), []);
    }

    private static function key(OdooScope $scope): string
    {
        return 'odoo_names_' . $scope->id;
    }
}
