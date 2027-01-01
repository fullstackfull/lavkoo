<?php

namespace Tests\Support\Odoo;

use App\Services\OperationalCosts\Support\Money;

/**
 * The invoices, notes and payments of an Odoo in memory. It adds a document up from the prices and the taxes it was given, rounding every line by itself, settles a
 * posted note with its invoice and sets a payment against a document, as the release does. It is no proof about a real Odoo.
 */
final class OdooWithBooks extends OdooInMemory
{
    /** @var array<int, array{rate: string, included: bool}> */
    public array $taxes = [];

    public int $decimals = 2;

    public function __construct(string $host, private readonly bool $isSeventeen = false)
    {
        parent::__construct($host);
        $plain = static fn (string $type, string ...$names): array => array_fill_keys($names, ['type' => $type]);
        $link = static fn (string $relation, string ...$names): array => array_fill_keys($names, ['type' => 'many2one', 'relation' => $relation]);
        $always = ['id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime']] + $link('res.company', 'company_id');
        $this->shapes += [
            'res.currency' => ['id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime'], 'name' => ['type' => 'char']],
            'account.move' => $always + $plain('char', 'name', 'ref', 'invoice_origin', 'payment_reference') + $plain('selection', 'state', 'move_type', 'payment_state')
                + $plain('monetary', 'amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual') + $plain('date', 'date', 'invoice_date', 'invoice_date_due')
                + $link('account.move', 'reversed_entry_id') + $link('res.partner', 'partner_id') + $link('res.currency', 'currency_id') + $link('account.journal', 'journal_id')
                + ['invoice_line_ids' => ['type' => 'one2many', 'relation' => 'account.move.line'], 'line_ids' => ['type' => 'one2many', 'relation' => 'account.move.line']],
            'account.move.line' => $always + $plain('char', 'name') + $plain('float', 'quantity', 'price_unit') + $plain('monetary', 'amount_residual_currency') + $plain('boolean', 'reconciled')
                + $plain('selection', 'account_type', 'parent_state') + $link('product.product', 'product_id') + $plain('monetary', 'amount_currency') + $link('account.account', 'account_id') + $link('res.currency', 'currency_id') + $link('account.payment', 'payment_id')
                + ['tax_ids' => ['type' => 'many2many', 'relation' => 'account.tax'], 'sale_line_ids' => ['type' => 'many2many', 'relation' => 'sale.order.line']],
            'sale.order.line' => $always + $plain('char', 'name') + $plain('float', 'price_unit', 'product_uom_qty') + $link('sale.order', 'order_id'),
            'account.payment' => $always + $plain('char', 'name', $isSeventeen ? 'ref' : 'memo') + $plain('selection', 'state', 'payment_type', 'partner_type') + $plain('monetary', 'amount')
                + $plain('date', 'date') + $plain('boolean', 'is_reconciled') + $link('res.partner', 'partner_id') + $link('res.currency', 'currency_id') + $link('account.journal', 'journal_id')
                + $link('account.payment.method.line', 'payment_method_line_id') + $link('account.move', 'move_id'),
        ];
        // The names a person chooses from. 17 keeps an account for one company, 18 and 19 for several.
        $this->shapes += [
            'account.account' => ['id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime']] + $plain('char', 'display_name') + ($isSeventeen ? $link('res.company', 'company_id') : ['company_ids' => ['type' => 'many2many', 'relation' => 'res.company']]),
            'account.journal' => $always + $plain('char', 'name') + $plain('selection', 'type'),
            'account.tax' => $always + $plain('char', 'name') + $plain('selection', 'type_tax_use'),
            'product.product' => $always + $plain('char', 'display_name') + $plain('selection', 'type'),
        ];
        $this->methods = [
            'account.move.action_post' => fn (self $odoo, array $ids): bool => $this->postAMove($ids[0]),
            'account.payment.action_post' => fn (self $odoo, array $ids): bool => $this->postAPayment($ids[0]),
            'account.move.js_assign_outstanding_line' => fn (self $odoo, array $ids, array $named): bool => $this->setAgainst(move: $ids[0], line: $named['line_id']),
        ];
    }

    public function put(string $model, array $values, ?int $id = null): int
    {
        if ($id === null) {
            $values += match ($model) {
                'account.move' => isset($values['amount_total']) ? [] : $this->addUp($values),
                'account.payment' => ['state' => 'draft', 'name' => '/', 'company_id' => 1],
                default => [],
            };
        }

        return parent::put($model, $values, $id);
    }

    /** @return list<string> the writes, as `model.method`, in their order */
    public function writes(): array
    {
        return array_values(array_map(
            static fn (array $call): string => "{$call[0]}.{$call[1]}",
            array_filter($this->calls, static fn (array $call): bool => !in_array($call[1], ['search_read', 'search_count', 'fields_get'], true)),
        ));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function addUp(array $values): array
    {
        $net = $tax = Money::zero();
        foreach ($values['invoice_line_ids'] ?? [] as [, , $line]) {
            $amount = Money::of($line['quantity'])->times((string) $line['price_unit'])->round($this->decimals);
            $ofLine = Money::zero();
            foreach ($line['tax_ids'][0][2] as $taxId) {
                ['rate' => $rate, 'included' => $isIncluded] = $this->taxes[$taxId];
                $ofLine = $amount->times($rate)->dividedBy($isIncluded ? Money::of(100)->plus($rate) : 100, scale: 12)->round($this->decimals);
                $amount = $isIncluded ? $amount->minus($ofLine) : $amount;
            }
            $net = $net->plus($amount);
            $tax = $tax->plus($ofLine);
        }
        // An entry comes to what it debits.
        foreach ($values['line_ids'] ?? [] as [, , $line]) {
            $net = $net->plus(Money::of($line['amount_currency'])->max(Money::zero()));
        }
        $total = $net->plus($tax)->toFloat();

        return [
            'state' => 'draft', 'name' => '/', 'amount_untaxed' => $net->toFloat(), 'amount_tax' => $tax->toFloat(), 'amount_total' => $total, 'amount_residual' => $total,
            'payment_state' => 'not_paid', 'reversed_entry_id' => false,
        ];
    }

    private function postAMove(int $id): bool
    {
        $move = $this->records['account.move'][$id];
        $this->put('account.move', ['state' => 'posted', 'name' => "DOC/{$id}"], $id);
        $invoice = $move['move_type'] === 'out_refund' ? (int) $move['reversed_entry_id'] : 0;
        if ($invoice > 0) {
            // Odoo settles a posted note with what its invoice still has open, by itself.
            $both = min($move['amount_residual'], $this->records['account.move'][$invoice]['amount_residual']);
            $this->lower('account.move', $id, 'amount_residual', $both);
            $this->lower('account.move', $invoice, 'amount_residual', $both);
        }

        return true;
    }

    private function postAPayment(int $id): bool
    {
        $payment = $this->records['account.payment'][$id];
        $entry = parent::put('account.move', ['move_type' => 'entry', 'state' => 'posted', 'name' => "PAY/{$id}", 'company_id' => 1, 'amount_total' => $payment['amount'], 'amount_residual' => 0.0]);
        $this->put('account.payment', ['state' => $this->isSeventeen ? 'posted' : 'in_process', 'name' => "PAY/{$id}", 'move_id' => $entry], $id);
        parent::put('account.move.line', [
            'payment_id' => $id, 'company_id' => 1, 'account_type' => $payment['partner_type'] === 'supplier' ? 'liability_payable' : 'asset_receivable', 'parent_state' => 'posted', 'reconciled' => false,
            'amount_residual_currency' => $payment['payment_type'] === 'inbound' ? -$payment['amount'] : $payment['amount'],
        ]);

        return true;
    }

    private function setAgainst(int $move, int $line): bool
    {
        $item = $this->records['account.move.line'][$line];
        $isTaken = $item['amount_residual_currency'] < 0;
        $other = $this->lineOfTheEntry($move);
        if ($other === null) {
            $both = min(abs($item['amount_residual_currency']), $this->records['account.move'][$move]['amount_residual']);
            $this->lower('account.move', $move, 'amount_residual', $both);
        } else {
            $open = $this->records['account.move.line'][$other]['amount_residual_currency'];
            $both = min(abs($item['amount_residual_currency']), abs($open));
            $this->lower('account.move.line', $other, 'amount_residual_currency', $open < 0 ? -$both : $both);
        }
        $this->lower('account.move.line', $line, 'amount_residual_currency', $isTaken ? -$both : $both);
        $this->put('account.move.line', ['reconciled' => $this->records['account.move.line'][$line]['amount_residual_currency'] == 0], $line);
        // The last payment alone: the memory compares one value with one value.
        $this->put('account.move', [$isTaken ? 'line_ids.matched_credit_ids.credit_move_id.payment_id' : 'line_ids.matched_debit_ids.debit_move_id.payment_id' => $item['payment_id']], $move);

        return true;
    }

    /** The open line of a payment whose own entry this is, or null where the entry is an invoice or a note. */
    private function lineOfTheEntry(int $move): ?int
    {
        foreach ($this->records['account.move'][$move]['move_type'] === 'entry' ? $this->records['account.payment'] : [] as $id => $payment) {
            if ($payment['move_id'] === $move) {
                return array_search($id, array_map(static fn (array $line): int => $line['payment_id'], $this->records['account.move.line']), true) ?: null;
            }
        }

        return null;
    }

    private function lower(string $model, int $id, string $field, float $by): void
    {
        $this->put($model, [$field => Money::of($this->records[$model][$id][$field])->minus($by)->toFloat()], $id);
    }
}
