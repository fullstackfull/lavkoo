<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use Closure;
use Illuminate\Http\Client\Request;
use LogicException;
use Tests\Support\Odoo\OdooInMemory;

/**
 * The Odoo of the engine's tests with goods and sales in it: what a confirmed sale, a transfer, a cancellation and a return do to the quantities, as the laboratory saw a real one do
 * (docs/odoo/lab/README.md). It is no measure of what Odoo does.
 */
class OdooOfAWarehouse extends OdooInMemory
{
    /** @var Closure(string): void|null called when a model is searched, so that a test can move something in between */
    public ?Closure $meanwhile = null;

    /** @var list<array{model: string, method: string, ids: list<int>, given: array<string, mixed>}> */
    public array $written = [];

    private const LINKS = ['picking_id' => 'stock.picking', 'location_id' => 'stock.location', 'location_dest_id' => 'stock.location', 'order_id' => 'sale.order'];

    private int $ticks = 0;

    public function __construct(string $host)
    {
        parent::__construct($host);
        $of = static fn (string $model): array => ['type' => 'many2one', 'relation' => $model];
        [$number, $text, $flag, $moment] = [['type' => 'float'], ['type' => 'char'], ['type' => 'boolean'], ['type' => 'datetime']];
        $always = ['id' => ['type' => 'integer'], 'write_date' => $moment];
        $this->shapes += [
            'stock.location' => $always + ['usage' => $text, 'location_id' => $of('stock.location')],
            'stock.quant' => $always + ['product_id' => $of('product.product'), 'location_id' => $of('stock.location'), 'quantity' => $number, 'reserved_quantity' => $number, 'lot_id' => $of('stock.lot'),
                'owner_id' => $of('res.partner'), 'expiration_date' => $moment],
            'stock.move' => $always + ['picking_id' => $of('stock.picking'), 'product_id' => $of('product.product'), 'product_qty' => $number, 'product_uom_qty' => $number, 'quantity' => $number, 'state' => $text,
                'location_id' => $of('stock.location'), 'location_dest_id' => $of('stock.location'), 'move_orig_ids' => ['type' => 'many2many', 'relation' => 'stock.move'], 'sale_line_id' => $of('sale.order.line'),
                'picking_type_id' => $of('stock.picking.type'), 'origin_returned_move_id' => $of('stock.move'), 'to_refund' => $flag, 'picked' => $flag, 'name' => $text, 'product_uom' => $of('uom.uom')],
            'stock.move.line' => $always + ['move_id' => $of('stock.move'), 'picking_id' => $of('stock.picking'), 'product_id' => $of('product.product'), 'quantity_product_uom' => $number, 'lot_id' => $of('stock.lot'),
                'location_id' => $of('stock.location'), 'location_dest_id' => $of('stock.location'), 'state' => $text],
            'stock.picking.type' => $always + ['name' => $text, 'return_picking_type_id' => $of('stock.picking.type')],
            'stock.picking' => $always + ['name' => $text, 'sale_id' => $of('sale.order'), 'state' => $text, 'picking_type_code' => $text, 'picking_type_id' => $of('stock.picking.type'), 'partner_id' => $of('res.partner'),
                'location_id' => $of('stock.location'), 'location_dest_id' => $of('stock.location'), 'backorder_id' => $of('stock.picking'), 'return_id' => $of('stock.picking'), 'carrier_tracking_ref' => $text,
                'carrier_id' => $of('delivery.carrier'), 'date_done' => $moment, 'origin' => $text, 'company_id' => $of('res.company'), 'move_ids' => ['type' => 'one2many', 'relation' => 'stock.move'], 'note' => $text],
            'sale.order' => $always + ['name' => $text, 'state' => $text, 'locked' => $flag, 'client_order_ref' => $text, 'origin' => $text, 'partner_id' => $of('res.partner'), 'partner_shipping_id' => $of('res.partner'), 'x_channel' => $text, 'pricelist_id' => $of('product.pricelist'),
                'warehouse_id' => $of('stock.warehouse'), 'team_id' => $of('crm.team'), 'date_order' => $moment, 'currency_id' => $of('res.currency'), 'amount_total' => $number, 'amount_untaxed' => $number, 'amount_tax' => $number,
                'company_id' => $of('res.company'), 'order_line' => ['type' => 'one2many', 'relation' => 'sale.order.line']],
            'sale.order.line' => $always + ['order_id' => $of('sale.order'), 'product_id' => $of('product.product'), 'name' => $text, 'product_uom_qty' => $number, 'price_unit' => $number, 'discount' => $number,
                'qty_delivered' => $number, 'qty_invoiced' => $number, 'price_total' => $number, 'price_subtotal' => $number, 'price_tax' => $number, 'product_uom_id' => $of('uom.uom'), 'tax_ids' => ['type' => 'many2many', 'relation' => 'account.tax'], 'display_type' => $text],
            'product.product' => $always + ['name' => $text, 'uom_id' => $of('uom.uom')],
            'res.currency' => $always + ['name' => $text],
            'account.tax' => $always + ['amount' => $number, 'price_include' => $flag],
        ];
        $own = static fn (string $method): Closure => static fn (self $odoo, array $ids, array $given): mixed => $odoo->{$method}($ids[0], $given);
        $this->methods = [
            'sale.order.action_confirm' => $own('confirmSale'), 'sale.order.action_cancel' => $own('cancelSale'), 'sale.order.action_draft' => static fn (self $odoo, array $ids): bool => $odoo->put('sale.order', ['state' => 'draft'], $ids[0]) > 0,
            'stock.picking.action_confirm' => $own('assign'), 'stock.picking.action_assign' => $own('assign'), 'stock.picking.action_cancel' => $own('cancelPicking'), 'stock.picking.button_validate' => $own('validatePressed'),
        ];
    }

