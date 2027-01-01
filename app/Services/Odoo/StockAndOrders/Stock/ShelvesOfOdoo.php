<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Models\OdooStockPlace;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads one location of Odoo for some products: what stands there, what was promised, and which of our own sales are in that.
 *
 * The figure and the sales in it have to be of one moment, and Odoo gives them in several answers. So the promises are read before and after the quantities, and the figure is only taken
 * where nothing moved in between; else the earlier one stays.
 */
class ShelvesOfOdoo
{
    private const ATTEMPTS = 3;

    /** A line of a transfer in one of these keeps its units from everybody else. */
    private const PROMISED = ['confirmed', 'waiting', 'partially_available', 'assigned'];

    private const LINE_FIELDS = ['product_id', 'picking_id', 'move_id', 'quantity_product_uom', 'state', 'write_date'];

    public function __construct(private readonly ReadsOdoo $odoo)
    {
    }

    /**
     * @param list<int> $products `product.product` numbers
     * @param list<int> $sales `sale.order` numbers of ours whose units may not have left yet
     * @param list<int> $holds `stock.picking` numbers of units kept for customers who are paying; counted under their number below zero
     *
     * @return array<int, ShelfFigure>|null by product; null where Odoo kept moving while it was read
     */
    public function read(OdooScope $scope, OdooStockPlace $place, array $products, array $sales, array $holds = []): ?array
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $before = $this->promises(scope: $scope, place: $place, products: $products, sales: $sales);
            $quants = $this->quants(scope: $scope, place: $place, products: $products);
            $unmet = $this->unmetDemand(scope: $scope, place: $place, products: $products);
            $after = $this->promises(scope: $scope, place: $place, products: $products, sales: $sales);

