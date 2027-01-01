<?php

namespace Tests\Support\Odoo;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Request;
use Psr\Http\Message\ResponseInterface;

/**
 * The Odoo in memory with what purchases need: an order counts its lines and makes them, a bill adds its tax. The sums and the states are those the laboratory wrote down
 * (`docs/odoo/lab/19.0.md`); nothing else of a real server is claimed.
 */
class OdooThatBuys extends OdooInMemory
{
    private const MANY2ONE = ['partner_id' => 'res.partner', 'company_id' => 'res.company', 'currency_id' => 'res.currency', 'picking_type_id' => 'stock.picking.type', 'dest_address_id' => 'res.partner',
        'product_id' => 'product.product', 'order_id' => 'purchase.order', 'sale_line_id' => 'sale.order.line', 'purchase_line_id' => 'purchase.order.line', 'journal_id' => 'account.journal',
        'reversed_entry_id' => 'account.move', 'fiscal_position_id' => 'account.fiscal.position', 'partner_shipping_id' => 'res.partner', 'origin_returned_move_id' => 'stock.move'];

    public function __construct(string $host)
    {
        parent::__construct($host);
        $amounts = ['amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual', 'product_qty', 'price_unit', 'quantity'];
        foreach ([
            'res.currency' => ['name', 'active'],
            'product.product' => ['name'],
            'sale.order' => ['name', 'partner_shipping_id', 'company_id'],
            'sale.order.line' => ['name', 'company_id'],
            'stock.picking.type' => ['code', 'company_id'],
            'stock.move' => ['purchase_line_id', 'state', 'quantity', 'date', 'origin_returned_move_id', 'company_id'],
            'purchase.order' => ['partner_id', 'company_id', 'currency_id', 'picking_type_id', 'dest_address_id', 'origin', 'partner_ref', 'state', 'amount_untaxed', 'amount_total', 'order_line'],
            'purchase.order.line' => ['order_id', 'company_id', 'currency_id', 'product_id', 'product_qty', 'price_unit', 'sale_line_id', 'state', 'display_type', 'name'],
            'account.move' => ['move_type', 'partner_id', 'company_id', 'currency_id', 'journal_id', 'ref', 'invoice_date', 'invoice_date_due', 'invoice_origin', 'reversed_entry_id', 'fiscal_position_id', 'state', 'payment_state',
                'amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual', 'invoice_line_ids'],
            'account.move.line' => ['name', 'quantity', 'price_unit', 'product_id', 'purchase_line_id', 'tax_ids'],
        ] as $model => $fields) {
            $this->shapes[$model] = ['id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime']];
            foreach ($fields as $field) {
                $this->shapes[$model][$field] = match (true) {
                    isset(self::MANY2ONE[$field]) => ['type' => 'many2one', 'relation' => self::MANY2ONE[$field]],
                    $field === 'order_line' => ['type' => 'one2many', 'relation' => 'purchase.order.line'],
                    $field === 'invoice_line_ids' => ['type' => 'one2many', 'relation' => 'account.move.line'],
                    $field === 'tax_ids' => ['type' => 'many2many', 'relation' => 'account.tax'],
                    in_array($field, $amounts, true) => ['type' => 'float'],
                    default => ['type' => 'char'],
                };
            }
        }
        foreach (['purchase.order.button_confirm' => 'purchase', 'purchase.order.button_cancel' => 'cancel', 'account.move.action_post' => 'posted'] as $method => $state) {
            $model = substr($method, 0, strrpos($method, '.'));
            $this->methods[$method] = static fn (self $odoo, array $ids): bool => array_map(static fn (int $id): int => $odoo->put($model, ['state' => $state], $id), $ids) !== [];
        }
    }

    /** Odoo names a currency by its code. */
    protected function answer(Request $request): mixed
    {
        return parent::answer($request)->then(static fn (ResponseInterface $answer): ResponseInterface => $answer->withBody(Utils::streamFor(str_replace('"Named 3"', '"SAR"', (string) $answer->getBody()))));
    }

    public function put(string $model, array $values, ?int $id = null): int
    {
        $lines = array_column($values['order_line'] ?? $values['invoice_line_ids'] ?? [], 2);
        $isNew = $id === null || !isset($this->records[$model][$id]);
        if ($isNew && in_array($model, ['purchase.order', 'account.move'], true)) {
            $net = array_sum(array_map(static fn (array $line): float => ($line['product_qty'] ?? $line['quantity']) * $line['price_unit'], $lines));
            $tax = array_sum(array_map(fn (array $line): float => $line['quantity'] * $line['price_unit'] * array_sum(array_map(fn (int $id): float => $this->records['account.tax'][$id]['amount'] / 100, $line['tax_ids'][0][2] ?? [])),
                $model === 'account.move' ? $lines : []));
            $values += ['state' => 'draft', 'currency_id' => 3, 'amount_untaxed' => $net, 'amount_tax' => $tax, 'amount_total' => $net + $tax, 'amount_residual' => $net + $tax];
        }
        $id = parent::put($model, $values, $id);
        if ($isNew && $model === 'purchase.order') {
            foreach ($lines as $line) {
                $this->put('purchase.order.line', $line + ['order_id' => $id, 'company_id' => $values['company_id']]);
            }
        }
        if ($model === 'purchase.order' && !$isNew) {
            foreach ($this->records['purchase.order.line'] ?? [] as $line => $held) {
                if ($held['order_id'] === $id) {
                    parent::put('purchase.order.line', ['state' => $this->records[$model][$id]['state']], $line);
                }
            }
        }
        // What a search through the operation type reads.
        if ($isNew && in_array($model, ['purchase.order.line', 'stock.move'], true)) {
            $this->records[$model][$id] += $model === 'stock.move' ? ['picking_id.picking_type_id.code' => 'dropship'] : [
                'order_id.picking_type_id.code' => 'dropship', 'display_type' => false, 'state' => $this->records['purchase.order'][$values['order_id']]['state'] ?? 'draft', 'currency_id' => 3,
            ];
        }

        return $id;
    }
}
