<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Odoo\OdooHand;
use Tests\Support\Odoo\StandsOnAnOdoo;
use Tests\TestCase;

/**
 * What the books of Odoo say of each case of the acceptance table when it is carried out by the steps of docs/odoo/lab/README.md: the figures the parts are held to.
 *
 * It proves the steps and the figures of Odoo. That a part takes these steps is proved by the journeys.
 */
class MoneyInOdooTest extends TestCase
{
    use StandsOnAnOdoo;

    private OdooHand $shop;

    private OdooHand $books;

    private string $mark;

    private function stand(string $release): void
    {
        $this->standOnAnOdoo($release);
        [$this->shop, $this->books] = [$this->hand('shop'), $this->hand('catalogue')];
        $this->mark = 'ACC-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /** @param list<array{0: int, 1: float, 2: float}> $lines product, quantity, price */
    private function confirmedSale(array $lines, string $reference = ''): int
    {
        $order = $this->shop->create('sale.order', [
            'partner_id' => $this->here['partners']['customer'], 'company_id' => $this->here['companies']['north'], 'client_order_ref' => $this->mark . $reference,
            'order_line' => array_map(static fn (array $line): array => [0, 0, ['product_id' => $line[0], 'product_uom_qty' => $line[1], 'price_unit' => $line[2]]], $lines),
        ]);
        $this->shop->call('sale.order', 'action_confirm', [$order]);

        return $order;
    }

    /** @return list<array<string, mixed>> the purchase orders Odoo made by itself for a sale */
    private function purchasesOf(int $order): array
    {
        $name = $this->shop->one('sale.order', $order, ['name'])['name'];

        return $this->shop->find('purchase.order', [['origin', 'ilike', $name]], ['partner_id', 'amount_total', 'state', 'picking_ids', 'order_line']);
    }

    /** @param list<int> $pickings */
    private function carryOut(array $pickings): void
    {
        foreach ($pickings as $picking) {
            foreach ($this->shop->find('stock.move', [['picking_id', '=', $picking]], ['product_uom_qty']) as $move) {
                $this->shop->write('stock.move', $move['id'], ['quantity' => $move['product_uom_qty'], 'picked' => true]);
            }
            $this->shop->call('stock.picking', 'button_validate', [$picking]);
        }
    }

    /** @return int the posted invoice of an order */
    private function invoiced(int $order): int
    {
        $context = ['active_model' => 'sale.order', 'active_ids' => [$order], 'active_id' => $order];
        $window = $this->shop->create('sale.advance.payment.inv', ['advance_payment_method' => 'delivered', 'sale_order_ids' => [[6, 0, [$order]]]], $context);
        $this->shop->call('sale.advance.payment.inv', 'create_invoices', [$window], $context);
        $invoice = $this->shop->one('sale.order', $order, ['invoice_ids'])['invoice_ids'][0];
        $this->shop->call('account.move', 'action_post', [$invoice]);

        return $invoice;
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $more */
    private function posted(string $kind, array $lines, string $reference, array $more = [], ?OdooHand $by = null, string $company = 'north'): int
    {
        $by ??= $this->shop;
        $move = $by->create('account.move', $more + [
            'move_type' => $kind, 'company_id' => $this->here['companies'][$company], 'partner_id' => $this->here['partners'][str_starts_with($kind, 'out') ? 'customer' : 'supplier'], 'invoice_date' => '2026-12-15',
            'ref' => $this->mark . $reference, 'invoice_line_ids' => array_map(static fn (array $line): array => [0, 0, $line + ['quantity' => 1, 'tax_ids' => [[6, 0, []]]]], $lines),
        ]);
        $by->call('account.move', 'action_post', [$move]);

        return $move;
    }

    private function billOf(array $purchase, string $reference): int
    {
        $this->shop->call('purchase.order', 'action_create_invoice', [$purchase['id']]);
        $bill = $this->shop->one('purchase.order', $purchase['id'], ['invoice_ids'])['invoice_ids'][0];
        $this->shop->write('account.move', $bill, ['invoice_date' => '2026-12-15', 'ref' => $this->mark . $reference]);
        $this->shop->call('account.move', 'action_post', [$bill]);

        return $bill;
    }

    /** What the named documents earned: income less expense, to the thousandth. @param list<int> $moves */
    private function earned(array $moves): string
    {
        $earned = '0';
        foreach ($this->books->find('account.move.line', [['move_id', 'in', $moves], ['account_id.account_type', 'in', ['income', 'income_other', 'expense', 'expense_direct_cost']]], ['balance']) as $line) {
            $earned = bcsub($earned, self::figure($line['balance']), 3);
        }

        return $earned;
    }

    private static function figure(float|int $amount): string
    {
        return number_format($amount, 3, '.', '');
    }

    /** @return array<string, string> */
    private function totals(int $move): array
    {
        return array_map(self::figure(...), array_intersect_key($this->shop->one('account.move', $move, ['amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual']), ['amount_untaxed' => 1, 'amount_tax' => 1, 'amount_total' => 1, 'amount_residual' => 1]));
    }

    private function onOurShelves(int $product): string
    {
        $pieces = '0';
        foreach ($this->shop->find('stock.quant', [['product_id', '=', $product], ['location_id.usage', '=', 'internal']], ['quantity']) as $quant) {
            $pieces = bcadd($pieces, self::figure($quant['quantity']), 3);
        }

        return $pieces;
    }

    #[DataProvider('releasesAtHand')]
    public function test_goods_a_supplier_sends_earn_21_with_one_invoice_one_bill_and_an_empty_shelf(string $release): void
    {
        $this->stand($release);
        $sent = $this->here['products']['dropship'];
        $shelf = $this->onOurShelves($sent);
        $order = $this->confirmedSale([[$sent, 1, 100]]);

        $purchases = $this->purchasesOf($order);
        $this->assertCount(1, $purchases);
        $this->shop->call('purchase.order', 'button_confirm', [$purchases[0]['id']]);
        $this->carryOut($this->shop->one('purchase.order', $purchases[0]['id'], ['picking_ids'])['picking_ids']);
        $invoice = $this->invoiced($order);
        $bill = $this->billOf($purchases[0], '-GOODS');
        $costs = array_map(fn (string $what, float $price): int => $this->posted('in_invoice', [['name' => $what, 'price_unit' => $price]], "-{$what}"), ['SHIPPING', 'COMMISSION', 'CREATOR'], [5, 10, 4]);

        $this->assertSame('21.000', $this->earned([$invoice, $bill, ...$costs]));
        $this->assertSame(['100.000', '60.000'], [$this->totals($invoice)['amount_total'], $this->totals($bill)['amount_total']]);
        $this->assertSame([[$invoice], [$bill]], [$this->shop->one('sale.order', $order, ['invoice_ids'])['invoice_ids'], $this->shop->one('purchase.order', $purchases[0]['id'], ['invoice_ids'])['invoice_ids']]);
        $this->assertSame($shelf, $this->onOurShelves($sent));
        $this->assertEquals(1, $this->shop->find('sale.order.line', [['order_id', '=', $order]], ['qty_delivered'])[0]['qty_delivered']);
    }

    #[DataProvider('releasesAtHand')]
    public function test_one_order_from_our_shelf_and_from_two_suppliers_buys_from_each_once(string $release): void
    {
        $this->stand($release);
        $route = $this->books->find('stock.route', [['name', '=', 'Dropship']], ['name'])[0]['id'];
        $other = $this->books->create('res.partner', ['name' => "{$this->mark} second supplier", 'supplier_rank' => 1]);
        $kept = (int) $release >= 18 ? ['is_storable' => true, 'type' => 'consu'] : ['detailed_type' => 'product'];
        $second = $this->books->create('product.product', $kept + [
            'name' => "{$this->mark} soap", 'list_price' => 30, 'invoice_policy' => 'order', 'taxes_id' => [[6, 0, []]], 'supplier_taxes_id' => [[6, 0, []]], 'route_ids' => [[6, 0, [$route]]],
            'seller_ids' => [[0, 0, ['partner_id' => $other, 'price' => 12, 'company_id' => $this->here['companies']['north']]]],
        ]);
        $ours = $this->here['products']['lipstick_variants'][1];
        $before = $this->onOurShelves($ours);

        $order = $this->confirmedSale([[$ours, 1, 100], [$this->here['products']['dropship'], 1, 100], [$second, 2, 30]]);
        $purchases = $this->purchasesOf($order);

        $this->assertEqualsCanonicalizing([[$this->here['partners']['supplier'], '60.000'], [$other, '24.000']], array_map(static fn (array $bought): array => [$bought['partner_id'][0], self::figure($bought['amount_total'])], $purchases));
        foreach ($purchases as $bought) {
            $this->shop->call('purchase.order', 'button_confirm', [$bought['id']]);
        }
        $this->carryOut($this->shop->one('sale.order', $order, ['picking_ids'])['picking_ids']);
        $this->assertSame([bcsub($before, '1', 3), '0'], [$this->onOurShelves($ours), $this->onOurShelves($second)]);
        $this->assertCount(3, $this->shop->one('sale.order', $order, ['picking_ids'])['picking_ids']);
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_late_bill_for_two_sales_and_a_return_leave_the_closed_period_alone(string $release): void
    {
        $this->stand($release);
        $closed = fn (): array => $this->books->find('account.move', [['state', '=', 'posted'], ['date', '<=', $this->here['closed_until']]], ['name']);
        $before = $closed();
        $orders = [$this->confirmedSale([[$this->here['products']['dropship'], 1, 100]], '-A'), $this->confirmedSale([[$this->here['products']['dropship'], 1, 100]], '-B')];
        $lines = [];
        foreach ($orders as $order) {
            $bought = $this->purchasesOf($order)[0];
            $this->shop->call('purchase.order', 'button_confirm', [$bought['id']]);
            $lines[] = ['purchase_line_id' => $bought['order_line'][0], 'product_id' => $this->here['products']['dropship'], 'name' => 'Goods', 'price_unit' => 60];
        }
        $invoices = array_map($this->invoiced(...), $orders);

        $bill = $this->posted('in_invoice', $lines, '-BOTH', ['invoice_date' => '2026-06-15']);
        $note = $this->posted('out_refund', [['name' => 'Returned', 'product_id' => $this->here['products']['dropship'], 'price_unit' => 100]], '-BACK', ['reversed_entry_id' => $invoices[0]]);

        $this->assertSame('120.000', $this->totals($bill)['amount_total']);
        $this->assertSame('-20.000', $this->earned([...$invoices, $bill, $note]));
        $this->assertSame(['0.000', '100.000'], [$this->totals($invoices[0])['amount_residual'], $this->totals($invoices[1])['amount_residual']]);
        // The supplier gave nothing back: the bill is owed in full, and what we claim of them is not in it.
        $this->assertSame('120.000', $this->totals($bill)['amount_residual']);
        $written = $this->shop->one('account.move', $bill, ['invoice_date', 'date']);
        $this->assertSame('2026-06-15', $written['invoice_date']);
        $this->assertGreaterThan($this->here['closed_until'], $written['date']);
        $this->assertSame($before, $closed());
    }

    #[DataProvider('releasesAtHand')]
    public function test_120_shared_by_two_shops_is_90_and_30_and_after_70_paid_50_are_owed(string $release): void
    {
        $this->stand($release);
        [$one, $two] = $this->here['analytic'];
        $bill = $this->posted('in_invoice', [['name' => 'Rent of a store', 'price_unit' => 120, 'analytic_distribution' => [(string) $one => 75, (string) $two => 25]]], '-RENT', by: $this->books);

        $context = ['active_model' => 'account.move', 'active_ids' => [$bill]];
        $window = $this->books->create('account.payment.register', ['amount' => 70, 'payment_date' => '2026-12-20', 'communication' => "{$this->mark}-PART"], $context);
        $this->books->call('account.payment.register', 'action_create_payments', [$window], $context);

        $shares = $this->books->find('account.analytic.line', [['move_line_id.move_id', '=', $bill]], ['account_id', 'x_plan2_id', 'amount']);
        $this->assertSame([false, false], array_column($shares, 'account_id'), 'the account of another plan stands in the field of that plan');
        $this->assertEqualsCanonicalizing([[$one, '-90.000'], [$two, '-30.000']], array_map(static fn (array $share): array => [$share['x_plan2_id'][0], self::figure($share['amount'])], $shares));
        $this->assertSame(['120.000', '50.000'], [$this->totals($bill)['amount_total'], $this->totals($bill)['amount_residual']]);
        $this->assertSame('partial', $this->books->one('account.move', $bill, ['payment_state'])['payment_state']);
    }

    /** @return array<string, array{0: string, 1: string, 2: float, 3: float}> */
    public static function pricesWithTen(): array
    {
        $cases = [];
        foreach (self::releasesAtHand() as $name => [$release]) {
            $cases["{$name}, 100 and the tax on top"] = [$release, 'excluded', 100.0, 50.0];
            $cases["{$name}, 110 with the tax inside"] = [$release, 'included', 110.0, 55.0];
        }

        return $cases;
    }

    #[DataProvider('pricesWithTen')]
    public function test_ten_per_cent_is_10_of_100_and_half_of_it_goes_back(string $release, string $kind, float $price, float $half): void
    {
        $this->stand($release);
        $taxes = [[6, 0, [$this->here['taxes']["north.sale.{$kind}"]]]];
        $invoice = $this->posted('out_invoice', [['name' => 'Cream', 'price_unit' => $price, 'tax_ids' => $taxes]], '-TAX');
        $note = $this->posted('out_refund', [['name' => 'Half of it', 'price_unit' => $half, 'tax_ids' => $taxes]], '-HALF', ['reversed_entry_id' => $invoice]);
        $this->books->create('account.tax', ['name' => "{$this->mark} 12%", 'amount' => 12, 'amount_type' => 'percent', 'type_tax_use' => 'sale']);

        $this->assertSame(['amount_untaxed' => '100.000', 'amount_tax' => '10.000', 'amount_total' => '110.000', 'amount_residual' => '55.000'], $this->sorted($this->totals($invoice)));
        $this->assertSame(['amount_untaxed' => '50.000', 'amount_tax' => '5.000', 'amount_total' => '55.000', 'amount_residual' => '0.000'], $this->sorted($this->totals($note)));
    }

    /** @param array<string, string> $totals @return array<string, string> */
    private function sorted(array $totals): array
    {
        return array_merge(array_flip(['amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual']), $totals);
    }

    #[DataProvider('releasesAtHand')]
    public function test_three_decimals_are_kept_except_where_17_rounds_the_price_first(string $release): void
    {
        $this->stand($release);
        $invoice = $this->posted('out_invoice', [['name' => 'Cream', 'quantity' => 3, 'price_unit' => 1.235, 'tax_ids' => [[6, 0, [$this->here['taxes']['gulf.sale.excluded']]]]]], '-KWD', by: $this->hand('shop', 'gulf'), company: 'gulf');
        $found = $this->hand('shop', 'gulf')->one('account.move', $invoice, ['amount_untaxed', 'amount_tax', 'amount_total']);

        $this->assertSame((int) $release >= 18 ? ['3.705', '0.371', '4.076'] : ['3.720', '0.372', '4.092'], [self::figure($found['amount_untaxed']), self::figure($found['amount_tax']), self::figure($found['amount_total'])]);
    }

    #[DataProvider('releasesAtHand')]
    public function test_two_expenses_of_an_employee_are_one_document_and_on_19_it_has_the_day_of_the_window(string $release): void
    {
        $this->stand($release);
        $expenses = array_map(fn (int $price): int => $this->books->create('hr.expense', [
            'name' => "{$this->mark} {$price}", 'employee_id' => $this->here['employee'], 'product_id' => $this->here['products']['expense'], 'total_amount_currency' => $price, 'date' => '2026-12-10', 'tax_ids' => [[6, 0, []]],
        ]), [30, 12]);

        if ((int) $release >= 19) {
            $this->books->call('hr.expense', 'action_submit', $expenses);
            $this->hand('catalogue')->call('hr.expense', 'action_approve', $expenses);
            $context = ['active_ids' => $expenses, 'active_model' => 'hr.expense'];
            $window = $this->books->create('hr.expense.post.wizard', ['accounting_date' => '2026-12-20'], $context);
            $this->books->call('hr.expense.post.wizard', 'action_post_entry', [$window], $context);
        } else {
            $sheet = $this->books->create('hr.expense.sheet', ['name' => $this->mark, 'employee_id' => $this->here['employee'], 'expense_line_ids' => [[6, 0, $expenses]]]);
            foreach (['action_submit_sheet', 'action_approve_expense_sheets', 'action_sheet_move_' . ((int) $release === 18 ? 'post' : 'create')] as $step) {
                $this->books->call('hr.expense.sheet', $step, [$sheet]);
            }
        }

        $lines = $this->books->find('account.move.line', [['expense_id', 'in', $expenses], ['price_unit', '>', 0]], ['move_id']);
        $documents = array_values(array_unique(array_map(static fn (array $line): int => $line['move_id'][0], $lines)));
        $this->assertCount(1, $documents);
        $document = $this->books->one('account.move', $documents[0], ['amount_total', 'move_type', 'state', 'invoice_date']);
        $this->assertSame(['42.000', 'posted'], [self::figure($document['amount_total']), $document['state']]);
        if ((int) $release >= 19) {
            $this->assertSame(['in_receipt', '2026-12-20'], [$document['move_type'], $document['invoice_date']]);
        }
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_line_of_the_bank_is_read_with_its_own_and_its_foreign_amount(string $release): void
    {
        $this->stand($release);
        $bank = $this->shop->find('account.journal', [['type', '=', 'bank'], ['company_id', '=', $this->here['companies']['north']]], ['name'])[0]['id'];
        $currencies = array_column($this->shop->find('res.currency', [['name', 'in', ['SAR', 'KWD']]], ['name']), 'id', 'name');
        $asked = ['journal_id', 'company_id', 'date', 'amount', 'currency_id', 'foreign_currency_id', 'amount_currency', 'payment_ref', 'state', 'amount_residual'];
        $read = function (array $more) use ($bank, $asked): array {
            $line = $this->books->create('account.bank.statement.line', $more + ['journal_id' => $bank, 'date' => '2026-12-01', 'amount' => 720, 'payment_ref' => 'LAB']);

            return $this->shop->one('account.bank.statement.line', $line, $asked);
        };
        $figures = static fn (array $row): array => [$row['amount'], $row['currency_id'][1], $row['foreign_currency_id'][1] ?? false, $row['amount_currency'], $row['amount_residual'], $row['state']];

        $this->assertEquals([720, 'SAR', false, 0, -720, 'posted'], $figures($read([])));
        $this->assertEquals([720, 'SAR', 'KWD', 58.125, -58.125, 'posted'], $figures($read(['foreign_currency_id' => $currencies['KWD'], 'amount_currency' => 58.125])));
        $this->assertEquals([720, 'SAR', false, 0, -720, 'posted'], $figures($read(['foreign_currency_id' => $currencies['SAR'], 'amount_currency' => 720])));
        $this->expectExceptionMessage('without specifying a foreign currency');
        $read(['amount_currency' => 5]);
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_journal_that_names_no_account_gets_one_and_a_bank_takes_lines_at_once(string $release): void
    {
        $this->stand($release);
        $made = function (string $type): array {
            $row = ['name' => "{$this->mark} {$type}", 'type' => $type, 'code' => strtoupper(bin2hex(random_bytes(2))), 'company_id' => $this->here['companies']['north']];

            return $this->books->one('account.journal', $this->books->create('account.journal', $row), ['default_account_id', 'suspense_account_id', 'active']);
        };
        $account = fn (array $journal): array => $this->books->one('account.account', $journal['default_account_id'][0], ['code', 'name', 'account_type']);
        ['code' => $first, 'name' => $name, 'account_type' => $type] = $account($bank = $made('bank'));
        $this->assertSame(["{$this->mark} bank", 'asset_cash', '1014', true], [$name, $type, substr($first, 0, 4), $bank['active']]);
        $this->assertSame((string) ((int) $first + 1), $account($made('bank'))['code'], 'each has an account of its own');
        $till = $made('cash');
        $this->assertSame(["{$this->mark} cash", 'asset_cash', '1015'], [$account($till)['name'], $account($till)['account_type'], substr($account($till)['code'], 0, 4)]);
        $this->assertSame($bank['suspense_account_id'], $till['suspense_account_id']);
        $this->assertSame(['400000', '600000', false, false], [$account($made('sale'))['code'], $account($made('purchase'))['code'], $made('general')['default_account_id'], $made('sale')['suspense_account_id']]);

        $line = $this->books->create('account.bank.statement.line', ['journal_id' => $bank['id'], 'date' => '2027-01-12', 'amount' => 720.12, 'payment_ref' => 'PAY-1']);
        $read = $this->shop->one('account.bank.statement.line', $line, ['amount', 'amount_residual', 'state']);
        $this->assertEquals([720.12, -720.12, 'posted'], [$read['amount'], $read['amount_residual'], $read['state']]);
    }
}
