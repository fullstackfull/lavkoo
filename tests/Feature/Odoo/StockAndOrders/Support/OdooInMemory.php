<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WriteAnswer;
use Closure;
use RuntimeException;

/**
 * As much of Odoo and of the engine as this part speaks to, in memory: records with domains, and the business methods of a sale and a transfer with what they do to a quantity.
 * It is a stand-in for the contracts and proves nothing about a real Odoo.
 */
final class OdooInMemory implements LinkBook, PolicyBook, ReadsOdoo, Scopes, ShopOutbox, WritesToOdoo
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = [];

    /** @var list<array{model: string, method: string, values: array<string, mixed>, id: int|null}> */
    public array $written = [];

    public int $reads = 0;

    /** @var list<ShopEvent> */
    public array $events = [];

    /** @var array<int, OdooScope> */
    public array $scopes = [];

    /** @var array<string, SyncDirection> */
    public array $directions = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    public ?string $startsOn = '2026-01-01';

    public bool $isSilent = false;

    /** @var list<string> fields this release does not have, as `model.field` */
    public array $unknownFields = [];

    /** @var Closure(string): void|null called before each read, so that a test can move something in between */
    public ?Closure $meanwhile = null;

    /** @var array<string, array{local: LocalRef, remote: RemoteRef, agreed: array<string, mixed>}> */
    private array $links = [];

    private int $nextId = 1000;

    private int $clock = 0;

    public function bind(): self
    {
        foreach ([LinkBook::class, PolicyBook::class, ReadsOdoo::class, Scopes::class, ShopOutbox::class, WritesToOdoo::class] as $contract) {
            app()->instance($contract, $this);
        }

        return $this;
    }

    public function add(string $model, array $values, ?int $id = null): int
    {
        $id ??= $this->nextId++;
        $this->records[$model][$id] = $values + ['id' => $id];
        $this->touch($model, $id);

        return $id;
    }

    public function change(string $model, int $id, array $values): void
    {
        $this->records[$model][$id] = $values + $this->records[$model][$id];
        $this->touch($model, $id);
    }

    public function record(ShopEvent $event): void
    {
        $this->events[] = $event;
    }

    public function seen(string $model, int $id): RemoteRecord
    {
        return new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: $this->records[$model][$id], writtenAt: $this->records[$model][$id]['write_date']);
    }

    private function touch(string $model, int $id): void
    {
        $this->records[$model][$id]['write_date'] = gmdate('Y-m-d H:i:s', 1_790_000_000 + ++$this->clock);
    }

    // What an Odoo does.

    /** A sale confirmed there: its delivery is made and as much as there is is reserved. */
    public function confirmSale(int $saleId, int $from, int $to): int
    {
        $this->change('sale.order', $saleId, ['state' => 'sale']);
        $picking = $this->add('stock.picking', ['sale_id' => $saleId, 'state' => 'assigned', 'picking_type_code' => 'outgoing', 'name' => 'OUT/' . $saleId, 'location_id' => $from, 'location_dest_id' => $to,
            'backorder_id' => false, 'return_id' => false, 'carrier_tracking_ref' => false, 'carrier_id' => false, 'date_done' => false, 'origin' => $this->records['sale.order'][$saleId]['name'] ?? '']);
        foreach ($this->records['sale.order.line'] ?? [] as $lineId => $line) {
            if ($line['order_id'] === $saleId && ($line['is_goods'] ?? true)) {
                $this->move(picking: $picking, product: $line['product_id'], units: $line['product_uom_qty'], from: $from, to: $to, saleLine: $lineId);
            }
        }

        return $picking;
    }

    public function move(int $picking, int $product, float $units, int $from, int $to, int|false $saleLine = false): int
    {
        $move = $this->add('stock.move', ['picking_id' => $picking, 'product_id' => $product, 'product_qty' => $units, 'product_uom_qty' => $units, 'quantity' => 0, 'state' => 'confirmed', 'location_id' => $from,
            'location_dest_id' => $to, 'move_orig_ids' => false, 'sale_line_id' => $saleLine, 'origin_returned_move_id' => false]);
        $this->reserve($move);

        return $move;
    }

    public function reserve(int $moveId): void
    {
        $move = $this->records['stock.move'][$moveId];
        if (($this->records['stock.location'][$move['location_id']]['usage'] ?? 'internal') !== 'internal') {
            $this->line($moveId, $move['product_qty'], false);
            $this->change('stock.move', $moveId, ['quantity' => $move['product_qty'], 'state' => 'assigned']);

            return;
        }
        $missing = $move['product_qty'] - $move['quantity'];
        foreach ($this->records['stock.quant'] ?? [] as $id => $quant) {
            $free = $quant['quantity'] - $quant['reserved_quantity'];
            if ($missing <= 0 || $quant['product_id'] !== $move['product_id'] || $free <= 0 || !$this->isBelow($quant['location_id'], $move['location_id'])) {
                continue;
            }
            $taken = min($free, $missing);
            $this->change('stock.quant', $id, ['reserved_quantity' => $quant['reserved_quantity'] + $taken]);
            $this->line($moveId, $taken, $quant['lot_id'], $quant['location_id'], $id);
            $missing -= $taken;
        }
        $got = $move['product_qty'] - $missing;
        $this->change('stock.move', $moveId, ['quantity' => $got, 'state' => $missing <= 0 ? 'assigned' : ($got > 0 ? 'partially_available' : 'confirmed')]);
        $this->syncLines($moveId);
    }

    /** Validates a transfer with the quantities it has, a part of it leaving the rest for later. */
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
                $this->line($id, $units, false);
            }
            $left = $move['product_qty'] - $units;
            $this->change('stock.move', $id, ['state' => $units > 0 ? 'done' : 'cancel', 'quantity' => $units, 'product_qty' => $units, 'product_uom_qty' => $units]);
            $this->syncLines($id);
            if ($left > 0) {
                $rest ??= $this->add('stock.picking', ['state' => 'assigned', 'backorder_id' => $picking, 'name' => $this->records['stock.picking'][$picking]['name'] . '-B', 'carrier_tracking_ref' => false, 'date_done' => false] + $this->records['stock.picking'][$picking]);
                $this->move(picking: $rest, product: $move['product_id'], units: $left, from: $move['location_id'], to: $move['location_dest_id'], saleLine: $move['sale_line_id']);
            }
        }
        $this->change('stock.picking', $picking, ['state' => 'done', 'date_done' => '2026-11-10 13:00:00']);

        return $rest;
    }

    public function cancelPicking(int $picking): void
    {
        foreach ($this->records['stock.move'] ?? [] as $id => $move) {
            if ($move['picking_id'] === $picking && $move['state'] !== 'done') {
                $this->unreserve($id);
                $this->change('stock.move', $id, ['state' => 'cancel', 'quantity' => 0]);
            }
        }
        $this->change('stock.picking', $picking, ['state' => 'cancel']);
    }

    public function shift(int $product, float $units, int $location): void
    {
        foreach ($this->records['stock.quant'] ?? [] as $id => $quant) {
            if ($quant['product_id'] === $product && $quant['location_id'] === $location) {
                $now = $quant['quantity'] + $units;
                if ($now == 0 && $quant['reserved_quantity'] == 0) {
                    unset($this->records['stock.quant'][$id]);    // as Odoo does
                } else {
                    $this->change('stock.quant', $id, ['quantity' => $now]);
                }

                return;
            }
        }
        $this->quant(product: $product, location: $location, units: $units);
    }

    public function quant(int $product, int $location, float $units, array $more = []): int
    {
        return $this->add('stock.quant', $more + ['product_id' => $product, 'location_id' => $location, 'quantity' => $units, 'reserved_quantity' => 0, 'lot_id' => false, 'owner_id' => false, 'expiration_date' => false]);
    }

    private function line(int $move, float $units, mixed $lot, ?int $from = null, ?int $quant = null): void
    {
        $of = $this->records['stock.move'][$move];
        $this->add('stock.move.line', ['move_id' => $move, 'picking_id' => $of['picking_id'], 'product_id' => $of['product_id'], 'quantity_product_uom' => $units, 'lot_id' => $lot, 'location_id' => $from ?? $of['location_id'],
            'location_dest_id' => $of['location_dest_id'], 'state' => $of['state'], 'quant' => $quant]);
    }

    private function unreserve(int $move): void
    {
        foreach ($this->records['stock.move.line'] ?? [] as $id => $line) {
            if ($line['move_id'] === $move) {
                if ($line['quant'] !== null && isset($this->records['stock.quant'][$line['quant']])) {
                    $this->change('stock.quant', $line['quant'], ['reserved_quantity' => $this->records['stock.quant'][$line['quant']]['reserved_quantity'] - $line['quantity_product_uom']]);
                }
                unset($this->records['stock.move.line'][$id]);
            }
        }
    }

    private function syncLines(int $move): void
    {
        foreach ($this->records['stock.move.line'] ?? [] as $id => $line) {
            if ($line['move_id'] === $move) {
                $this->change('stock.move.line', $id, ['state' => $this->records['stock.move'][$move]['state']]);
            }
        }
    }

    private function isBelow(mixed $location, mixed $roots): bool
    {
        $roots = (array) $roots;
        for ($at = $location; $at; $at = $this->records['stock.location'][$at]['location_id'] ?? null) {
            if (in_array($at, $roots, true)) {
                return true;
            }
        }

        return false;
    }

    // The reading door.

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        $this->reads++;
        $this->answers();
        if ($this->meanwhile !== null) {
            ($this->meanwhile)($model);
        }
        $rows = [];
        foreach ($this->records[$model] ?? [] as $id => $values) {
            if ($this->matches($values, $where)) {
                foreach ($fields as $field) {
                    if (!array_key_exists($field, $values) || in_array($model . '.' . $field, $this->unknownFields, true)) {
                        throw new RuntimeException('Odoo has no ' . $model . '.' . $field);
                    }
                }
                $rows[] = new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: array_intersect_key($values, array_flip($fields)), writtenAt: $values['write_date']);
            }
        }

        return $rows;
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        return collect($this->all($scope, $ref->model, [['id', '=', $ref->id]], $fields))->first();
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return count($this->all($scope, $model, $where, []));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return collect($fields)->every(fn (string $field): bool => !in_array($model . '.' . $field, $this->unknownFields, true));
    }

    private function answers(): void
    {
        if ($this->isSilent) {
            throw new RuntimeException('no answer');
        }
    }

    /** An Odoo domain in its own, prefix, spelling. */
    private function matches(array $values, array $where): bool
    {
        $stack = [];
        foreach (array_reverse($where) as $term) {
            if ($term === '!') {
                $stack[] = !array_pop($stack);
            } elseif ($term === '|' || $term === '&') {
                [$one, $other] = [array_pop($stack), array_pop($stack)];
                $stack[] = $term === '|' ? $one || $other : $one && $other;
            } else {
                $stack[] = $this->holds($values, ...$term);
            }
        }

        return !in_array(false, $stack, true);
    }

    private function holds(array $values, string $field, string $operator, mixed $wanted): bool
    {
        $value = $values;
        foreach (explode('.', $field) as $depth => $step) {
            if ($depth > 0) {
                $model = ['picking_id' => 'stock.picking', 'location_id' => 'stock.location', 'order_id' => 'sale.order'][explode('.', $field)[$depth - 1]];
                $value = $this->records[$model][is_array($value) ? $value[0] : $value] ?? [];
            }
            $value = $value[$step] ?? false;
        }
        $value = is_array($value) ? $value[0] ?? false : $value;

        return match ($operator) {
            '=' => $value === $wanted,
            '!=' => $value !== $wanted,
            'in' => in_array($value, $wanted, true),
            'not in' => !in_array($value, $wanted, true),
            'child_of' => $this->isBelow($value, $wanted),
            '>=' => $value >= $wanted,
        };
    }

    // The writing door.

    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer
    {
        if ($this->isSilent) {
            return new WriteAnswer(result: WriteResult::Unknown, reason: 'no_answer');
        }
        foreach ($this->filled($write->values()) as $field) {
            if ($write->method() !== 'create' && $write->method() !== 'write') {
                break;
            }
            if (!in_array($field, $write->mayFill(), true)) {
                throw new RuntimeException($write->name() . ' may not fill ' . $field);
            }
        }
        $this->written[] = ['model' => $write->model(), 'method' => $write->method(), 'values' => $write->values(), 'id' => $write->on()?->id];
        $id = $write->on()?->id;
        if ($write->method() === 'create') {
            foreach (($write->wouldBeFoundBy() === [] ? [] : $this->all($scope, $write->model(), $write->wouldBeFoundBy(), [])) as $found) {
                $whole = $this->seen($write->model(), $found->ref->id);
                if ($write->is($whole)) {
                    $this->tie($scope, $write->of(), $whole->ref);

                    return new WriteAnswer(result: WriteResult::FoundThere, ref: $whole->ref);
                }
            }
            $id = $this->create($write->model(), $write->values());
            $this->tie($scope, $write->of(), new RemoteRef(model: $write->model(), id: $id));
        } elseif ($write->method() === 'write') {
            $this->change($write->model(), $id, $write->values());
        } else {
            $this->business($write->model(), $write->method(), $id, $write->values());
        }

        return new WriteAnswer(result: WriteResult::Done, ref: new RemoteRef(model: $write->model(), id: $id));
    }

    /** @return list<string> */
    private function filled(array $values, string $above = ''): array
    {
        $fields = [];
        foreach ($values as $field => $value) {
            $fields[] = $above . $field;
            foreach (is_array($value) ? $value : [] as $command) {
                if (is_array($command) && is_array($command[2] ?? null)) {
                    $fields = [...$fields, ...$this->filled($command[2], $above . $field . '.')];
                }
            }
        }

        return array_values(array_unique($fields));
    }

    private function create(string $model, array $values): int
    {
        if ($model === 'sale.order') {
            $lines = $values['order_line'] ?? [];
            unset($values['order_line']);
            $id = $this->add($model, $values + ['state' => 'draft', 'name' => 'S' . $this->nextId, 'locked' => false]);
            foreach ($lines as [, , $line]) {
                $this->add('sale.order.line', $line + ['order_id' => $id, 'qty_delivered' => 0]);
            }
            $this->total($id);

            return $id;
        }
        if ($model === 'stock.picking') {
            $moves = $values['move_ids'] ?? $values['move_ids_without_package'] ?? [];
            unset($values['move_ids'], $values['move_ids_without_package']);
            $id = $this->add($model, $values + ['sale_id' => false, 'state' => 'draft', 'name' => 'PICK/' . $this->nextId, 'backorder_id' => false, 'return_id' => false, 'carrier_tracking_ref' => false, 'date_done' => false,
                'picking_type_code' => ($this->records['stock.location'][$values['location_id']]['usage'] ?? 'internal') === 'internal' ? 'outgoing' : 'incoming']);
            foreach ($moves as [, , $move]) {
                $this->add('stock.move', $move + ['picking_id' => $id, 'product_qty' => $move['product_uom_qty'], 'quantity' => 0, 'state' => 'draft', 'move_orig_ids' => false, 'sale_line_id' => false, 'origin_returned_move_id' => false]);
            }

            return $id;
        }

        return $this->add($model, $values);
    }

    /** Whole amounts by the tax rates of the test, so that a wrong line shows in the total. */
    public function total(int $sale): void
    {
        $total = 0.0;
        foreach ($this->records['sale.order.line'] ?? [] as $line) {
            if ($line['order_id'] === $sale) {
                $net = $line['price_unit'] * $line['product_uom_qty'];
                $total += $net;
                foreach (($line['tax_ids'] ?? $line['tax_id'] ?? [])[0][2] ?? [] as $tax) {
                    $rate = $this->records['account.tax'][$tax];
                    $total += $rate['price_include'] ? 0 : $net * $rate['amount'] / 100;
                }
            }
        }
        $this->change('sale.order', $sale, ['amount_total' => round($total, 3)]);
    }

    private function business(string $model, string $method, int $id, array $values): void
    {
        match ($model . '.' . $method) {
            'sale.order.action_confirm' => $this->confirmSale($id, 8, 9),
            'sale.order.action_cancel' => $this->cancelSale($id),
            'stock.picking.action_confirm', 'stock.picking.action_assign' => $this->assign($id),
            'stock.picking.action_cancel' => $this->cancelPicking($id),
            'stock.picking.button_validate' => $this->validate($id),
        };
    }

    private function cancelSale(int $id): void
    {
        $this->change('sale.order', $id, ['state' => 'cancel']);
        foreach ($this->records['stock.picking'] ?? [] as $picking => $values) {
            if ($values['sale_id'] === $id && $values['state'] !== 'done') {
                $this->cancelPicking($picking);
            }
        }
    }

    private function assign(int $picking): void
    {
        foreach ($this->records['stock.move'] as $id => $move) {
            if ($move['picking_id'] === $picking && !in_array($move['state'], ['done', 'cancel', 'assigned'], true)) {
                $this->reserve($id);
            }
        }
        $states = array_column(array_filter($this->records['stock.move'], static fn (array $move): bool => $move['picking_id'] === $picking), 'state');
        $this->change('stock.picking', $picking, ['state' => array_unique($states) === ['assigned'] ? 'assigned' : 'confirmed']);
    }

    // The engine.

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        return $this->links[$this->key($scope, $local, $model)]['remote'] ?? null;
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        foreach ($this->links as $key => $link) {
            if (str_starts_with($key, $scope->id . '|') && $link['remote'] == $remote && $link['local']->type === $type) {
                return $link['local'];
            }
        }

        return null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $this->links[$this->key($scope, $local, $remote->model)] = ['local' => new LocalRef(type: $local->type, id: $local->id, line: $local->line), 'remote' => $remote, 'agreed' => $agreed];
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return $this->links[$this->key($scope, $local, $model)]['agreed'] ?? [];
    }

    private function key(OdooScope $scope, LocalRef $local, string $model): string
    {
        return implode('|', [$scope->id, $local->type, $local->id, $local->line, $model]);
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        return $this->directions[$domain->value] ?? SyncDirection::Off;
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        return 'ask';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return $this->startsOn;
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return $this->settings[$domain->value . '.' . $name] ?? null;
    }

    public function openFor(OdooDomain $domain): array
    {
        return ($this->directions[$domain->value] ?? SyncDirection::Off) === SyncDirection::Off ? [] : array_values($this->scopes);
    }

    public function of(ShopEvent $event): ?OdooScope
    {
        return collect($this->scopes)->first(static fn (OdooScope $scope): bool => ($scope->storefrontCountry === '' || $event->storefrontCountry === null || $scope->storefrontCountry === $event->storefrontCountry));
    }

    public function byId(int $id): ?OdooScope
    {
        return $this->scopes[$id] ?? null;
    }
}