    public function put(string $model, array $values, ?int $id = null): int
    {
        $id = parent::put($model, $values, $id);
        $this->records[$model][$id]['write_date'] = gmdate('Y-m-d H:i:s', strtotime('2026-11-10 12:00:00 UTC') + ++$this->ticks) . '.250000';

        return $id;
    }

    /** A record as the reading door gives it. */
    public function seen(OdooScope $scope, string $model, int $id, array $fields = ['product_id']): RemoteRecord
    {
        return app(ReadsOdoo::class)->one($scope, new RemoteRef(model: $model, id: $id), $fields);
    }

    public function first(string $model): int
    {
        return array_key_first($this->records[$model]);
    }

    /** @return list<string> the business methods and writes that arrived, in their order */
    public function deeds(): array
    {
        return array_map(static fn (array $write): string => $write['model'] . '.' . $write['method'], $this->written);
    }

    public function newSale(array $lines, array $values = []): int
    {
        $sale = $this->put('sale.order', $values + ['state' => 'draft', 'locked' => false, 'company_id' => 1, 'currency_id' => 3]);
        $this->put('sale.order', ['name' => 'S' . $sale], $sale);
        foreach ($lines as $line) {
            $this->put('sale.order.line', $line + ['order_id' => $sale, 'price_unit' => 0, 'qty_delivered' => 0]);
        }
        $this->total($sale);

        return $sale;
    }

    // What an Odoo does.

    /** The delivery is made and as much as there is is reserved. */
    public function confirmSale(int $saleId, array $given = []): bool
    {
        if ($this->records['sale.order'][$saleId]['state'] !== 'draft') {
            throw new LogicException('Odoo refuses to confirm a sale twice.');
        }
        // Confirming moves the date of the sale to that moment, as Odoo does.
        $this->put('sale.order', ['state' => 'sale', 'date_order' => now('UTC')->format('Y-m-d H:i:s')], $saleId);
        $picking = $this->newPicking(['sale_id' => $saleId, 'picking_type_id' => 2, 'location_id' => 8, 'location_dest_id' => 9, 'origin' => $this->records['sale.order'][$saleId]['name']]);
        foreach ($this->linesOf($saleId) as $lineId => $line) {
            if (isset($line['product_id']) && $line['product_id'] < 900) {    // from 900 on they are services
                $this->move(picking: $picking, product: $line['product_id'], units: $line['product_uom_qty'], from: 8, to: 9, saleLine: $lineId);
            }
        }
        $this->tellTheState($picking);

        return true;
    }

    public function pickingOf(int $saleId): int
    {
        return array_key_last(array_filter($this->records['stock.picking'], static fn (array $picking): bool => $picking['sale_id'] === $saleId));
    }

    public function move(int $picking, int $product, float $units, int $from, int $to, int|false $saleLine = false, int|false $returned = false): int
    {
        $move = $this->put('stock.move', ['picking_id' => $picking, 'product_id' => $product, 'product_qty' => $units, 'product_uom_qty' => $units, 'quantity' => 0, 'state' => 'confirmed', 'location_id' => $from,
            'location_dest_id' => $to, 'picking_type_id' => $this->records['stock.picking'][$picking]['picking_type_id'] ?? false, 'sale_line_id' => $saleLine, 'origin_returned_move_id' => $returned]);
        $this->reserve($move);

        return $move;
    }

