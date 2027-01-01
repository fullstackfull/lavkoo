<?php

namespace Tests\Support\Odoo;

/** Shelves, reservations, deliveries, what is left for later, and returns. */
final class FakeOdooStock extends FakeOdooApp
{
    private const OPEN = ['waiting', 'confirmed', 'partially_available', 'assigned'];

    private function goods(): FakeOdooCatalogue
    {
        return $this->db->app(FakeOdooCatalogue::class);
    }

    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        return match ($model) {
            'stock.warehouse' => ['company_id' => $env->company(), 'active' => true],
            'stock.location' => ['usage' => 'internal', 'active' => true, 'company_id' => $env->company()],
            'stock.picking.type' => ['company_id' => $env->company(), 'active' => true],
            'stock.quant' => ['quantity' => 0.0, 'reserved_quantity' => 0.0, 'in_date' => $this->db->stamp(), 'inventory_quantity_set' => isset($values['inventory_quantity'])],
            'stock.picking' => $this->pickingDefaults($values),
            'stock.move' => $this->moveDefaults($env, $values),
            default => [],
        };
    }

    /** A count of goods that lie there already changes the row that is there. */
    public function standsAlready(FakeOdooEnv $env, string $model, array $values): ?int
    {
        return $model === 'stock.quant' && isset($values['inventory_quantity'], $values['product_id'], $values['location_id'])
            ? $this->db->first($model, ['product_id' => $values['product_id'], 'location_id' => $values['location_id']])
            : null;
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function pickingDefaults(array $values): array
    {
        $type = $values['picking_type_id'] ?? null;

        return is_int($type) && $this->db->exists('stock.picking.type', $type) ? [
            'name' => $this->nextName($type),
            'location_id' => $this->db->value('stock.picking.type', $type, 'default_location_src_id'),
            'location_dest_id' => $this->db->value('stock.picking.type', $type, 'default_location_dest_id'),
            'scheduled_date' => $this->db->stamp(),
        ] : [];
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function moveDefaults(FakeOdooEnv $env, array $values): array
    {
        $picking = $values['picking_id'] ?? null;
        $found = ['state' => 'draft', 'quantity' => 0.0, 'picked' => false, 'product_uom_qty' => 0.0, 'product_uom' => 1, 'date' => $this->db->stamp(), 'company_id' => $env->company(), 'to_refund' => true];
        if ($this->db->shape->has('stock.move', 'name') && isset($values['product_id'])) {
            $found['name'] = $this->db->label($env->asRoot(), 'product.product', (int) $values['product_id']);
        }
        if (is_int($picking) && $this->db->exists('stock.picking', $picking)) {
            $found += ['location_id' => $this->db->value('stock.picking', $picking, 'location_id'), 'location_dest_id' => $this->db->value('stock.picking', $picking, 'location_dest_id'), 'origin' => $this->db->value('stock.picking', $picking, 'origin')];
            $found['company_id'] = $this->db->raw('stock.picking', $picking, 'company_id');
        }

        return $found;
    }

    private function nextName(int $type): string
    {
        $warehouse = $this->db->value('stock.picking.type', $type, 'warehouse_id');
        $prefix = ($warehouse ? $this->db->value('stock.warehouse', $warehouse, 'code') . '/' : '') . $this->db->value('stock.picking.type', $type, 'sequence_code') . '/';

        return $prefix . sprintf('%05d', $this->db->next("picking {$type}"));
    }

    // ---- figures ---------------------------------------------------------------------------------------------------

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'product.product' => $this->ofProduct($env, $id, $field),
            'stock.picking' => $this->ofPicking($id, $field),
            'stock.move' => match ($field) {
                'display_name' => $this->nameOfMove($id),
                // Everything moves in the unit of its product here.
                'product_qty' => $this->db->value($model, $id, 'product_uom_qty'),
                default => self::NOT_MINE,
            },
            'stock.quant' => $field === 'available_quantity' ? $this->db->value($model, $id, 'quantity') - $this->db->value($model, $id, 'reserved_quantity') : self::NOT_MINE,
            'stock.location' => match ($field) {
                'complete_name', 'display_name' => $this->nameOfLocation($id),
                'warehouse_id' => $this->db->first('stock.warehouse', ['lot_stock_id' => $id]) ?? false,
                default => self::NOT_MINE,
            },
            'stock.picking.type' => $field === 'display_name' ? $this->nameOfType($id) : self::NOT_MINE,
            default => self::NOT_MINE,
        };
    }

    private function ofProduct(FakeOdooEnv $env, int $product, string $field): mixed
    {
        if (!in_array($field, ['qty_available', 'free_qty', 'virtual_available', 'outgoing_qty', 'incoming_qty'], true)) {
            return self::NOT_MINE;
        }
        if (!$this->goods()->isCounted($product)) {
            return 0.0;
        }
        $places = $this->places($env);
        $quants = $this->db->ids('stock.quant', static fn (array $row): bool => $row['product_id'] === $product && in_array($row['location_id'], $places, true));
        $sum = fn (string $name): float => array_sum(array_map(fn (int $quant): float => $this->db->value('stock.quant', $quant, $name), $quants)) + 0.0;
        $moving = fn (string $from, string $to): float => array_sum(array_map(fn (int $move): float => $this->db->value('stock.move', $move, 'product_uom_qty'), $this->db->ids(
            'stock.move',
            static fn (array $row): bool => $row['product_id'] === $product && in_array($row['state'], self::OPEN, true) && in_array($row[$from], $places, true) && !in_array($row[$to], $places, true),
        ))) + 0.0;

        return match ($field) {
            'qty_available' => $sum('quantity'),
            'free_qty' => $sum('quantity') - $sum('reserved_quantity'),
            'outgoing_qty' => $moving('location_id', 'location_dest_id'),
            'incoming_qty' => $moving('location_dest_id', 'location_id'),
            'virtual_available' => $sum('quantity') + $moving('location_dest_id', 'location_id') - $moving('location_id', 'location_dest_id'),
        };
    }

    /** The shelves a question is about: a place or a warehouse of the context, or all of the companies of the context. @return list<int> */
    private function places(FakeOdooEnv $env): array
    {
        $asked = $env->says('location');
        $warehouse = $env->says('warehouse_id', $env->says('warehouse'));
        if ($warehouse) {
            $asked = array_map(fn (int $one): int => $this->db->value('stock.warehouse', $one, 'lot_stock_id'), (array) $warehouse);
        }
        $asked = $asked ? (array) $asked : $this->db->ids('stock.location', fn (array $row): bool => $row['usage'] === 'internal' && in_array($row['company_id'] ?? false, $env->companies, true));

        return array_values(array_unique(array_merge(...array_map($this->within(...), $asked ?: [0]))));
    }

    /** @return list<int> */
    private function within(int $location): array
    {
        $found = [$location];
        foreach ($this->db->ids('stock.location', ['location_id' => $location]) as $child) {
            array_push($found, ...$this->within($child));
        }

        return $found;
    }

    private function ofPicking(int $id, string $field): mixed
    {
        if ($field === 'state') {
            return $this->stateOf($id);
        }
        if ($field === 'sale_id') {
            foreach ($this->movesOf($id) as $move) {
                $line = $this->db->value('stock.move', $move, 'sale_line_id');
                if ($line) {
                    return $this->db->value('sale.order.line', $line, 'order_id');
                }
            }

            return false;
        }
        if ($field === 'purchase_id') {
            foreach ($this->movesOf($id) as $move) {
                $line = $this->db->value('stock.move', $move, 'purchase_line_id');
                if ($line) {
                    return $this->db->value('purchase.order.line', $line, 'order_id');
                }
            }

            return false;
        }

        return self::NOT_MINE;
    }

    /** @return list<int> */
    public function movesOf(int $picking): array
    {
        return $this->db->ids('stock.move', ['picking_id' => $picking]);
    }

    private function stateOf(int $picking): string
    {
        $states = array_unique(array_map(fn (int $move): string => $this->db->value('stock.move', $move, 'state'), $this->movesOf($picking)));
        $left = array_diff($states, ['cancel', 'done']);

        return match (true) {
            $states === [] || in_array('draft', $states, true) => 'draft',
            $left === [] => in_array('done', $states, true) ? 'done' : 'cancel',
            // With the policy "as soon as possible" one piece that is there makes the delivery ready.
            in_array('assigned', $left, true) || in_array('partially_available', $left, true) => 'assigned',
            default => 'confirmed',
        };
    }

    private function nameOfLocation(int $id): string
    {
        $parent = $this->db->value('stock.location', $id, 'location_id');

        return ($parent ? $this->nameOfLocation($parent) . '/' : '') . $this->db->value('stock.location', $id, 'name');
    }

    private function nameOfType(int $id): string
    {
        $warehouse = $this->db->value('stock.picking.type', $id, 'warehouse_id');

        return ($warehouse ? $this->db->value('stock.warehouse', $warehouse, 'name') . ': ' : '') . $this->db->value('stock.picking.type', $id, 'name');
    }

    private function nameOfMove(int $id): string
    {
        $row = $this->db->row('stock.move', $id);
        $code = $this->db->value('product.product', $row['product_id'], 'default_code');

        return (($row['origin'] ?? false) ? $row['origin'] . '/' : '') . ($code ? "{$code}: " : '') . $this->db->value('stock.location', $row['location_id'], 'name') . '>' . $this->db->value('stock.location', $row['location_dest_id'], 'name');
    }

    // ---- reservations ----------------------------------------------------------------------------------------------

    public function isShelf(int $location): bool
    {
        return in_array($this->db->value('stock.location', $location, 'usage'), ['internal', 'transit'], true);
    }

    private function isKept(int $move): bool
    {
        return $this->isShelf($this->db->value('stock.move', $move, 'location_id')) && $this->goods()->isCounted($this->db->value('stock.move', $move, 'product_id'));
    }

    /** @return list<int> */
    private function quants(int $product, int $location): array
    {
        $places = $this->within($location);

        return $this->db->ids('stock.quant', static fn (array $row): bool => $row['product_id'] === $product && in_array($row['location_id'], $places, true));
    }

    private function free(int $product, int $location): float
    {
        $free = array_map(fn (int $quant): float => $this->db->value('stock.quant', $quant, 'quantity') - $this->db->value('stock.quant', $quant, 'reserved_quantity'), $this->quants($product, $location));

        return $this->major() < 18 ? array_sum(array_map(static fn (float $one): float => max(0.0, $one), $free)) : max(0.0, array_sum($free));
    }

    /**
     * Holds what is there for the movement. While confirmations overlap (`FakeOdooServer::confirmTogether`), each sees the shelf as it was before the
     * first of them, and the second holds the same pieces once more, as the real one does.
     */
    public function reserve(int $move): void
    {
        $row = $this->db->row('stock.move', $move);
        if (!in_array($row['state'], ['confirmed', 'waiting', 'partially_available', 'assigned'], true)) {
            return;
        }
        $wanted = max(0.0, $row['product_uom_qty'] - $row['quantity']);
        if (!$this->isKept($move)) {
            $this->setQuantity($move, $row['quantity'] + $wanted);

            return;
        }
        $key = "seen {$row['product_id']} {$row['location_id']}";
        $overlap = $this->overlap();
        $free = $this->free($row['product_id'], $row['location_id']);
        if ($overlap !== null) {
            $seen = $overlap[$key] ?? $free;
            $this->db->set('fake.overlap', 1, [$key => $seen]);
            $free = $seen;
        }
        $held = min($wanted, $free);
        if ($held > 0) {
            $this->hold($row['product_id'], $row['location_id'], $held);
        }
        $this->setQuantity($move, $row['quantity'] + $held);
    }

    /** @return array<string, mixed>|null */
    private function overlap(): ?array
    {
        return $this->db->exists('fake.overlap', 1) ? $this->db->row('fake.overlap', 1) : null;
    }

    private function hold(int $product, int $location, float $quantity): void
    {
        foreach ($this->quants($product, $location) as $quant) {
            $row = $this->db->row('stock.quant', $quant);
            $part = min($quantity, max(0.0, $row['quantity'] - $row['reserved_quantity']));
            if ($part > 0) {
                $this->db->set('stock.quant', $quant, ['reserved_quantity' => $row['reserved_quantity'] + $part]);
                $quantity -= $part;
            }
        }
        if ($quantity > 0) {
            // More held than there is: a row of its own with nothing on it, which is how the real one ends after two at the same moment.
            $this->db->add('stock.quant', ['product_id' => $product, 'location_id' => $location, 'quantity' => 0.0, 'reserved_quantity' => $quantity, 'in_date' => $this->db->stamp()]);
        }
    }

    private function letGo(int $product, int $location, float $quantity): void
    {
        foreach ($this->quants($product, $location) as $quant) {
            $row = $this->db->row('stock.quant', $quant);
            $part = min($quantity, $row['quantity'] > 0 ? $row['reserved_quantity'] : 0.0);
            if ($part > 0) {
                $this->db->set('stock.quant', $quant, ['reserved_quantity' => $row['reserved_quantity'] - $part]);
                $quantity -= $part;
            }
        }
    }

    private function setQuantity(int $move, float $quantity): void
    {
        $row = $this->db->row('stock.move', $move);
        $state = in_array($row['state'], self::OPEN, true) ? match (true) {
            $quantity >= $row['product_uom_qty'] && $quantity > 0 => 'assigned',
            $quantity > 0 => 'partially_available',
            default => 'confirmed',
        } : $row['state'];
        $this->db->set('stock.move', $move, ['quantity' => $quantity, 'state' => $state]);
    }

    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
        if ($model !== 'stock.move' || !in_array($before['state'], self::OPEN, true)) {
            return;
        }
        if (in_array('quantity', $changed, true)) {
            $new = $this->db->value($model, $id, 'quantity');
            $difference = $new - $before['quantity'];
            if ($this->isKept($id) && $difference !== 0.0) {
                $difference > 0 ? $this->hold($before['product_id'], $before['location_id'], $difference) : $this->letGo($before['product_id'], $before['location_id'], -$difference);
            }
            $this->setQuantity($id, $new);
        } elseif (in_array('product_uom_qty', $changed, true)) {
            $this->setQuantity($id, $before['quantity']);
        }
    }

    // ---- what is done with a delivery ------------------------------------------------------------------------------

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'stock.return.picking') {
            $this->offerReturn($env, $id);
        }
        if ($model === 'stock.warehouse') {
            $this->furnish($env, $id);
        }
        if ($model === 'stock.quant' && !$this->db->value($model, $id, 'inventory_quantity_set') && !$env->isRoot && $this->db->value($model, $id, 'quantity') !== 0.0) {
            throw new FakeOdooDoesNotKnow('Stock is written through inventory_quantity and action_apply_inventory; writing `quantity` of a quant is not simulated.');
        }
    }

    /** A warehouse has its shelf and its ways in and out. */
    private function furnish(FakeOdooEnv $env, int $warehouse): void
    {
        $row = $this->db->row('stock.warehouse', $warehouse);
        $root = $env->asRoot()->in($row['company_id']);
        $view = $this->db->create($root, 'stock.location', ['name' => $row['code'], 'usage' => 'view', 'company_id' => $row['company_id']]);
        $shelf = $this->db->create($root, 'stock.location', ['name' => 'Stock', 'usage' => 'internal', 'location_id' => $view, 'company_id' => $row['company_id']]);
        $places = ['incoming' => [$this->outside('supplier'), $shelf], 'outgoing' => [$shelf, $this->outside('customer')]];
        $types = [];
        foreach (['incoming' => ['Receipts', 'IN'], 'outgoing' => ['Delivery Orders', 'OUT']] as $code => [$name, $short]) {
            $types[$code] = $this->db->create($root, 'stock.picking.type', ['name' => $name, 'code' => $code, 'sequence_code' => $short, 'warehouse_id' => $warehouse, 'company_id' => $row['company_id'], 'default_location_src_id' => $places[$code][0], 'default_location_dest_id' => $places[$code][1]]);
        }
        $this->db->set('stock.warehouse', $warehouse, ['view_location_id' => $view, 'lot_stock_id' => $shelf, 'in_type_id' => $types['incoming'], 'out_type_id' => $types['outgoing']]);
    }

    public function outside(string $usage): int
    {
        return $this->db->first('stock.location', ['usage' => $usage]) ?? throw new FakeOdooDoesNotKnow("There is no place of the kind {$usage}.");
    }

    public function dropshipType(int $company): int
    {
        return $this->db->first('stock.picking.type', ['code' => 'dropship', 'company_id' => $company]) ?? throw new FakeOdooDoesNotKnow('This company has no way to send goods straight from the supplier.');
    }

    /** @param list<array<string, mixed>> $moves */
    public function send(FakeOdooEnv $env, array $picking, array $moves): int
    {
        $root = $env->asRoot();
        $made = $this->db->create($root, 'stock.picking', $picking);
        foreach ($moves as $move) {
            $this->startMove($root, ['picking_id' => $made, ...$move]);
        }

        return $made;
    }

    /** @param array<string, mixed> $values */
    public function startMove(FakeOdooEnv $env, array $values): int
    {
        $move = $this->db->create($env->asRoot(), 'stock.move', $values);
        $this->db->set('stock.move', $move, ['state' => 'confirmed']);
        $this->reserve($move);

        return $move;
    }

    /** The demand of a confirmed line changed: what is still open follows, and pieces that are held stay held. */
    public function follow(FakeOdooEnv $env, int $move, float $demand): void
    {
        $this->db->set('stock.move', $move, ['product_uom_qty' => $demand]);
        $quantity = $this->db->value('stock.move', $move, 'quantity');
        $quantity < $demand ? $this->reserve($move) : $this->setQuantity($move, $quantity);
    }

    /** @param list<int> $moves */
    public function cancelMoves(array $moves): void
    {
        foreach ($moves as $move) {
            $row = $this->db->row('stock.move', $move);
            if (in_array($row['state'], ['done', 'cancel'], true)) {
                continue;
            }
            if ($this->isKept($move) && $row['quantity'] > 0) {
                $this->letGo($row['product_id'], $row['location_id'], $row['quantity']);
            }
            $this->db->set('stock.move', $move, ['state' => 'cancel', 'quantity' => 0.0]);
        }
    }

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return match ("{$model}.{$method}") {
            'stock.picking.button_validate' => $this->validate($env, $ids),
            'stock.picking.action_cancel' => $this->cancel($env, $ids),
            'stock.picking.action_assign' => $this->eachMove($env, $ids, fn (int $move) => $this->reserve($move)),
            'stock.picking.do_unreserve' => $this->eachMove($env, $ids, fn (int $move) => $this->unreserve($move), null),
            'stock.picking.action_confirm' => $this->eachMove($env, $ids, fn (int $move) => $this->confirmMove($move)),
            'stock.backorder.confirmation.process' => $this->validate($this->withContext($env, ['skip_backorder' => true]), $this->pickingsOfWindow($env, $ids)),
            'stock.backorder.confirmation.process_cancel_backorder' => $this->validate($this->withContext($env, ['skip_backorder' => true, 'picking_ids_not_to_backorder' => $this->pickingsOfWindow($env, $ids)]), $this->pickingsOfWindow($env, $ids)),
            'stock.return.picking.create_returns', 'stock.return.picking.action_create_returns' => $this->db->shape->method($model, $method) === null ? self::NOT_MINE : $this->takeBack($env, $ids[0]),
            'stock.quant.action_apply_inventory' => $this->count($env, $ids),
            default => self::NOT_MINE,
        };
    }

    /** @param array<string, mixed> $more */
    private function withContext(FakeOdooEnv $env, array $more): FakeOdooEnv
    {
        return new FakeOdooEnv($env->login, $env->userId, $env->companies, [...$env->context, ...$more], $env->isRoot);
    }

    /** @param list<int> $ids @return list<int> */
    private function pickingsOfWindow(FakeOdooEnv $env, array $ids): array
    {
        return $this->db->value('stock.backorder.confirmation', $ids[0], 'pick_ids') ?: (array) $env->says('button_validate_picking_ids', []);
    }

    /** @param list<int> $pickings */
    private function eachMove(FakeOdooEnv $env, array $pickings, callable $work, ?bool $answer = true): ?bool
    {
        $this->db->demand($env, 'stock.picking', 'w');
        foreach ($pickings as $picking) {
            array_map($work, $this->movesOf($picking));
        }

        return $answer;
    }

    private function confirmMove(int $move): void
    {
        if ($this->db->value('stock.move', $move, 'state') === 'draft') {
            $this->db->set('stock.move', $move, ['state' => 'confirmed']);
            $this->isKept($move) ?: $this->reserve($move);
        }
    }

    private function unreserve(int $move): void
    {
        $row = $this->db->row('stock.move', $move);
        if (in_array($row['state'], self::OPEN, true)) {
            $this->isKept($move) && $this->letGo($row['product_id'], $row['location_id'], $row['quantity']);
            $this->setQuantity($move, 0.0);
        }
    }

    /** @param list<int> $pickings */
    private function cancel(FakeOdooEnv $env, array $pickings): bool
    {
        $this->db->demand($env, 'stock.picking', 'w');
        foreach ($pickings as $picking) {
            if ($this->stateOf($picking) === 'done') {
                throw FakeOdooRefusal::rule("You cannot cancel a stock move that has been set to 'Done'. Create a return in order to reverse the moves which took place.");
            }
            $this->cancelMoves($this->movesOf($picking));
        }

        return true;
    }

    /** @param list<int> $pickings @return true|array<string, mixed> */
    private function validate(FakeOdooEnv $env, array $pickings): bool|array
    {
        $this->db->demand($env, 'stock.picking', 'w');
        $this->db->demandThere($env, 'stock.picking', $pickings);
        $pickings = array_values(array_filter($pickings, fn (int $picking): bool => $this->stateOf($picking) !== 'done'));
        $short = [];
        foreach ($pickings as $picking) {
            $open = array_filter($this->movesOf($picking), fn (int $move): bool => $this->db->value('stock.move', $move, 'state') !== 'cancel');
            $done = $this->takenInHand($open);
            if (array_sum($done) <= 0) {
                throw FakeOdooRefusal::rule($open === []
                    ? 'Please add some items to move.'
                    : 'You cannot validate a transfer if no quantities are reserved. To force the transfer, encode quantities.');
            }
            foreach ($done as $move => $quantity) {
                if ($quantity < $this->db->value('stock.move', $move, 'product_uom_qty')) {
                    $short[] = $picking;
                }
            }
        }
        if ($short !== [] && !$env->says('skip_backorder')) {
            return $this->window('stock.backorder.confirmation', 'Create Backorder?', [
                'allowed_company_ids' => $env->companies, 'button_validate_picking_ids' => $pickings, 'default_show_transfers' => false, 'default_pick_ids' => array_map(static fn (int $picking): array => [4, $picking], array_values(array_unique($short))),
            ]);
        }
        foreach ($pickings as $picking) {
            $this->complete($env, $picking, in_array($picking, (array) $env->says('picking_ids_not_to_backorder', []), true));
        }

        return true;
    }

    /** What leaves: what somebody marked as taken, or, where nobody marked anything, all that is held. @param array<int, int> $moves @return array<int, float> */
    private function takenInHand(array $moves): array
    {
        $isMarked = array_filter($moves, fn (int $move): bool => (bool) $this->db->value('stock.move', $move, 'picked')) !== [];
        $taken = [];
        foreach ($moves as $move) {
            $taken[$move] = !$isMarked || $this->db->value('stock.move', $move, 'picked') ? $this->db->value('stock.move', $move, 'quantity') : 0.0;
        }

        return $taken;
    }

    private function complete(FakeOdooEnv $env, int $picking, bool $isRestDropped): void
    {
        $open = array_filter($this->movesOf($picking), fn (int $move): bool => !in_array($this->db->value('stock.move', $move, 'state'), ['cancel', 'done'], true));
        $later = [];
        foreach ($this->takenInHand($open) as $move => $quantity) {
            $row = $this->db->row('stock.move', $move);
            if ($this->isKept($move)) {
                $this->letGo($row['product_id'], $row['location_id'], $row['quantity']);
            }
            $rest = $row['product_uom_qty'] - $quantity;
            if ($quantity <= 0) {
                $this->db->set('stock.move', $move, ['quantity' => 0.0, 'state' => 'confirmed']);
                $later[] = $move;

                continue;
            }
            $this->shift($row['product_id'], $row['location_id'], $row['location_dest_id'], $quantity);
            $this->db->set('stock.move', $move, ['state' => 'done', 'quantity' => $quantity, 'picked' => true, 'product_uom_qty' => $rest > 0 ? $quantity : $row['product_uom_qty'], 'date' => $this->db->stamp()]);
            if ($rest > 0) {
                $copy = array_diff_key($row, array_flip(['id', 'create_date', 'write_date']));
                $later[] = $this->db->add('stock.move', [...$copy, 'product_uom_qty' => $rest, 'quantity' => 0.0, 'picked' => false, 'state' => 'confirmed']);
            }
            $this->db->app(FakeOdooBooks::class)->goodsMoved($env, $move);
            foreach (['sale_line_id' => 'sale.order.line', 'purchase_line_id' => 'purchase.order.line'] as $link => $lines) {
                if ($row[$link] ?? false) {
                    $this->db->touch(substr($lines, 0, -5), $this->db->value($lines, $row[$link], 'order_id'));
                }
            }
        }
        $this->db->set('stock.picking', $picking, ['date_done' => $this->db->stamp()]);
        if ($later === []) {
            return;
        }
        if ($isRestDropped) {
            $this->cancelMoves($later);

            return;
        }
        $values = array_intersect_key($this->db->row('stock.picking', $picking), array_flip(['picking_type_id', 'partner_id', 'origin', 'location_id', 'location_dest_id']));
        $next = $this->db->create($env->asRoot(), 'stock.picking', [...$values, 'backorder_id' => $picking]);
        foreach ($later as $move) {
            $this->db->set('stock.move', $move, ['picking_id' => $next]);
            $this->reserve($move);
        }
    }

    public function shift(int $product, int $from, int $to, float $quantity): void
    {
        if (!$this->goods()->isCounted($product)) {
            return;
        }
        foreach ([[$from, -$quantity], [$to, $quantity]] as [$place, $difference]) {
            $quant = $this->db->first('stock.quant', static fn (array $row): bool => $row['product_id'] === $product && $row['location_id'] === $place && $row['quantity'] !== 0.0) ?? $this->db->first('stock.quant', ['product_id' => $product, 'location_id' => $place]);
            if ($quant === null) {
                $this->db->add('stock.quant', ['product_id' => $product, 'location_id' => $place, 'quantity' => $difference, 'reserved_quantity' => 0.0, 'in_date' => $this->db->stamp()]);
            } else {
                $this->db->set('stock.quant', $quant, ['quantity' => $this->db->value('stock.quant', $quant, 'quantity') + $difference]);
            }
        }
    }

    // ---- returns ---------------------------------------------------------------------------------------------------

    private function offerReturn(FakeOdooEnv $env, int $window): void
    {
        $picking = $this->db->value('stock.return.picking', $window, 'picking_id') ?: $env->says('active_id');
        if (!$picking || $this->stateOf($picking) !== 'done') {
            throw FakeOdooRefusal::rule('You may only return Done pickings.');
        }
        $this->db->set('stock.return.picking', $window, ['picking_id' => $picking]);
        if ($this->db->ids('stock.return.picking.line', ['wizard_id' => $window]) !== []) {
            return;
        }
        foreach ($this->movesOf($picking) as $move) {
            $row = $this->db->row('stock.move', $move);
            if ($row['state'] !== 'done') {
                continue;
            }
            $back = array_sum(array_map(fn (int $one): float => $this->db->value('stock.move', $one, 'state') === 'cancel' ? 0.0 : $this->db->value('stock.move', $one, 'quantity'), $this->db->ids('stock.move', ['origin_returned_move_id' => $move])));
            // 17.0 offers all that can come back, the later releases nothing until somebody writes a figure.
            $this->db->add('stock.return.picking.line', ['wizard_id' => $window, 'product_id' => $row['product_id'], 'move_id' => $move, 'to_refund' => true, 'quantity' => $this->major() < 18 ? $row['quantity'] - $back : 0.0]);
        }
    }

    /** @return array<string, mixed> */
    private function takeBack(FakeOdooEnv $env, int $window): array
    {
        $this->db->demand($env, 'stock.picking', 'c');
        $picking = $this->db->value('stock.return.picking', $window, 'picking_id');
        $lines = array_filter(
            array_map(fn (int $line): array => $this->db->row('stock.return.picking.line', $line), $this->db->ids('stock.return.picking.line', ['wizard_id' => $window])),
            static fn (array $line): bool => $line['quantity'] > 0,
        );
        if ($lines === []) {
            throw FakeOdooRefusal::rule('Please specify at least one non-zero quantity.');
        }
        $first = $this->db->row('stock.picking', $picking);
        $type = $first['picking_type_id'];
        $warehouse = $this->db->value('stock.picking.type', $type, 'warehouse_id');
        $back = match ($this->db->value('stock.picking.type', $type, 'code')) {
            'outgoing' => $this->db->value('stock.warehouse', $warehouse, 'in_type_id'),
            'incoming' => $this->db->value('stock.warehouse', $warehouse, 'out_type_id'),
            default => $type,
        };
        $made = $this->send(
            $env,
            ['picking_type_id' => $back, 'partner_id' => $first['partner_id'] ?? false, 'origin' => 'Return of ' . $first['name'], 'return_id' => $picking, 'location_id' => $first['location_dest_id'], 'location_dest_id' => $first['location_id']],
            array_map(function (array $line): array {
                $origin = $this->db->row('stock.move', $line['move_id']);

                return [
                    'product_id' => $line['product_id'], 'product_uom_qty' => $line['quantity'], 'origin_returned_move_id' => $line['move_id'], 'to_refund' => $line['to_refund'], 'price_unit' => $origin['price_unit'] ?? 0.0,
                    'sale_line_id' => $origin['sale_line_id'] ?? false, 'purchase_line_id' => $origin['purchase_line_id'] ?? false, 'origin' => $origin['origin'] ?? false,
                ];
            }, array_values($lines)),
        );

        return $this->window('stock.picking', 'Returned Picking', [], $made);
    }

    /** What counts for a line of an order: what left, less what came back and is to be refunded. */
    public function moved(string $link, int $line, string $wayOut): float
    {
        $sum = 0.0;
        foreach ($this->db->ids('stock.move', [$link => $line, 'state' => 'done']) as $move) {
            $row = $this->db->row('stock.move', $move);
            $isBack = (bool) ($row['origin_returned_move_id'] ?? false);
            $isOut = $wayOut === 'customer'
                ? $this->db->value('stock.location', $row['location_dest_id'], 'usage') === 'customer'
                : $this->db->value('stock.location', $row['location_id'], 'usage') === 'supplier';
            $sum += match (true) {
                $isOut && !$isBack => $row['quantity'],
                $isBack && ($row['to_refund'] ?? false) => -$row['quantity'],
                default => 0.0,
            };
        }

        return $sum;
    }

    /** @param list<int> $quants */
    private function count(FakeOdooEnv $env, array $quants): null
    {
        $this->db->demand($env, 'stock.quant', 'w');
        foreach ($quants as $quant) {
            $row = $this->db->row('stock.quant', $quant);
            $this->db->set('stock.quant', $quant, ['quantity' => $row['inventory_quantity'], 'inventory_quantity' => 0.0, 'inventory_quantity_set' => false]);
        }

        return null;
    }
}
