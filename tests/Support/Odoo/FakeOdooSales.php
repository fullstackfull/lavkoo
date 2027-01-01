<?php

namespace Tests\Support\Odoo;

/** Orders of customers, and the window that makes their invoice. */
final class FakeOdooSales extends FakeOdooApp
{
    private const TOTALS = ['amount_untaxed', 'amount_tax', 'amount_total'];

    private function goods(): FakeOdooCatalogue
    {
        return $this->db->app(FakeOdooCatalogue::class);
    }

    private function stock(): FakeOdooStock
    {
        return $this->db->app(FakeOdooStock::class);
    }

    private function books(): FakeOdooBooks
    {
        return $this->db->app(FakeOdooBooks::class);
    }

    private function taxField(): string
    {
        return $this->db->shape->named('sale.order.line', 'tax_ids', 'tax_id');
    }

    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        if ($model === 'sale.order') {
            $company = (int) ($values['company_id'] ?? $env->company());
            $list = $values['pricelist_id'] ?? $this->db->first('product.pricelist', ['company_id' => $company]) ?? false;
            $partner = $values['partner_id'] ?? false;

            return [
                'name' => isset($values['name']) ? $values['name'] : sprintf('S%05d', $this->db->next('sale.order')),
                'state' => 'draft', 'company_id' => $company, 'date_order' => $this->db->stamp(), 'picking_policy' => 'direct', 'locked' => false, 'user_id' => $env->userId, 'team_id' => false,
                'warehouse_id' => $this->db->first('stock.warehouse', ['company_id' => $company]) ?? false, 'partner_invoice_id' => $partner, 'partner_shipping_id' => $partner, 'pricelist_id' => $list,
                'currency_id' => $list ? $this->db->value('product.pricelist', $list, 'currency_id') : $this->db->value('res.company', $company, 'currency_id'),
            ];
        }
        if ($model !== 'sale.order.line' || !isset($values['order_id'])) {
            return $model === 'sale.advance.payment.inv' ? ['advance_payment_method' => 'delivered', 'sale_order_ids' => array_values((array) $env->says('active_ids', []))] : [];
        }