    /** Validates a transfer with the quantities it has; a part of it leaves the rest for later. @param array<int, float> $done by the product */
    public function validate(int $picking, array $done = []): ?int
    {
        $rest = null;
        foreach ($this->records['stock.move'] as $id => $move) {
            if ($move['picking_id'] !== $picking || in_array($move['state'], ['done', 'cancel'], true)) {
                continue;
            }
            $units = $done[$move['product_id']] ?? $move['quantity'];
            $this->unreserve($id);
            if ($units > 0) {
                $this->shift(product: $move['product_id'], units: -$units, location: $move['location_id']);
                $this->shift(product: $move['product_id'], units: $units, location: $move['location_dest_id']);
                $this->line($id, $units);
                if ($move['sale_line_id']) {
                    $sign = $this->records['stock.location'][$move['location_id']]['usage'] === 'customer' ? -1 : 1;
                    $this->put('sale.order.line', ['qty_delivered' => $this->records['sale.order.line'][$move['sale_line_id']]['qty_delivered'] + $sign * $units], $move['sale_line_id']);
                }
            }
            $left = $move['product_qty'] - $units;
            $this->put('stock.move', ['state' => $units > 0 ? 'done' : 'cancel', 'quantity' => $units, 'product_qty' => $units, 'product_uom_qty' => $units], $id);
            $this->tellTheLines($id);
            if ($left > 0) {
                $rest ??= $this->newPicking(['backorder_id' => $picking] + array_diff_key($this->records['stock.picking'][$picking], ['name' => 1, 'write_date' => 1, 'carrier_tracking_ref' => 1]));
                $this->move(picking: $rest, product: $move['product_id'], units: $left, from: $move['location_id'], to: $move['location_dest_id'], saleLine: $move['sale_line_id']);
            }
        }
        $this->put('stock.picking', ['state' => 'done', 'date_done' => '2026-11-10 13:00:00'], $picking);
        if ($rest !== null) {
            $this->tellTheState($rest);
        }

        return $rest;
    }

    public function validatePressed(int $picking, array $given): bool|array
    {
        $isShort = array_filter($this->movesOf($picking), static fn (array $move): bool => $move['state'] !== 'cancel' && $move['quantity'] < $move['product_qty']) !== [];
        if ($isShort && empty($given['context']['skip_backorder'])) {
            return ['type' => 'ir.actions.act_window', 'res_model' => 'stock.backorder.confirmation'];
        }
        $this->validate($picking);

        return true;
    }

    public function cancelPicking(int $picking, array $given = []): bool
    {
        foreach ($this->movesOf($picking) as $id => $move) {
            if ($move['state'] !== 'done') {
                $this->unreserve($id);
                $this->put('stock.move', ['state' => 'cancel', 'quantity' => 0], $id);
            }
        }
        $this->put('stock.picking', ['state' => 'cancel'], $picking);

        return true;
    }

    public function cancelSale(int $sale, array $given = []): bool|array
    {
        if (empty($given['context']['disable_cancel_warning'])) {
            return ['type' => 'ir.actions.act_window', 'res_model' => 'sale.order.cancel'];    // as 17.0 and 18.0 do
        }
        $this->put('sale.order', ['state' => 'cancel'], $sale);
        foreach ($this->records['stock.picking'] ?? [] as $picking => $values) {
            if (($values['sale_id'] ?? false) === $sale && $values['state'] !== 'done') {
                $this->cancelPicking($picking);
            }
        }

        return true;
    }

    public function assign(int $picking, array $given = []): bool
    {
        foreach ($this->movesOf($picking) as $id => $move) {
            if (!in_array($move['state'], ['done', 'cancel', 'assigned'], true)) {
                $this->reserve($id);
            }
        }
        $this->tellTheState($picking);

        return true;
    }

    public function quant(int $product, int $location, float $units, array $more = []): int
    {
        return $this->put('stock.quant', $more + ['product_id' => $product, 'location_id' => $location, 'quantity' => $units, 'reserved_quantity' => 0]);
    }