            if ($this->signOf($before) === $this->signOf($after)) {
                $saleOf = $this->salesOfPickings(scope: $scope, pickings: $after->merge($unmet)->map(static fn (RemoteRecord $row): ?int => RemoteValue::id($row->values['picking_id'] ?? null))->filter()->unique()->values()->all());
                // A hold is told from a sale by its sign.
                $saleOf = array_combine($holds, array_map(static fn (int $hold): int => -$hold, $holds)) + $saleOf;
                $ours = [...$sales, ...array_values(array_intersect_key($saleOf, array_flip($holds)))];

                return collect($products)->mapWithKeys(fn (int $product): array => [$product => $this->figureOf(
                    scope: $scope, place: $place, product: $product, sales: $ours, saleOf: $saleOf,
                    quants: $quants->filter(static fn (RemoteRecord $row): bool => RemoteValue::id($row->values['product_id']) === $product),
                    promises: $after->filter(static fn (RemoteRecord $row): bool => RemoteValue::id($row->values['product_id']) === $product),
                    unmet: $unmet->filter(static fn (RemoteRecord $row): bool => RemoteValue::id($row->values['product_id']) === $product),
                )])->all();
            }
        }

        return null;
    }

    /**
     * @param list<int> $sales ours, holds among them
     * @param array<int, int|null> $saleOf by the transfer
     */
    private function figureOf(OdooScope $scope, OdooStockPlace $place, int $product, array $sales, array $saleOf, Collection $quants, Collection $promises, Collection $unmet): ShelfFigure
    {
        $counted = [];
        $reservedByMove = [];
        foreach ($promises as $line) {
            $units = (float) $line->values['quantity_product_uom'];
            $isDone = $line->values['state'] === 'done';
            if (!$isDone) {
                $move = RemoteValue::id($line->values['move_id']) ?? 0;
                $reservedByMove[$move] = ($reservedByMove[$move] ?? 0) + $units;
            }
            $sale = $saleOf[RemoteValue::id($line->values['picking_id'] ?? null) ?? 0] ?? null;
            if ($sale !== null && in_array($sale, $sales, true)) {
                $counted[$sale]['units'] = ($counted[$sale]['units'] ?? 0) + $units;
                $counted[$sale]['left'] = ($counted[$sale]['left'] ?? 0) + ($isDone ? $units : 0);
            }
        }

        // What somebody else sold in Odoo and it could not or did not yet reserve is owed all the same. Ours are taken off here, by the ones that were not counted.
        $owed = $unmet->sum(function (RemoteRecord $move) use ($saleOf, $sales, $reservedByMove): float {
            $sale = $saleOf[RemoteValue::id($move->values['picking_id'] ?? null) ?? 0] ?? null;

            return $sale !== null && in_array($sale, $sales, true) ? 0 : max(0, (float) $move->values['product_qty'] - ($reservedByMove[$move->ref->id] ?? 0));
        });

        $fit = $quants->filter(fn (RemoteRecord $quant): bool => $this->isFit(place: $place, quant: $quant));
        $sum = static fn (Collection $rows, string $field): float => (float) $rows->sum(static fn (RemoteRecord $row): float => (float) $row->values[$field]);
        $isKnown = $quants->isNotEmpty() || $this->wasThereOnce(scope: $scope, place: $place, product: $product);

        return new ShelfFigure(
            free: $isKnown ? (int) floor(round($sum($fit, 'quantity') - $sum($fit, 'reserved_quantity') - $owed, 6)) : null,
            reserved: (int) ceil(round($sum($fit, 'reserved_quantity'), 6)),
            unfit: (int) floor(round($sum($quants, 'quantity') - $sum($fit, 'quantity'), 6)),
            total: (int) floor(round($sum($quants, 'quantity'), 6)),
            counted: array_map(static fn (array $units): array => ['units' => (int) floor(round($units['units'], 6)), 'left' => (int) floor(round($units['left'], 6))], $counted),
            lots: $this->lotsOf(place: $place, quants: $quants),
            writtenAt: $quants->merge($promises)->max(static fn (RemoteRecord $row): ?string => $row->writtenAt ?? $row->values['write_date'] ?? null),
        );
    }

    /** Units on their way out for anybody, and those of our own sales that have left. */
    private function promises(OdooScope $scope, OdooStockPlace $place, array $products, array $sales): Collection
    {
        $fromHere = [['product_id', 'in', $products], ['location_id', 'child_of', $place->remote_location_id], ...$this->notUnfit($place)];
        $reserved = collect($this->odoo->all(scope: $scope, model: 'stock.move.line', where: [...$fromHere, ['state', 'in', self::PROMISED]], fields: self::LINE_FIELDS));
        if ($sales === []) {
            return $reserved;
        }

        return $reserved->merge(collect($this->odoo->all(
            scope: $scope,
            model: 'stock.move.line',
            where: [...$fromHere, ['state', '=', 'done'], ['picking_id.sale_id', 'in', $sales], '!', ['location_dest_id', 'child_of', $place->remote_location_id]],
            fields: self::LINE_FIELDS,
        )));
    }

    private function quants(OdooScope $scope, OdooStockPlace $place, array $products): Collection
    {
        $knowsExpiry = $this->odoo->has(scope: $scope, model: 'stock.quant', fields: ['expiration_date']);

        return collect($this->odoo->all(
            scope: $scope,
            model: 'stock.quant',
            where: [['product_id', 'in', $products], ['location_id', 'child_of', $place->remote_location_id], ['location_id.usage', '=', 'internal'], ...$this->notUnfit($place)],
            fields: ['product_id', 'quantity', 'reserved_quantity', 'lot_id', 'owner_id', 'write_date', ...($knowsExpiry ? ['expiration_date'] : [])],
        ));
    }

    /** Transfers that wait for units. One that waits for another transfer is not counted beside it. */
    private function unmetDemand(OdooScope $scope, OdooStockPlace $place, array $products): Collection
    {
        return collect($this->odoo->all(
            scope: $scope,
            model: 'stock.move',
            where: [
                ['product_id', 'in', $products], ['location_id', 'child_of', $place->remote_location_id], ...$this->notUnfit($place),
                ['state', 'in', ['confirmed', 'partially_available']], ['move_orig_ids', '=', false],
                '|', ['picking_id.sale_id', '!=', false], '!', ['location_dest_id', 'child_of', $place->remote_location_id],
            ],
            fields: ['product_id', 'picking_id', 'product_qty', 'state', 'write_date'],
        ));
    }

    /** @return array<int, int|null> the sale each transfer is of */
    private function salesOfPickings(OdooScope $scope, array $pickings): array
    {
        return $pickings === [] ? [] : collect($this->odoo->all(scope: $scope, model: 'stock.picking', where: [['id', 'in', $pickings]], fields: ['sale_id']))
            ->mapWithKeys(static fn (RemoteRecord $picking): array => [$picking->ref->id => RemoteValue::id($picking->values['sale_id'] ?? null)])->all();
    }

    /** Odoo takes a quantity that came to nothing off its list, and a product it may not show us is off the list too. Only goods that did pass this shelf make nothing mean none. */
    private function wasThereOnce(OdooScope $scope, OdooStockPlace $place, int $product): bool
    {
        return $this->odoo->count(scope: $scope, model: 'stock.move.line', where: [
            ['product_id', '=', $product], ['state', '=', 'done'], ['location_id', 'child_of', $place->remote_location_id],
        ]) > 0;
    }

    /** Goods of another owner that only lie there are not ours to sell, nor is what expires sooner than the place allows. */
    private function isFit(OdooStockPlace $place, RemoteRecord $quant): bool
    {
        $expires = $quant->values['expiration_date'] ?? false;

        return !RemoteValue::id($quant->values['owner_id'] ?? null)
            && (!$expires || Carbon::parse($expires, 'UTC')->gt(now()->addDays($place->shelf_life_days)));
    }

    /** @return list<array{lot: string, units: int, expires_on: string|null, is_fit: bool}> */
    private function lotsOf(OdooStockPlace $place, Collection $quants): array
    {
        return $quants->filter(static fn (RemoteRecord $quant): bool => RemoteValue::id($quant->values['lot_id'] ?? null) !== null)
            ->groupBy(static fn (RemoteRecord $quant): int => RemoteValue::id($quant->values['lot_id']))
            ->map(fn (Collection $same): array => [
                'lot' => RemoteValue::name($same->first()->values['lot_id']) ?? (string) RemoteValue::id($same->first()->values['lot_id']),
                'units' => (int) floor(round($same->sum(static fn (RemoteRecord $quant): float => (float) $quant->values['quantity']), 6)),
                'expires_on' => ($same->first()->values['expiration_date'] ?? false) ? substr((string) $same->first()->values['expiration_date'], 0, 10) : null,
                'is_fit' => $this->isFit(place: $place, quant: $same->first()),
            ])->sortBy(static fn (array $lot): string => $lot['expires_on'] ?? '9999')->values()->all();
    }

    /** @return list<array{0: string, 1: string, 2: mixed}|string> */
    private function notUnfit(OdooStockPlace $place): array
    {
        return $place->remote_unfit_location_id === null ? [] : ['!', ['location_id', 'child_of', $place->remote_unfit_location_id]];
    }

    private function signOf(Collection $promises): string
    {
        return $promises->map(static fn (RemoteRecord $line): string => implode(':', [$line->ref->id, $line->values['state'], $line->values['quantity_product_uom']]))->sort()->implode('|');
    }
}
