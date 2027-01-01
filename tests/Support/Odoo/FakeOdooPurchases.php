<?php

namespace Tests\Support\Odoo;

/** Orders to suppliers, those that a sale makes by itself among them, and their bills. */
final class FakeOdooPurchases extends FakeOdooApp
{
    private const OPEN = ['purchase', 'done'];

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
        return $this->db->shape->named('purchase.order.line', 'tax_ids', 'taxes_id');
    }

    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        if ($model === 'purchase.order') {
            $company = (int) ($values['company_id'] ?? $env->company());
            $warehouse = $this->db->first('stock.warehouse', ['company_id' => $company]);

            return [
                'name' => isset($values['name']) ? $values['name'] : sprintf('P%05d', $this->db->next('purchase.order')),
                'state' => 'draft', 'company_id' => $company, 'date_order' => $this->db->stamp(), 'date_planned' => $this->db->stamp(), 'user_id' => $env->userId, 'dest_address_id' => false,
                'currency_id' => $this->db->value('res.company', $company, 'currency_id'), 'picking_type_id' => $warehouse === null ? false : $this->db->value('stock.warehouse', $warehouse, 'in_type_id'),
            ];
        }
        if ($model !== 'purchase.order.line' || !isset($values['order_id'])) {
            return [];
        }
        $product = $values['product_id'] ?? false;
        $plain = ['product_qty' => ($values['display_type'] ?? false) ? 0.0 : 1.0, 'discount' => 0.0, 'date_planned' => $this->db->stamp(), 'display_type' => false, 'price_unit' => 0.0, 'name' => false];
        if (!$product || !$this->db->exists('product.product', (int) $product)) {
            return $plain;
        }
        $order = $this->db->row('purchase.order', $values['order_id']);

        return [
            'name' => $this->db->label($env, 'product.product', $product), 'price_unit' => $this->priceOf($env, $product, $order['partner_id'], $order['company_id']),
            $this->taxField() => [[6, 0, $this->books()->taxesOf($product, 'supplier_taxes_id', $order['company_id'])]], $this->db->shape->named('purchase.order.line', 'product_uom_id', 'product_uom') => 1,
        ] + $plain;
    }

    private function priceOf(FakeOdooEnv $env, int $product, int $supplier, int $company): float
    {
        $offer = $this->offers($product, $company, $supplier)[0] ?? null;

        return $offer === null ? $this->db->get($env->asRoot()->in($company), 'product.product', $product, 'standard_price') : $this->db->value('product.supplierinfo', $offer, 'price');
    }

    /** @return list<int> */
    private function offers(int $product, int $company, ?int $supplier = null): array
    {
        $template = $this->goods()->template($product);

        return $this->db->ids('product.supplierinfo', static fn (array $row): bool => ($row['product_tmpl_id'] ?? false) === $template && in_array($row['product_id'] ?? false, [false, $product], true)
            && in_array($row['company_id'] ?? false, [false, $company], true) && ($supplier === null || $row['partner_id'] === $supplier));
    }

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'purchase.order.line') {
            $order = $this->db->value($model, $id, 'order_id');
            $this->db->touch('purchase.order', $order);
            if (in_array($this->db->value('purchase.order', $order, 'state'), self::OPEN, true)) {
                throw new FakeOdooDoesNotKnow('A new line on a confirmed purchase order is not simulated.');
            }
        }
    }

    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
        if ($model !== 'purchase.order.line') {
            return;
        }
        $order = $this->db->value($model, $id, 'order_id');
        if (array_intersect($changed, ['price_unit', 'product_qty', 'discount', $this->taxField()]) !== []) {
            $this->db->touch('purchase.order', $order);
        }
        if (in_array('product_qty', $changed, true) && in_array($this->db->value('purchase.order', $order, 'state'), self::OPEN, true)) {
            throw new FakeOdooDoesNotKnow('A changed quantity on a confirmed purchase order is not simulated.');
        }
    }

    public function beforeDelete(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'purchase.order' && $this->db->value($model, $id, 'state') !== 'cancel') {
            throw FakeOdooRefusal::rule('In order to delete a purchase order, you must cancel it first.');
        }
    }

    // ---- figures ---------------------------------------------------------------------------------------------------

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'purchase.order' => $this->ofOrder($env, $id, $field),
            'purchase.order.line' => $this->ofLine($env, $id, $field),
            default => self::NOT_MINE,
        };
    }

    /** @return list<int> */
    private function lines(int $order): array
    {
        return $this->db->ids('purchase.order.line', ['order_id' => $order]);
    }

    /** @param list<int> $lines @return array<string, mixed> */
    private function reckon(int $order, array $lines): array
    {
        return $this->books()->reckon(
            array_map(fn (int $line): array => ['quantity' => $this->db->value('purchase.order.line', $line, 'product_qty'), 'price' => $this->db->value('purchase.order.line', $line, 'price_unit'), 'discount' => $this->db->value('purchase.order.line', $line, 'discount'), 'taxes' => $this->db->value('purchase.order.line', $line, $this->taxField())], $lines),
            $this->db->value('purchase.order', $order, 'company_id'),
            $this->db->value('purchase.order', $order, 'currency_id'),
        );
    }

    private function ofOrder(FakeOdooEnv $env, int $id, string $field): mixed
    {
        if (in_array($field, ['amount_untaxed', 'amount_tax', 'amount_total'], true)) {
            $sum = $this->reckon($id, $this->lines($id));

            return ['amount_untaxed' => $sum['untaxed'], 'amount_tax' => $sum['tax'], 'amount_total' => $sum['total']][$field];
        }

        return match ($field) {
            'picking_ids' => $this->pickings($id),
            'invoice_ids' => $this->bills($id),
            'invoice_count' => count($this->bills($id)),
            'invoice_status' => $this->invoiceStatus($env, $id),
            'receipt_status' => $this->receiptStatus($id),
            default => self::NOT_MINE,
        };
    }

    /** @return list<int> */
    private function pickings(int $order): array
    {
        $lines = $this->lines($order);

        return array_values(array_unique(array_map(fn (int $move): int => $this->db->value('stock.move', $move, 'picking_id'), $this->db->ids('stock.move', static fn (array $row): bool => in_array($row['purchase_line_id'] ?? false, $lines, true) && ($row['picking_id'] ?? false)))));
    }

    /** @return list<int> */
    private function bills(int $order): array
    {
        $lines = $this->lines($order);
        $bills = array_map(fn (int $line): int => $this->db->value('account.move.line', $line, 'move_id'), $this->db->ids('account.move.line', static fn (array $row): bool => in_array($row['purchase_line_id'] ?? false, $lines, true)));

        return array_values(array_unique($bills));
    }

    private function ofLine(FakeOdooEnv $env, int $id, string $field): mixed
    {
        $row = $this->db->row('purchase.order.line', $id);
        if (in_array($field, ['price_subtotal', 'price_total', 'price_tax'], true)) {
            $line = $this->reckon($row['order_id'], [$id])['lines'][0];

            return ['price_subtotal' => $line['subtotal'], 'price_total' => $line['total'], 'price_tax' => $line['total'] - $line['subtotal']][$field];
        }
        $isMoved = ($row['product_id'] ?? false) && !$this->goods()->isService($this->goods()->template($row['product_id']));

        return match ($field) {
            'product_uom_qty' => $row['product_qty'],
            'qty_received_method' => $isMoved ? 'stock_moves' : (($row['product_id'] ?? false) ? 'manual' : false),
            'qty_received' => $isMoved ? $this->stock()->moved('purchase_line_id', $id, 'supplier') : (float) ($row['qty_received'] ?? $row['qty_received_manual'] ?? 0.0),
            'qty_invoiced' => $this->billed($id),
            'qty_to_invoice' => $this->toBill($env, $id),
            'display_name' => $this->db->value('purchase.order', $row['order_id'], 'name') . ' - ' . strtok((string) $row['name'], "\n"),
            default => self::NOT_MINE,
        };
    }

    private function billed(int $line): float
    {
        return $this->books()->billed($this->db->ids('account.move.line', ['purchase_line_id' => $line]), 'in_refund');
    }

    private function toBill(FakeOdooEnv $env, int $line): float
    {
        $row = $this->db->row('purchase.order.line', $line);
        if (!in_array($this->db->value('purchase.order', $row['order_id'], 'state'), self::OPEN, true) || !($row['product_id'] ?? false)) {
            return 0.0;
        }
        $isOnOrder = $this->db->get($env, 'product.template', $this->goods()->template($row['product_id']), 'purchase_method') === 'purchase';

        return ($isOnOrder ? $row['product_qty'] : $this->ofLine($env, $line, 'qty_received')) - $this->billed($line);
    }

    private function invoiceStatus(FakeOdooEnv $env, int $order): string
    {
        $isLeft = array_filter($this->lines($order), fn (int $line): bool => abs($this->toBill($env, $line)) > 1e-9) !== [];

        return match (true) {
            !in_array($this->db->value('purchase.order', $order, 'state'), self::OPEN, true) => 'no',
            $isLeft => 'to invoice',
            $this->bills($order) !== [] => 'invoiced',
            default => 'no',
        };
    }

    private function receiptStatus(int $order): string|false
    {
        $states = array_map(fn (int $picking): string => $this->db->raw('stock.picking', $picking, 'state'), $this->pickings($order));

        return match (true) {
            $states === [] || array_diff($states, ['cancel']) === [] => false,
            array_diff($states, ['done', 'cancel']) === [] => 'full',
            in_array('done', $states, true) => 'partial',
            default => 'pending',
        };
    }

    // ---- what is done with an order --------------------------------------------------------------------------------

    /** One request for each supplier of the sale, which nobody has confirmed yet. @param array<int, float> $wanted line of the sale => pieces */
    public function askSupplier(FakeOdooEnv $env, int $sale, array $wanted): void
    {
        $order = $this->db->row('sale.order', $sale);
        $root = $env->asRoot()->in($order['company_id']);
        $asked = [];
        foreach ($wanted as $line => $quantity) {
            $product = $this->db->value('sale.order.line', $line, 'product_id');
            $offer = $this->offers($product, $order['company_id'])[0] ?? throw FakeOdooRefusal::rule('There is no matching vendor price to generate the purchase order for product ' . $this->db->label($env, 'product.product', $product) . ' (no vendor defined, minimum quantity not reached, dates not valid, ...). Go on the product form and complete the list of vendors.');
            $asked[$this->db->value('product.supplierinfo', $offer, 'partner_id')][] = [0, 0, ['product_id' => $product, 'product_qty' => $quantity, 'sale_line_id' => $line]];
        }
        foreach ($asked as $supplier => $lines) {
            $open = $this->db->first('purchase.order', static fn (array $row): bool => $row['partner_id'] === $supplier && $row['state'] === 'draft' && ($row['origin'] ?? false) === $order['name']);
            if ($open !== null) {
                $this->db->write($root, 'purchase.order', [$open], ['order_line' => $lines]);

                continue;
            }
            $this->db->create($root, 'purchase.order', [
                'partner_id' => $supplier, 'origin' => $order['name'], 'company_id' => $order['company_id'], 'user_id' => false, 'dest_address_id' => $order['partner_shipping_id'],
                'picking_type_id' => $this->stock()->dropshipType($order['company_id']), 'order_line' => $lines,
            ]);
        }
    }

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return $model !== 'purchase.order' ? self::NOT_MINE : match ($method) {
            'button_confirm' => $this->confirm($env, $ids),
            'button_cancel' => $this->cancel($env, $ids),
            'button_draft' => $this->backToDraft($env, $ids),
            'action_create_invoice' => $this->bill($env, $ids),
            default => self::NOT_MINE,
        };
    }

    /** @param list<int> $ids */
    private function confirm(FakeOdooEnv $env, array $ids): bool
    {
        $this->db->demand($env, 'purchase.order', 'w');
        foreach ($ids as $id) {
            $row = $this->db->row('purchase.order', $id);
            if (!in_array($row['state'], ['draft', 'sent'], true)) {
                continue;
            }
            $this->db->set('purchase.order', $id, ['state' => 'purchase', 'date_approve' => $this->db->stamp()]);
            $moves = [];
            foreach ($this->lines($id) as $line) {
                $wanted = $this->db->row('purchase.order.line', $line);
                if (($wanted['product_id'] ?? false) && !$this->goods()->isService($this->goods()->template($wanted['product_id'])) && $wanted['product_qty'] > 0) {
                    $moves[] = ['product_id' => $wanted['product_id'], 'product_uom_qty' => $wanted['product_qty'], 'price_unit' => $wanted['price_unit'], 'purchase_line_id' => $line, 'sale_line_id' => $wanted['sale_line_id'] ?? false, 'origin' => $row['name']];
                }
            }
            if ($moves === []) {
                continue;
            }
            $isStraight = $this->db->value('stock.picking.type', $row['picking_type_id'], 'code') === 'dropship';
            $this->stock()->send($env->in($row['company_id']), ['picking_type_id' => $row['picking_type_id'], 'partner_id' => $isStraight && $this->major() >= 18 ? $row['dest_address_id'] : $row['partner_id'], 'origin' => $row['name']], $moves);
        }

        return true;
    }

    /** @param list<int> $ids */
    private function cancel(FakeOdooEnv $env, array $ids): null
    {
        $this->db->demand($env, 'purchase.order', 'w');
        foreach ($ids as $id) {
            $name = $this->db->value('purchase.order', $id, 'name');
            $pickings = $this->pickings($id);
            $isReceived = array_filter($pickings, fn (int $picking): bool => $this->db->raw('stock.picking', $picking, 'state') === 'done') !== [];
            if ($isReceived && $this->major() < 19) {
                throw FakeOdooRefusal::rule($this->major() < 18 ? "Unable to cancel purchase order {$name} as some receptions have already been done." : "Unable to cancel purchase order(s): {$name} since they have receipts that are already done.");
            }
            if (array_filter($this->bills($id), fn (int $bill): bool => !in_array($this->db->value('account.move', $bill, 'state'), ['draft', 'cancel'], true)) !== []) {
                throw FakeOdooRefusal::rule($this->major() < 18 ? 'Unable to cancel this purchase order. You must first cancel the related vendor bills.' : "Unable to cancel purchase order(s): {$name}. You must first cancel their related vendor bills.");
            }
            foreach ($pickings as $picking) {
                if ($this->db->raw('stock.picking', $picking, 'state') !== 'done') {
                    $this->stock()->cancelMoves($this->stock()->movesOf($picking));
                }
            }
            $this->db->set('purchase.order', $id, ['state' => 'cancel']);
        }

        return null;
    }

    /** @param list<int> $ids @return array<never, never> */
    private function backToDraft(FakeOdooEnv $env, array $ids): object
    {
        $this->db->demand($env, 'purchase.order', 'w');
        array_map(fn (int $id) => $this->db->set('purchase.order', $id, ['state' => 'draft']), $ids);

        return (object) [];
    }

    /** @param list<int> $ids @return array<string, mixed> */
    private function bill(FakeOdooEnv $env, array $ids): array
    {
        $this->db->demand($env, 'account.move', 'c');
        $made = [];
        foreach ($ids as $id) {
            $order = $this->db->row('purchase.order', $id);
            $lines = [];
            foreach ($this->lines($id) as $line) {
                $quantity = $this->toBill($env, $line);
                if (abs($quantity) > 1e-9) {
                    $row = $this->db->row('purchase.order.line', $line);
                    $lines[] = [0, 0, [
                        'product_id' => $row['product_id'], 'name' => $row['name'], 'quantity' => $quantity, 'price_unit' => $row['price_unit'], 'discount' => $row['discount'], 'purchase_line_id' => $line,
                        'tax_ids' => [[6, 0, $row[$this->taxField()] ?? []]], 'analytic_distribution' => $row['analytic_distribution'] ?? false,
                    ]];
                }
            }
            // 19.0 makes an empty draft where the others say no.
            if ($lines === [] && $this->major() < 19) {
                throw FakeOdooRefusal::rule('There is no invoiceable line. If a product has a control policy based on received quantity, please make sure that a quantity has been received.');
            }
            $made[] = $this->db->create($env->asRoot()->in($order['company_id']), 'account.move', [
                'move_type' => 'in_invoice', 'partner_id' => $order['partner_id'], 'company_id' => $order['company_id'], 'currency_id' => $order['currency_id'], 'invoice_origin' => $order['name'],
                'ref' => ($order['partner_ref'] ?? false) ?: ($this->major() >= 19 ? false : ''), 'invoice_line_ids' => $lines,
            ]);
        }

        return $this->window('account.move', 'Bills', ['default_move_type' => 'in_invoice'], count($made) === 1 ? $made[0] : false);
    }
}