    /** Whole amounts by the tax rates of the test, so that a wrong line shows in the total. */
    public function total(int $sale): void
    {
        $net = $taxed = 0.0;
        foreach ($this->linesOf($sale) as $id => $line) {
            $amount = $line['price_unit'] * $line['product_uom_qty'];
            $onTop = 0;
            foreach (($line['tax_ids'] ?? [])[0][2] ?? [] as $tax) {
                $rate = $this->records['account.tax'][$tax];
                $onTop += $rate['price_include'] ? 0 : $amount * $rate['amount'] / 100;
            }
            $net += $amount;
            $taxed += $amount + $onTop;
            $this->put('sale.order.line', ['price_subtotal' => round($amount, 3), 'price_tax' => round($onTop, 3)], $id);
        }
        $this->put('sale.order', ['amount_total' => round($taxed, 3), 'amount_untaxed' => round($net, 3), 'amount_tax' => round($taxed - $net, 3)], $sale);
    }

    /** @return array<int, array<string, mixed>> */
    public function linesOf(int $sale): array
    {
        return array_filter($this->records['sale.order.line'] ?? [], static fn (array $line): bool => $line['order_id'] === $sale);
    }

    /** @return array<int, array<string, mixed>> */
    public function movesOf(int $picking): array
    {
        return array_filter($this->records['stock.move'] ?? [], static fn (array $move): bool => $move['picking_id'] === $picking);
    }

    private function newPicking(array $values): int
    {
        $isOut = $this->records['stock.location'][$values['location_id']]['usage'] === 'internal';
        $picking = $this->put('stock.picking', $values + ['sale_id' => false, 'state' => 'draft', 'picking_type_code' => $isOut ? 'outgoing' : 'incoming', 'company_id' => 1]);

        return $this->put('stock.picking', ['name' => ($isOut ? 'OUT/' : 'IN/') . $picking], $picking);
    }

    private function tellTheState(int $picking): void
    {
        $states = array_unique(array_column($this->movesOf($picking), 'state'));
        $this->put('stock.picking', ['state' => $states === ['assigned'] ? 'assigned' : 'confirmed'], $picking);
    }

    private function reserve(int $moveId): void
    {
        $move = $this->records['stock.move'][$moveId];
        if ($this->records['stock.location'][$move['location_id']]['usage'] !== 'internal') {
            $this->put('stock.move', ['quantity' => $move['product_qty'], 'state' => 'assigned'], $moveId);

            return;
        }
        $missing = $move['product_qty'] - $move['quantity'];
        foreach ($this->records['stock.quant'] ?? [] as $id => $quant) {
            $free = $quant['quantity'] - $quant['reserved_quantity'];
            if ($missing <= 0 || $quant['product_id'] !== $move['product_id'] || $free <= 0 || !$this->isBelow($quant['location_id'], $move['location_id'])) {
                continue;
            }
            $taken = min($free, $missing);
            $this->put('stock.quant', ['reserved_quantity' => $quant['reserved_quantity'] + $taken], $id);
            $this->line($moveId, $taken, $id);
            $missing -= $taken;
        }
        $got = $move['product_qty'] - $missing;
        $this->put('stock.move', ['quantity' => $got, 'state' => $missing <= 0 ? 'assigned' : ($got > 0 ? 'partially_available' : 'confirmed')], $moveId);
        $this->tellTheLines($moveId);
    }

    private function shift(int $product, float $units, int $location): void
    {
        foreach ($this->records['stock.quant'] ?? [] as $id => $quant) {
            if ($quant['product_id'] === $product && $quant['location_id'] === $location) {
                if ($quant['quantity'] + $units == 0 && $quant['reserved_quantity'] == 0) {
                    unset($this->records['stock.quant'][$id]);    // as Odoo does
                } else {
                    $this->put('stock.quant', ['quantity' => $quant['quantity'] + $units], $id);
                }

                return;
            }
        }
        $this->quant(product: $product, location: $location, units: $units);
    }

    private function line(int $move, float $units, ?int $quant = null): void
    {
        $of = $this->records['stock.move'][$move];
        $this->put('stock.move.line', ['move_id' => $move, 'picking_id' => $of['picking_id'], 'product_id' => $of['product_id'], 'quantity_product_uom' => $units,
            'location_id' => $quant === null ? $of['location_id'] : $this->records['stock.quant'][$quant]['location_id'], 'location_dest_id' => $of['location_dest_id'], 'state' => $of['state'], 'quant' => $quant]);
    }