        return $this->lineDefaults($env, $values);
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function lineDefaults(FakeOdooEnv $env, array $values): array
    {
        $product = $values['product_id'] ?? false;
        $plain = ['sequence' => 10, 'discount' => 0.0, 'display_type' => false];
        if (!$product || !$this->db->exists('product.product', (int) $product)) {
            return $plain + ['name' => ($values['display_type'] ?? false) ? null : false, 'price_unit' => 0.0, 'product_uom_qty' => ($values['display_type'] ?? false) ? 0.0 : 1.0];
        }
        $order = $this->db->row('sale.order', $values['order_id']);
        $quantity = (float) ($values['product_uom_qty'] ?? 1.0);

        return $plain + [
            'name' => $this->db->label($env, 'product.product', $product), 'product_uom_qty' => 1.0, $this->db->shape->named('sale.order.line', 'product_uom_id', 'product_uom') => 1,
            'price_unit' => $this->goods()->price($env->asRoot()->in($order['company_id']), $product, $order['pricelist_id'], $quantity),
            $this->taxField() => [[6, 0, $this->books()->taxesOf($product, 'taxes_id', $order['company_id'])]],
        ];
    }

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model !== 'sale.order.line') {
            return;
        }
        $order = $this->db->value($model, $id, 'order_id');
        $this->db->touch('sale.order', $order);
        if ($this->db->value('sale.order', $order, 'state') === 'sale') {
            $this->hand($env, $order, [$id]);
        }
    }

    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
        if ($model !== 'sale.order.line') {
            return;
        }
        $order = $this->db->value($model, $id, 'order_id');
        if (array_intersect($changed, ['price_unit', 'product_uom_qty', 'discount', $this->taxField()]) !== []) {
            $this->db->touch('sale.order', $order);
        }
        if (in_array('product_uom_qty', $changed, true) && $this->db->value('sale.order', $order, 'state') === 'sale') {
            $this->followQuantity($env, $order, $id);
        }
    }

    private function followQuantity(FakeOdooEnv $env, int $order, int $line): void
    {
        $done = 0.0;
        $open = null;
        foreach ($this->db->ids('stock.move', ['sale_line_id' => $line]) as $move) {
            $row = $this->db->row('stock.move', $move);
            if ($row['origin_returned_move_id'] ?? false) {
                continue;
            }
            $done += $row['state'] === 'done' ? $row['quantity'] : 0.0;
            $open = in_array($row['state'], ['done', 'cancel'], true) ? $open : $move;
        }
        $left = $this->db->value('sale.order.line', $line, 'product_uom_qty') - $done;
        if ($open !== null) {
            $left > 0 ? $this->stock()->follow($env, $open, $left) : $this->stock()->cancelMoves([$open]);
        } elseif ($left > 0) {
            $this->hand($env, $order, [$line], $left);
        }
    }

    public function beforeDelete(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'sale.order' && !in_array($this->db->value($model, $id, 'state'), ['draft', 'cancel'], true)) {
            throw FakeOdooRefusal::rule('You can not delete a sent quotation or a confirmed sales order. You must first cancel it.');
        }
        if ($model === 'sale.order.line' && $this->db->value('sale.order', $this->db->value($model, $id, 'order_id'), 'state') === 'sale' && !$this->db->value($model, $id, 'display_type')) {
            throw FakeOdooRefusal::rule("Once a sales order is confirmed, you can't remove one of its lines (we need to track if something gets invoiced or delivered).\nSet the quantity to 0 instead.");
        }
    }

    // ---- figures ---------------------------------------------------------------------------------------------------

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'sale.order' => $this->ofOrder($env, $id, $field),
            'sale.order.line' => $this->ofLine($env, $id, $field),
            'sale.advance.payment.inv' => $field === 'company_id' ? $this->companyOfWindow($id) : self::NOT_MINE,
            default => self::NOT_MINE,
        };
    }

    private function companyOfWindow(int $window): int|false
    {
        $orders = $this->db->value('sale.advance.payment.inv', $window, 'sale_order_ids') ?: [];

        return $orders === [] ? false : $this->db->value('sale.order', $orders[0], 'company_id');
    }

    /** @return list<int> */
    private function lines(int $order): array
    {
        return $this->db->ids('sale.order.line', ['order_id' => $order]);
    }

    /** @param list<int> $lines @return array<string, mixed> */
    private function reckon(int $order, array $lines): array
    {
        return $this->books()->reckon(
            array_map(fn (int $line): array => ['quantity' => $this->db->value('sale.order.line', $line, 'product_uom_qty'), 'price' => $this->db->value('sale.order.line', $line, 'price_unit'), 'discount' => $this->db->value('sale.order.line', $line, 'discount'), 'taxes' => $this->db->value('sale.order.line', $line, $this->taxField())], $lines),
            $this->db->value('sale.order', $order, 'company_id'),
            $this->db->value('sale.order', $order, 'currency_id'),
        );
    }

    private function ofOrder(FakeOdooEnv $env, int $id, string $field): mixed
    {
        if (in_array($field, self::TOTALS, true)) {
            $sum = $this->reckon($id, $this->lines($id));

            return ['amount_untaxed' => $sum['untaxed'], 'amount_tax' => $sum['tax'], 'amount_total' => $sum['total']][$field];
        }

        return match ($field) {
            'picking_ids' => $this->pickings($id),
            'invoice_ids' => $this->invoices($id),
            'invoice_count' => count($this->invoices($id)),
            'invoice_status' => $this->invoiceStatus($env, $id),
            'delivery_status' => $this->deliveryStatus($id),
            'purchase_order_count' => count(array_unique(array_map(fn (int $line): int => $this->db->value('purchase.order.line', $line, 'order_id'), $this->db->ids('purchase.order.line', fn (array $row): bool => in_array($row['sale_line_id'] ?? false, $this->lines($id), true))))),
            default => self::NOT_MINE,
        };
    }

    /** @return list<int> newest first, as the real one answers */
    public function pickings(int $order): array
    {
        $lines = $this->lines($order);
        $pickings = array_map(fn (int $move): int => $this->db->value('stock.move', $move, 'picking_id'), $this->db->ids('stock.move', static fn (array $row): bool => in_array($row['sale_line_id'] ?? false, $lines, true) && ($row['picking_id'] ?? false)));
        rsort($pickings);

        return array_values(array_unique($pickings));
    }

    /** @return list<int> */
    private function invoiceLines(int $line): array
    {
        return $this->db->ids('account.move.line', static fn (array $row): bool => in_array($line, $row['sale_line_ids'] ?? [], true));
    }

    /** @return list<int> */
    private function invoices(int $order): array
    {
        $found = [];
        foreach ($this->lines($order) as $line) {
            array_push($found, ...array_map(fn (int $one): int => $this->db->value('account.move.line', $one, 'move_id'), $this->invoiceLines($line)));
        }
        $found = array_values(array_unique($found));
        rsort($found);

        return $found;
    }

    private function ofLine(FakeOdooEnv $env, int $id, string $field): mixed
    {
        $row = $this->db->row('sale.order.line', $id);
        if (in_array($field, ['price_subtotal', 'price_total', 'price_tax'], true)) {
            $line = $this->reckon($row['order_id'], [$id])['lines'][0];

            return ['price_subtotal' => $line['subtotal'], 'price_total' => $line['total'], 'price_tax' => $line['total'] - $line['subtotal']][$field];
        }
        $product = $row['product_id'] ?? false;

        return match ($field) {
            'invoice_lines' => $this->invoiceLines($id),
            'qty_delivered_method' => $product && !$this->goods()->isService($this->goods()->template($product)) ? 'stock_move' : 'manual',
            'qty_delivered' => $product && !$this->goods()->isService($this->goods()->template($product)) ? $this->stock()->moved('sale_line_id', $id, 'customer') : ($row['qty_delivered'] ?? 0.0),
            'qty_invoiced' => $this->books()->billed($this->invoiceLines($id), 'out_refund'),
            'qty_to_invoice' => $this->toInvoice($env, $id),
            'invoice_status' => $this->lineStatus($env, $id),
            'product_template_id' => $product ? $this->goods()->template($product) : false,
            'display_name' => $this->db->value('sale.order', $row['order_id'], 'name') . ' - ' . strtok((string) $row['name'], "\n") . $this->customerCode($row['order_id']),
            default => self::NOT_MINE,
        };
    }

    private function customerCode(int $order): string
    {
        $code = $this->db->value('res.partner', $this->db->value('sale.order', $order, 'partner_id'), 'ref');

        return $code ? " ({$code})" : '';
    }

    private function toInvoice(FakeOdooEnv $env, int $line): float
    {
        $row = $this->db->row('sale.order.line', $line);
        if ($this->db->value('sale.order', $row['order_id'], 'state') !== 'sale' || ($row['display_type'] ?? false) || !($row['product_id'] ?? false)) {
            return 0.0;
        }
        $isOnDelivery = $this->db->value('product.template', $this->goods()->template($row['product_id']), 'invoice_policy') === 'delivery';

        return ($isOnDelivery ? $this->db->get($env, 'sale.order.line', $line, 'qty_delivered') : $row['product_uom_qty']) - $this->ofLine($env, $line, 'qty_invoiced');
    }

    private function lineStatus(FakeOdooEnv $env, int $line): string
    {
        $row = $this->db->row('sale.order.line', $line);
        $invoiced = $this->ofLine($env, $line, 'qty_invoiced');
        $isOnOrder = ($row['product_id'] ?? false) && $this->db->value('product.template', $this->goods()->template($row['product_id']), 'invoice_policy') !== 'delivery';

        return match (true) {
            $this->db->value('sale.order', $row['order_id'], 'state') !== 'sale' || ($row['display_type'] ?? false) => 'no',
            abs($this->toInvoice($env, $line)) > 1e-9 => 'to invoice',
            $isOnOrder && $row['product_uom_qty'] >= 0 && $this->db->get($env, 'sale.order.line', $line, 'qty_delivered') > $row['product_uom_qty'] => 'upselling',
            $invoiced >= $row['product_uom_qty'] => 'invoiced',
            default => 'no',
        };
    }

    private function invoiceStatus(FakeOdooEnv $env, int $order): string
    {
        $states = array_map(fn (int $line): string => $this->lineStatus($env, $line), array_filter($this->lines($order), fn (int $line): bool => !$this->db->value('sale.order.line', $line, 'display_type')));

        return match (true) {
            $this->db->value('sale.order', $order, 'state') !== 'sale' || $states === [] => 'no',
            in_array('to invoice', $states, true) => 'to invoice',
            array_diff($states, ['invoiced']) === [] => 'invoiced',
            array_diff($states, ['invoiced', 'upselling']) === [] => 'upselling',
            default => 'no',
        };
    }

    private function deliveryStatus(int $order): string|false
    {
        $states = array_map(fn (int $picking): string => $this->db->raw('stock.picking', $picking, 'state'), $this->pickings($order));

        return match (true) {
            $states === [] => false,
            array_diff($states, ['cancel']) === [] => $this->major() >= 19 ? 'cancel' : false,
            array_diff($states, ['done', 'cancel']) === [] => 'full',
            in_array('done', $states, true) => 'partial',
            default => 'pending',
        };
    }

    // ---- what is done with an order --------------------------------------------------------------------------------

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return match ("{$model}.{$method}") {
            'sale.order.action_confirm' => $this->confirm($env, $ids),
            'sale.order.action_cancel' => $this->askToCancel($env, $ids),
            'sale.order.action_draft' => $this->setState($env, $ids, 'draft', ['cancel', 'sent']),
            'sale.order.action_quotation_sent' => $this->setState($env, $ids, 'sent', ['draft'], null),
            'sale.order.action_lock' => $this->lock($env, $ids, true),
            'sale.order.action_unlock' => $this->lock($env, $ids, false),
            'sale.order.cancel.action_cancel' => $this->cancel($env, [$this->db->value('sale.order.cancel', $ids[0], 'order_id')]),
            'sale.advance.payment.inv.create_invoices' => $this->invoice($env, $ids[0]),
            default => self::NOT_MINE,
        };
    }

    /** @param list<int> $ids */
    private function lock(FakeOdooEnv $env, array $ids, bool $isLocked): ?bool
    {
        $this->db->demand($env, 'sale.order', 'w');
        array_map(fn (int $id) => $this->db->set('sale.order', $id, ['locked' => $isLocked]), $ids);

        return null;
    }

    /** @param list<int> $ids @param list<string> $from */
    private function setState(FakeOdooEnv $env, array $ids, string $state, array $from, ?bool $answer = true): ?bool
    {
        $this->db->demand($env, 'sale.order', 'w');
        foreach ($ids as $id) {
            if (in_array($this->db->value('sale.order', $id, 'state'), $from, true)) {
                $this->db->set('sale.order', $id, ['state' => $state]);
            }
        }

        return $answer;
    }

    /** @param list<int> $ids */
    private function confirm(FakeOdooEnv $env, array $ids): bool
    {
        $this->db->demand($env, 'sale.order', 'w');
        $wrong = array_filter($ids, fn (int $id): bool => !in_array($this->db->value('sale.order', $id, 'state'), ['draft', 'sent'], true));
        if ($wrong !== []) {
            throw FakeOdooRefusal::rule($this->major() < 18
                ? 'The following orders are not in a state requiring confirmation: ' . implode(', ', array_map(fn (int $id): string => $this->db->value('sale.order', $id, 'name'), $wrong))
                : 'Some orders are not in a state requiring confirmation.');
        }
        foreach ($ids as $id) {
            $this->db->set('sale.order', $id, ['state' => 'sale', 'date_order' => $this->db->stamp()]);
            $this->hand($env, $id, $this->lines($id));
        }

        return true;
    }

    /** The goods of these lines are asked of the shelf, or of the supplier who sends them. @param list<int> $lines */
    private function hand(FakeOdooEnv $env, int $order, array $lines, ?float $quantity = null): void
    {
        $row = $this->db->row('sale.order', $order);
        $moves = [];
        $bought = [];
        foreach ($lines as $line) {
            $wanted = $this->db->row('sale.order.line', $line);
            $product = $wanted['product_id'] ?? false;
            if (!$product || $this->goods()->isService($this->goods()->template($product)) || $wanted['product_uom_qty'] <= 0) {
                continue;
            }
            if ($this->isSentBySupplier($product, $wanted)) {
                $bought[$line] = $quantity ?? $wanted['product_uom_qty'];

                continue;
            }
            $moves[] = ['product_id' => $product, 'product_uom_qty' => $quantity ?? $wanted['product_uom_qty'], 'sale_line_id' => $line, 'origin' => $row['name']];
        }
        if ($moves !== []) {
            $this->deliver($env, $row, $moves);
        }
        if ($bought !== []) {
            $this->db->app(FakeOdooPurchases::class)->askSupplier($env, $order, $bought);
        }
    }

    /** @param array<string, mixed> $wanted */
    private function isSentBySupplier(int $product, array $wanted): bool
    {
        $routes = [...$this->db->value('product.template', $this->goods()->template($product), 'route_ids'), ...($wanted['route_ids'] ?? []), $wanted['route_id'] ?? false];
        foreach (array_filter($routes) as $route) {
            if ($this->db->value('stock.route', $route, 'name') === 'Dropship') {
                return true;
            }
            throw new FakeOdooDoesNotKnow('Of the routes only the one from supplier to customer is simulated.');
        }

        return false;
    }

    /** @param array<string, mixed> $order @param list<array<string, mixed>> $moves */
    private function deliver(FakeOdooEnv $env, array $order, array $moves): void
    {
        foreach ($this->pickings($order['id']) as $picking) {
            if (in_array($this->db->raw('stock.picking', $picking, 'state'), ['confirmed', 'assigned'], true) && $this->db->raw('stock.picking', $picking, 'picking_type_code') === 'outgoing') {
                foreach ($moves as $move) {
                    $this->stock()->startMove($env->in($order['company_id']), ['picking_id' => $picking, ...$move]);
                }

                return;
            }
        }
        $type = $this->db->value('stock.warehouse', $order['warehouse_id'], 'out_type_id');
        $this->stock()->send($env->in($order['company_id']), ['picking_type_id' => $type, 'partner_id' => $order['partner_shipping_id'], 'origin' => $order['name']], $moves);
    }

    /** @param list<int> $ids @return true|array<string, mixed> */
    private function askToCancel(FakeOdooEnv $env, array $ids): bool|array
    {
        $isOnlyAsking = $this->major() < 19 && !$env->says('disable_cancel_warning') && array_filter($ids, fn (int $id): bool => $this->db->value('sale.order', $id, 'state') !== 'draft') !== [];

        return $isOnlyAsking ? $this->window('sale.order.cancel', 'Cancel Sales Order', ['default_order_id' => $ids[0]]) : $this->cancel($env, $ids);
    }

    /** @param list<int> $ids */
    private function cancel(FakeOdooEnv $env, array $ids): bool
    {
        $this->db->demand($env, 'sale.order', 'w');
        foreach ($ids as $id) {
            if ($this->db->value('sale.order', $id, 'locked')) {
                throw FakeOdooRefusal::rule('You cannot cancel a locked order. Please unlock it first.');
            }
            foreach ($this->pickings($id) as $picking) {
                if ($this->db->raw('stock.picking', $picking, 'state') !== 'done' && $this->db->raw('stock.picking', $picking, 'picking_type_code') !== 'dropship') {
                    $this->stock()->cancelMoves($this->stock()->movesOf($picking));
                }
            }
            foreach ($this->invoices($id) as $invoice) {
                if ($this->db->value('account.move', $invoice, 'state') === 'draft') {
                    $this->db->set('account.move', $invoice, ['state' => 'cancel']);
                }
            }
            $this->db->set('sale.order', $id, ['state' => 'cancel']);
        }

        return true;
    }

    /** @return array<string, mixed>|null */
    private function invoice(FakeOdooEnv $env, int $window): ?array
    {
        $this->db->demand($env, 'account.move', 'c');
        if ($this->db->value('sale.advance.payment.inv', $window, 'advance_payment_method') !== 'delivered') {
            throw new FakeOdooDoesNotKnow('An invoice of a down payment is not simulated.');
        }
        $groups = [];
        foreach ($this->db->value('sale.advance.payment.inv', $window, 'sale_order_ids') as $order) {
            $row = $this->db->row('sale.order', $order);
            $groups["{$row['company_id']} {$row['partner_invoice_id']} {$row['currency_id']}"][] = $order;
        }
        $made = [];
        foreach ($groups as $orders) {
            $made[] = $this->invoiceOf($env, $orders);
        }

        // The releases before 19.0 give nothing back, which over XML-RPC is a fault although the invoice is there.
        return $this->major() < 19 ? null : $this->window('account.move', 'Invoices', ['default_move_type' => 'out_invoice'], count($made) === 1 ? $made[0] : false);
    }

    /** @param list<int> $orders */
    private function invoiceOf(FakeOdooEnv $env, array $orders): int
    {
        $lines = [];
        $total = 0.0;
        foreach ($orders as $order) {
            $notes = [];
            foreach ($this->lines($order) as $line) {
                $row = $this->db->row('sale.order.line', $line);
                if ($row['display_type'] ?? false) {
                    $notes[] = [0, 0, ['display_type' => $row['display_type'], 'name' => $row['name'], 'sale_line_ids' => [[6, 0, [$line]]]]];

                    continue;
                }
                $quantity = $this->toInvoice($env, $line);
                if (abs($quantity) > 1e-9) {
                    $total += $quantity * $row['price_unit'];
                    array_push($lines, ...$notes);
                    $notes = [];
                    $lines[] = [0, 0, [
                        'product_id' => $row['product_id'], 'name' => $row['name'], 'quantity' => $quantity, 'price_unit' => $row['price_unit'], 'discount' => $row['discount'],
                        'tax_ids' => [[6, 0, $row[$this->taxField()] ?? []]], 'sale_line_ids' => [[6, 0, [$line]]], 'analytic_distribution' => $row['analytic_distribution'] ?? false,
                    ]];
                }
            }
            $lines === [] ?: array_push($lines, ...$notes);
        }
        if ($lines === []) {
            throw FakeOdooRefusal::rule("Cannot create an invoice. No items are available to invoice.\n\nTo resolve this issue, please ensure that:\n   • The products have been delivered before attempting to invoice them.\n   • The invoicing policy of the product is configured correctly.\n\nIf you want to invoice based on ordered quantities instead:\n   • For consumable or storable products, open the product, go to the 'General Information' tab and change the 'Invoicing Policy' from 'Delivered Quantities' to 'Ordered Quantities'.");
        }
        $first = $this->db->row('sale.order', $orders[0]);
        $names = static fn (array $texts): string => implode(', ', array_filter(array_unique($texts)));
        $isBack = $total < 0;
        if ($isBack) {
            $lines = array_map(static fn (array $line): array => isset($line[2]['quantity']) ? [0, 0, ['quantity' => -$line[2]['quantity']] + $line[2]] : $line, $lines);
        }

        return $this->db->create($env->asRoot()->in($first['company_id']), 'account.move', [
            'move_type' => $isBack ? 'out_refund' : 'out_invoice', 'partner_id' => $first['partner_invoice_id'], 'company_id' => $first['company_id'], 'currency_id' => $first['currency_id'],
            'ref' => $names(array_map(fn (int $order): string => (string) ($this->db->value('sale.order', $order, 'client_order_ref') ?: ''), $orders)),
            'invoice_origin' => $names(array_map(fn (int $order): string => $this->db->value('sale.order', $order, 'name'), $orders)), 'invoice_line_ids' => $lines,
        ]);
    }
}
