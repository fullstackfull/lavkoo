<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What stands in each warehouse, for a page that draws them as buildings with shelves: how many units of how many products, for which markets, and how many boxes that
 * is when every box of the page stands for the same number of units. A warehouse has no size of its own in the books, so nothing here says how full one is: only how
 * much it holds beside the others. Read through the model of a shelf balance, which an employee of some countries sees only the own part of.
 */
final readonly class WarehousesAsBuildings
{
    public const BOXES = 18;

    public function __construct(private WarehouseMarkets $markets, private StaffCountryScope $staff)
    {
    }

    /**
     * @param Collection<int, Warehouse> $warehouses
     * @return array{per_box: int, houses: array<int, array{units: int, kinds: int, boxes: int, markets: list<string>}>}
     */
    public function of(Collection $warehouses): array
    {
        $held = Schema::hasTable('warehouse_stock')
            ? WarehouseStock::query()->whereIn('warehouse_id', $warehouses->modelKeys())->where('quantity', '>', 0)
                ->selectRaw('warehouse_id, SUM(quantity) as units, COUNT(*) as kinds')->groupBy('warehouse_id')->get()->keyBy('warehouse_id')
            : collect();
        $perBox = self::roundedUp(units: (int) ceil(max(1, (int) $held->max('units')) / self::BOXES));
        $bound = $this->staff->boundCountries();
        $marketsOfEach = $this->markets->marketsOfEach(warehouseIds: $held->where('units', '!=', 0)->keys()->all());

        return [
            'per_box' => $perBox,
            'houses' => $warehouses->mapWithKeys(function (Warehouse $warehouse) use ($held, $perBox, $bound, $marketsOfEach): array {
                $units = (int) ($held[$warehouse->id]->units ?? 0);
                $markets = $marketsOfEach[$warehouse->id] ?? [];

                return [$warehouse->id => [
                    'units' => $units,
                    'kinds' => (int) ($held[$warehouse->id]->kinds ?? 0),
                    'boxes' => (int) ceil($units / $perBox),
                    'markets' => $bound === null ? $markets : array_values(array_intersect($markets, $bound)),
                ]];
            })->all(),
        ];
    }

    /**
     * The products of the platform's own shop with the most units that stand in no warehouse yet.
     *
     * @return list<array{id: int, name: string, code: string, picture: string, stock: int, market: string, left: int}>
     */
    public function waitingForAPlace(int $most): array
    {
        if (!Schema::hasTable('warehouse_stock') || !Schema::hasTable('products')) {
            return [];
        }
        $placed = WarehouseStock::query()->selectRaw('product_id, SUM(quantity) as placed')->groupBy('product_id');

        return Product::query()->select('products.*')->selectRaw('products.current_stock - COALESCE(shelves.placed, 0) as left_over')
            ->leftJoinSub($placed, 'shelves', 'shelves.product_id', '=', 'products.id')
            ->where('products.added_by', 'admin')->where('products.product_type', 'physical')
            ->whereRaw('products.current_stock > COALESCE(shelves.placed, 0)')
            ->orderByDesc('left_over')->orderBy('products.id')->limit($most)->get()
            ->map(static fn (Product $product): array => [...GoodsByNumber::told(product: $product), 'left' => (int) $product->left_over])->values()->all();
    }

    /** The next number a person counts in: 1, 2, 5, 10, 20, 50 … */
    private static function roundedUp(int $units): int
    {
        $step = 10 ** (strlen((string) max(1, $units)) - 1);

        return collect([1, 2, 5, 10])->map(static fn (int $times): int => $times * $step)->first(static fn (int $round): bool => $round >= $units);
    }
}