    private function unreserve(int $move): void
    {
        foreach ($this->records['stock.move.line'] ?? [] as $id => $line) {
            if ($line['move_id'] === $move) {
                if ($line['quant'] !== null) {
                    $this->put('stock.quant', ['reserved_quantity' => $this->records['stock.quant'][$line['quant']]['reserved_quantity'] - $line['quantity_product_uom']], $line['quant']);
                }
                unset($this->records['stock.move.line'][$id]);
            }
        }
    }

    private function tellTheLines(int $move): void
    {
        foreach ($this->records['stock.move.line'] ?? [] as $id => $line) {
            if ($line['move_id'] === $move) {
                $this->put('stock.move.line', ['state' => $this->records['stock.move'][$move]['state']], $id);
            }
        }
    }

    protected function doWrite(string $model, string $method, array $given): mixed
    {
        $this->written[] = ['model' => $model, 'method' => $method, 'ids' => $given['ids'] ?? [], 'given' => $given];
        if ($model === 'sale.order' && $method === 'create') {
            return array_map(fn (array $values): int => $this->newSale(array_column($values['order_line'], 2), array_diff_key($values, ['order_line' => 1])), $given['vals_list']);
        }
        if ($model === 'sale.order' && isset($given['vals']['order_line'])) {
            foreach ($given['vals']['order_line'] as [$command, $id, $line]) {
                if ($command === 2) {
                    unset($this->records['sale.order.line'][$id]);
                } else {
                    $this->put('sale.order.line', $line + ($command === 1 ? [] : ['order_id' => $given['ids'][0], 'qty_delivered' => 0]), $command === 1 ? $id : null);
                }
            }
            unset($given['vals']['order_line']);
            $this->total($given['ids'][0]);
        }
        if ($model === 'stock.picking' && $method === 'create') {
            return array_map(function (array $values): int {
                $picking = $this->newPicking(array_diff_key($values, ['move_ids' => 1]));
                foreach ($values['move_ids'] as [, , $move]) {
                    $this->put('stock.move', $move + ['picking_id' => $picking, 'product_qty' => $move['product_uom_qty'], 'quantity' => 0, 'state' => 'draft', 'sale_line_id' => false, 'origin_returned_move_id' => false]);
                }

                return $picking;
            }, $given['vals_list']);
        }

        return parent::doWrite($model, $method, $given);
    }

    protected function nameOf(string $model, int $id): string
    {
        return $this->records[$model][$id]['name'] ?? parent::nameOf($model, $id);
    }

    // How a domain is read.

    protected function matches(array $record, array $domain): bool
    {
        $stack = [];
        foreach (array_reverse($domain) as $term) {
            if ($term === '!') {
                $stack[] = !array_pop($stack);
            } elseif ($term === '|' || $term === '&') {
                [$one, $other] = [array_pop($stack), array_pop($stack)];
                $stack[] = $term === '|' ? $one || $other : $one && $other;
            } else {
                $stack[] = $this->holds($record, ...$term);
            }
        }

        return !in_array(false, $stack, true);
    }

    protected function holds(array $record, string $field, string $operator, mixed $value): bool
    {
        $steps = explode('.', $field);
        if ($steps[0] === 'move_ids' && isset($steps[1])) {
            return array_filter($this->movesOf($record['id']), fn (array $move): bool => $this->holds($move, $steps[1], $operator, $value)) !== [];
        }
        while (count($steps) > 1) {
            $link = array_shift($steps);
            $id = $record[$link] ?? false;
            $record = $id ? ['id' => $id] + $this->records[self::LINKS[$link]][$id] : [];
        }
        $own = $record[$steps[0]] ?? false;
        $record[$steps[0]] = $own = is_array($own) ? $own[0] ?? false : $own;

        if ($operator === '=like') {
            return is_string($own) && str_starts_with($own, rtrim($value, '%'));
        }

        return $operator === 'child_of' ? $this->isBelow($own, $value) : parent::holds($record, $steps[0], $operator, $value);
    }

    protected function answer(Request $request): mixed
    {
        if ($this->meanwhile !== null && preg_match('~/json/2/([^/]+)/search_read$~', $request->url(), $named) === 1) {
            ($this->meanwhile)($named[1]);
        }

        return parent::answer($request);
    }

    private function isBelow(mixed $location, mixed $roots): bool
    {
        for ($at = $location; $at; $at = $this->records['stock.location'][$at]['location_id'] ?? null) {
            if (in_array($at, (array) $roots, true)) {
                return true;
            }
        }

        return false;
    }
}
