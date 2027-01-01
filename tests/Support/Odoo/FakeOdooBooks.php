<?php

namespace Tests\Support\Odoo;

use DateTimeImmutable;

/** Invoices, bills, credit notes, entries, payments, bank lines, taxes, and the value of the goods. */
final class FakeOdooBooks extends FakeOdooApp
{
    /** Money comes to us with these, and leaves us with the others. */
    private const INBOUND = ['out_invoice', 'in_refund', 'out_receipt'];

    private const SALES = ['out_invoice', 'out_refund', 'out_receipt'];

    private const OWN_LINES = ['product', 'line_section', 'line_subsection', 'line_note'];

    private const LOCKED_ON_POSTED = ['invoice_line_ids', 'line_ids', 'invoice_date', 'date', 'partner_id', 'invoice_payment_term_id', 'currency_id', 'fiscal_position_id', 'invoice_cash_rounding_id'];

    private const WAITS = 'waits for its lines';

    private function goods(): FakeOdooCatalogue
    {
        return $this->db->app(FakeOdooCatalogue::class);
    }

    // ---- the chart -------------------------------------------------------------------------------------------------

    public function account(int $company, string $code): int
    {
        return $this->db->first('account.account', fn (array $row): bool => $row['code'] === $code && $this->isOfCompany($row, $company)) ?? throw new FakeOdooDoesNotKnow("There is no account {$code} in company {$company}.");
    }

    /** @param array<string, mixed> $row */
    private function isOfCompany(array $row, int $company): bool
    {
        return in_array($company, $row['company_ids'] ?? [$row['company_id'] ?? $company], true);
    }

    private function journal(int $company, string $type): int
    {
        return $this->db->first('account.journal', ['type' => $type, 'company_id' => $company]) ?? throw FakeOdooRefusal::rule("No journal could be found in company {$this->db->value('res.company', $company, 'name')} for any of those types: {$type}");
    }

    private function accountType(int $account): string
    {
        return $this->db->value('account.account', $account, 'account_type');
    }

    private function isMatchable(int $account): bool
    {
        return (bool) $this->db->value('account.account', $account, 'reconcile');
    }

    /** Taxes of the goods that belong to this company. @return list<int> */
    public function taxesOf(int $product, string $field, int $company): array
    {
        return array_values(array_filter($this->db->value('product.template', $this->goods()->template($product), $field), fn (int $tax): bool => $this->db->value('account.tax', $tax, 'company_id') === $company));
    }

    // ---- taxes and rounding ----------------------------------------------------------------------------------------

    /**
     * 17.0 and 18.0 round the tax of every line; a company made on 19.0 rounds the tax of the whole document.
     *
     * @param list<array{quantity: float, price: float, discount: float, taxes: list<int>}> $lines
     * @return array{lines: list<array{subtotal: float, total: float, balance: float}>, untaxed: float, tax: float, total: float, taxes: array<int, array{amount: float, base: float}>}
     */
    public function reckon(array $lines, int $company, int $currency): array
    {
        $decimals = $this->goods()->decimals($currency);
        $isWhole = $this->db->value('res.company', $company, 'tax_calculation_rounding_method') === 'round_globally';
        $found = [];
        $taxes = [];
        $sumTotal = 0.0;
        $sumUntaxed = 0.0;
        foreach ($lines as $line) {
            $raw = $line['quantity'] * $line['price'] * (1 - $line['discount'] / 100);
            $gross = $isWhole ? $raw : self::round($raw, $decimals);
            $included = array_sum(array_map(fn (int $tax): float => $this->isIncluded($tax) ? $this->share($tax) : 0.0, $line['taxes']));
            $base = $gross / (1 + $included);
            $base = $isWhole ? $base : self::round($base, $decimals);
            $ofLine = 0.0;
            foreach ($line['taxes'] as $tax) {
                $amount = $base * $this->share($tax) + $this->fixed($tax) * $line['quantity'];
                if (!$isWhole) {
                    $amount = $this->isIncluded($tax) && count($line['taxes']) === 1 ? $gross - $base : self::round($amount, $decimals);
                }
                $taxes[$tax]['amount'] = ($taxes[$tax]['amount'] ?? 0.0) + $amount;
                $taxes[$tax]['base'] = ($taxes[$tax]['base'] ?? 0.0) + $base;
                $ofLine += $amount;
            }
            $subtotal = self::round($base, $decimals);
            $found[] = ['subtotal' => $subtotal, 'total' => self::round($subtotal + self::round($base + $ofLine - $subtotal, $decimals), $decimals), 'balance' => $subtotal];
            $sumUntaxed += $base;
            $sumTotal += $base + $ofLine;
        }
        $untaxed = self::round($sumUntaxed, $decimals);
        foreach ($taxes as $tax => $row) {
            $isTheOnlyOne = count($taxes) === 1 && $this->isIncluded($tax);
            $taxes[$tax] = ['amount' => $isTheOnlyOne ? self::round(self::round($sumTotal, $decimals) - $untaxed, $decimals) : self::round($row['amount'], $decimals), 'base' => self::round($row['base'], $decimals)];
        }
        $this->spread($found, $untaxed, $decimals);
        $tax = self::round(array_sum(array_column($taxes, 'amount')), $decimals);

        return ['lines' => $found, 'untaxed' => $untaxed, 'tax' => $tax, 'total' => self::round($untaxed + $tax, $decimals), 'taxes' => $taxes];
    }

    /** What rounding the whole leaves over goes to the largest line. @param list<array<string, float>> $lines */
    private function spread(array &$lines, float $untaxed, int $decimals): void
    {
        $over = self::round($untaxed - array_sum(array_column($lines, 'balance')), $decimals);
        if ($over !== 0.0 && $lines !== []) {
            $sizes = array_map(static fn (array $line): float => abs($line['subtotal']), $lines);
            $largest = (int) array_search(max($sizes), $sizes, true);
            $lines[$largest]['balance'] = self::round($lines[$largest]['balance'] + $over, $decimals);
        }
    }

    private function isIncluded(int $tax): bool
    {
        return $this->major() < 18 ? (bool) $this->db->value('account.tax', $tax, 'price_include') : $this->db->value('account.tax', $tax, 'price_include_override') === 'tax_included';
    }

    private function share(int $tax): float
    {
        return match ($this->db->value('account.tax', $tax, 'amount_type')) {
            'percent' => $this->db->value('account.tax', $tax, 'amount') / 100,
            'fixed' => $this->isIncluded($tax) ? throw new FakeOdooDoesNotKnow('A fixed tax inside the price is not simulated.') : 0.0,
            default => throw new FakeOdooDoesNotKnow('Of the taxes only percent and fixed are simulated.'),
        };
    }

    private function fixed(int $tax): float
    {
        return $this->db->value('account.tax', $tax, 'amount_type') === 'fixed' ? $this->db->value('account.tax', $tax, 'amount') : 0.0;
    }

    // ---- defaults --------------------------------------------------------------------------------------------------

    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        return match ($model) {
            'account.move' => $this->moveDefaults($env, $values),
            'account.move.line' => isset($values['move_id']) ? $this->lineDefaults($env, $values) : [],
            'account.payment' => $this->paymentDefaults($env, $values),
            'account.payment.register' => $this->registerDefaults($env, $values),
            'account.move.reversal' => ['date' => $this->db->today(), 'move_ids' => array_values((array) $env->says('active_ids', [])), 'company_id' => $env->company()],
            'account.bank.statement.line' => ['date' => $this->db->today(), 'journal_id' => $this->journal($env->company(), 'bank')],
            'account.tax' => ['active' => true, 'amount_type' => 'percent', 'type_tax_use' => 'sale', 'company_id' => $env->company(), 'country_id' => $this->db->value('res.company', $env->company(), 'country_id'), 'tax_group_id' => $this->db->first('account.tax.group', ['company_id' => $env->company()]) ?? false],
            'account.journal' => $this->journalDefaults($env, $values),
            'account.account' => ['active' => true, 'reconcile' => in_array($values['account_type'] ?? '', ['asset_receivable', 'liability_payable'], true)] + ($this->major() < 18 ? ['company_id' => $env->company()] : ['company_ids' => [$env->company()]]),
            'account.analytic.account' => ['company_id' => $env->company()],
            'account.analytic.line' => ['date' => $this->db->today(), 'company_id' => $env->company()],
            default => [],
        };
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function moveDefaults(FakeOdooEnv $env, array $values): array
    {
        $type = $values['move_type'] ?? $env->says('default_move_type', 'entry');
        $company = (int) ($values['company_id'] ?? (isset($values['journal_id']) ? $this->db->value('account.journal', $values['journal_id'], 'company_id') : $env->company()));
        $journal = $values['journal_id'] ?? $this->journal($company, match (true) {
            in_array($type, self::SALES, true) => 'sale',
            $type === 'entry' => 'general',
            default => 'purchase',
        });

        return [
            'name' => $this->major() < 18 ? '/' : false, 'state' => 'draft', 'move_type' => $type, 'company_id' => $company, 'journal_id' => $journal, 'date' => $this->db->today(), 'auto_post' => 'no', 'posted_before' => false,
            'currency_id' => ($this->db->value('account.journal', $journal, 'currency_id') ?: null) ?? $this->db->value('res.company', $company, 'currency_id'), 'invoice_user_id' => $type === 'entry' ? false : $env->userId,
            'partner_shipping_id' => in_array($type, self::SALES, true) ? ($values['partner_id'] ?? false) : false, 'fiscal_position_id' => false, 'payment_reference' => false, 'state_of_making' => self::WAITS,
        ];
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function lineDefaults(FakeOdooEnv $env, array $values): array
    {
        $move = $this->db->row('account.move', $values['move_id']);
        $found = ['display_type' => 'product', 'sequence' => 100, 'quantity' => 1.0, 'price_unit' => 0.0, 'discount' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0, 'partner_id' => $move['partner_id'] ?? false, 'currency_id' => $move['currency_id'], 'name' => false, 'account_id' => false];
        if ($move['move_type'] === 'entry' || in_array($values['display_type'] ?? 'product', array_diff(self::OWN_LINES, ['product']), true)) {
            return ['quantity' => 0.0] + $found;
        }
        $isSale = in_array($move['move_type'], self::SALES, true);
        $product = $values['product_id'] ?? false;
        $found['account_id'] = $this->lineAccount($env, $move, $product);
        if ($product && $this->db->exists('product.product', (int) $product)) {
            $root = $env->asRoot()->in($move['company_id']);
            $found = [
                'name' => $this->db->label($env, 'product.product', $product),
                'price_unit' => $this->db->get($root, 'product.product', $product, $isSale ? 'lst_price' : 'standard_price'),
                'tax_ids' => [[6, 0, $this->taxesOf($product, $isSale ? 'taxes_id' : 'supplier_taxes_id', $move['company_id'])]],
            ] + $found;
        }

        return $found;
    }

    /** @param array<string, mixed> $move */
    private function lineAccount(FakeOdooEnv $env, array $move, int|false $product): int
    {
        $isSale = in_array($move['move_type'], self::SALES, true);
        if (!$isSale && $product && $this->isValuedAtOnce($product, $move['company_id'])) {
            return $this->account($move['company_id'], $this->major() >= 19 ? '110100' : '110200');
        }

        return $this->db->value('account.journal', $move['journal_id'], 'default_account_id') ?: $this->account($move['company_id'], $isSale ? '400000' : '600000');
    }

    /** A bank or a till gets an account of its own, of the next free number and its own name, and waits on the account the company keeps for that. */
    private function journalDefaults(FakeOdooEnv $env, array $values): array
    {
        $company = (int) ($values['company_id'] ?? $env->company());
        $type = $values['type'] ?? false;
        $found = ['active' => true, 'company_id' => $company];
        $isMoney = in_array($type, ['bank', 'cash'], true);
        if (!isset($values['code'])) {
            $found['code'] = $isMoney ? $this->nextCodeOfAJournal($type === 'bank' ? 'BNK' : 'CSH', $company) : throw new FakeOdooDoesNotKnow('A journal that is no bank and no till and is made without a code is not simulated: 19.0 names it, the releases before refuse it.');
        }
        if (!$isMoney) {
            return $found + ['suspense_account_id' => false] + (isset($values['default_account_id']) ? [] : ['default_account_id' => match ($type) {
                'sale' => $this->account($company, '400000'),
                'purchase' => $this->account($company, '600000'),
                default => false,
            }]);
        }

        return $found
            + (isset($values['suspense_account_id']) ? [] : ['suspense_account_id' => $this->account($company, '101402')])
            + (isset($values['default_account_id']) ? [] : ['default_account_id' => $this->db->create($env->asRoot()->in($company), 'account.account', [
                'code' => $this->nextCodeOfAnAccount($type === 'bank' ? '1014' : '1015', $company), 'name' => $values['name'] ?? $found['code'] ?? $values['code'], 'account_type' => 'asset_cash',
            ])]);
    }

    private function nextCodeOfAJournal(string $prefix, int $company): string
    {
        for ($number = 1; $this->db->first('account.journal', ['code' => $prefix . $number, 'company_id' => $company]) !== null; $number++);

        return $prefix . $number;
    }

    private function nextCodeOfAnAccount(string $prefix, int $company): string
    {
        $isTaken = fn (string $code): bool => $this->db->first('account.account', fn (array $row): bool => $row['code'] === $code && $this->isOfCompany($row, $company)) !== null;
        for ($number = 1; $isTaken(sprintf('%s%02d', $prefix, $number)); $number++);

        return sprintf('%s%02d', $prefix, $number);
    }

    // ---- documents: made, changed, deleted -------------------------------------------------------------------------

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'account.move') {
            $this->settle($env, $id);
            if ($this->db->value($model, $id, 'state') === 'posted') {
                $this->db->set($model, $id, ['state' => 'draft']);
                $this->post($env, [$id]);
            }
        } elseif ($model === 'account.move.line') {
            $this->lineTouched($env, $id);
        } elseif ($model === 'account.bank.statement.line') {
            $this->enterBankLine($env, $id);
        } elseif ($model === 'account.payment' && $this->major() < 18 && !$this->db->value($model, $id, 'move_id')) {
            $this->writePayment($env, $id);
        }
    }

    public function beforeChange(FakeOdooEnv $env, string $model, int $id, array $values): void
    {
        if ($model === 'account.move' && $this->db->value($model, $id, 'state') === 'posted') {
            $refused = array_values(array_intersect(array_keys($values), self::LOCKED_ON_POSTED));
            if ($this->major() >= 18 && $refused !== []) {
                $which = $this->major() >= 19 ? 'the posted move ' . $this->db->value($model, $id, 'name') : 'a posted move';
                throw FakeOdooRefusal::rule("You cannot modify the following readonly fields on {$which}: " . implode(', ', $refused));
            }
        }
        if ($model === 'account.move.line' && $this->db->raw($model, $id, 'parent_state') === 'posted') {
            if (isset($values['tax_ids'])) {
                throw FakeOdooRefusal::rule('You cannot modify the taxes related to a posted journal item, you should reset the journal entry to draft to do so.');
            }
            if (array_intersect(array_keys($values), ['account_id', 'debit', 'credit', 'balance', 'amount_currency', 'partner_id']) !== []) {
                throw new FakeOdooDoesNotKnow('What a changed account or amount of a posted line does is not simulated: take the entry back to draft first.');
            }
        }
        if ($model === 'account.payment' && array_intersect(array_keys($values), ['amount', 'partner_id', 'date', 'journal_id', 'currency_id']) !== [] && $this->db->value($model, $id, 'state') !== 'draft') {
            throw new FakeOdooDoesNotKnow('A change of a payment that is posted is not simulated.');
        }
    }

    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
        if ($model === 'account.move') {
            if (in_array('state', $changed, true) && $before['state'] === 'draft' && $this->db->value($model, $id, 'state') === 'posted') {
                // Writing the state does what the button does.
                $this->db->set($model, $id, ['state' => 'draft']);
                $this->post($env, [$id]);

                return;
            }
            if (array_intersect($changed, ['partner_id', 'currency_id', 'invoice_date', 'date', 'invoice_line_ids', 'line_ids']) !== []) {
                $this->settle($env, $id);
            }
        } elseif ($model === 'account.move.line' && array_intersect($changed, ['quantity', 'price_unit', 'discount', 'tax_ids', 'account_id', 'debit', 'credit', 'balance', 'product_id']) !== []) {
            // On 18.0 and 19.0 a line of a posted invoice takes the new price and the document keeps its totals.
            if ($this->db->raw($model, $id, 'parent_state') === 'draft' || $this->major() < 18) {
                $this->lineTouched($env, $id);
            }
        }
    }

    private function lineTouched(FakeOdooEnv $env, int $line): void
    {
        $move = $this->db->value('account.move.line', $line, 'move_id');
        $row = $this->db->row('account.move.line', $line);
        if ($this->db->value('account.move', $move, 'move_type') === 'entry' || !in_array($row['display_type'], self::OWN_LINES, true)) {
            $balance = $row['debit'] - $row['credit'];
            $balance = $balance === 0.0 ? $row['balance'] : $balance;
            if ($balance === 0.0 && (float) ($row['amount_currency'] ?? 0.0) !== 0.0) {
                // A line that says only its amount in a currency: the three releases work its balance out.
                $this->setBalance($line, (float) $row['amount_currency'], ['currency_id' => $row['currency_id']] + $this->db->row('account.move', $move), $this->db->value('account.move', $move, 'date'));
            } else {
                $this->db->set('account.move.line', $line, ['balance' => $balance, 'amount_currency' => $row['amount_currency'] ?? $balance, 'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance)]);
            }
        }
        if (($this->db->row('account.move', $move)['state_of_making'] ?? '') !== self::WAITS) {
            $this->settle($env, $move);
        }
    }

    public function beforeDelete(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'account.move' && $this->db->value($model, $id, 'state') === 'posted') {
            throw FakeOdooRefusal::rule("You can't delete a posted journal item. Don’t play games with your accounting records; reset the journal entry to draft before deleting it.");
        }
    }

    /** @return list<int> */
    private function lines(int $move, ?string $kind = null): array
    {
        return $this->db->ids('account.move.line', static fn (array $row): bool => $row['move_id'] === $move && ($kind === null || $row['display_type'] === $kind));
    }

    /** Works the document out again: its totals, the lines of its taxes and the line of what is owed. */
    private function settle(FakeOdooEnv $env, int $move): void
    {
        $row = $this->db->row('account.move', $move);
        $this->db->set('account.move', $move, ['state_of_making' => 'made']);
        if ($row['move_type'] === 'entry') {
            $this->settleEntry($move);

            return;
        }
        $own = $this->lines($move, 'product');
        $sum = $this->reckon(array_map(function (int $line): array {
            $row = $this->db->row('account.move.line', $line);

            return ['quantity' => $row['quantity'], 'price' => $row['price_unit'], 'discount' => $row['discount'], 'taxes' => $row['tax_ids'] ?? []];
        }, $own), $row['company_id'], $row['currency_id']);
        $sign = in_array($row['move_type'], self::INBOUND, true) ? -1 : 1;
        $day = $row['invoice_date'] ?? false ?: $row['date'];
        foreach ($own as $position => $line) {
            $of = $sum['lines'][$position];
            $this->setBalance($line, $sign * $of['balance'], $row, $day, ['price_subtotal' => $of['subtotal'], 'price_total' => $of['total']]);
        }
        $this->settleTaxes($env, $row, $sum['taxes'], $sign, $own, $day);
        $this->settleOwed($env, $row, -$sign * $sum['total'], $day);
        $this->db->set('account.move', $move, ['amount_untaxed' => $sum['untaxed'], 'amount_tax' => $sum['tax'], 'amount_total' => $sum['total'], 'date' => $this->bookedOn($row)]);
        if ($this->major() < 18 && $this->db->value('account.move', $move, 'name') === '/') {
            // On 17.0 the first draft of a numbering shows its number already.
            $prefix = $this->prefix($move);
            $this->highest($prefix, $row['journal_id']) > 0 ?: $this->db->set('account.move', $move, ['name' => $this->numbered($prefix, 1)]);
        }
    }

    private function settleEntry(int $move): void
    {
        $balances = array_map(fn (int $line): float => $this->db->value('account.move.line', $line, 'balance'), $this->lines($move));
        $decimals = $this->goods()->decimals($this->db->value('res.company', $this->db->value('account.move', $move, 'company_id'), 'currency_id'));
        if (self::round(array_sum($balances), $decimals) !== 0.0) {
            throw FakeOdooRefusal::rule('The entry is not balanced.');
        }
        $this->db->set('account.move', $move, ['amount_untaxed' => 0.0, 'amount_tax' => 0.0, 'amount_total' => self::round(array_sum(array_filter($balances, static fn (float $one): bool => $one > 0)), $decimals)]);
        if ($this->major() < 18 && $this->db->value('account.move', $move, 'name') === '/') {
            $prefix = $this->prefix($move);
            $this->highest($prefix, $this->db->value('account.move', $move, 'journal_id')) > 0 ?: $this->db->set('account.move', $move, ['name' => $this->numbered($prefix, 1)]);
        }
    }

    /** @param array<string, mixed> $move @param array<string, mixed> $more */
    private function setBalance(int $line, float $inCurrency, array $move, string $day, array $more = []): void
    {
        $own = $this->db->value('res.company', $move['company_id'], 'currency_id');
        $balance = $own === $move['currency_id'] ? $inCurrency : self::round($inCurrency / $this->goods()->rate($move['currency_id'], $move['company_id'], $day) * $this->goods()->rate($own, $move['company_id'], $day), $this->goods()->decimals($own));
        $this->db->set('account.move.line', $line, ['balance' => $balance + 0.0, 'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance), 'amount_currency' => $inCurrency + 0.0, 'currency_id' => $move['currency_id'], ...$more]);
    }

    /** @param array<string, mixed> $move @param array<int, array{amount: float, base: float}> $taxes @param list<int> $own */
    private function settleTaxes(FakeOdooEnv $env, array $move, array $taxes, int $sign, array $own, string $day): void
    {
        $standing = [];
        foreach ($this->lines($move['id'], 'tax') as $line) {
            $standing[$this->db->value('account.move.line', $line, 'tax_line_id')] = $line;
        }
        foreach ($taxes as $tax => $amount) {
            // Without an account of its own the tax goes where its line went.
            $first = array_values(array_filter($own, fn (int $line): bool => in_array($tax, $this->db->value('account.move.line', $line, 'tax_ids'), true)))[0];
            $line = $standing[$tax] ?? $this->db->add('account.move.line', ['move_id' => $move['id'], 'display_type' => 'tax', 'sequence' => 10000, 'tax_line_id' => $tax, 'name' => $this->db->value('account.tax', $tax, 'name'), 'quantity' => 0.0, 'price_unit' => 0.0, 'discount' => 0.0, 'account_id' => $this->db->value('account.move.line', $first, 'account_id')]);
            $this->setBalance($line, $sign * $amount['amount'], $move, $day, ['tax_base_amount' => $amount['base'] * ($this->major() >= 19 ? $sign : 1), 'partner_id' => $move['partner_id'] ?? false, 'price_subtotal' => 0.0, 'price_total' => 0.0]);
        }
        foreach (array_diff_key($standing, $taxes) as $line) {
            $this->db->remove('account.move.line', $line);
        }
    }

    /** @param array<string, mixed> $move */
    private function settleOwed(FakeOdooEnv $env, array $move, float $owed, string $day): void
    {
        $line = $this->lines($move['id'], 'payment_term')[0] ?? null;
        if ($this->lines($move['id'], 'product') === []) {
            $line === null ?: $this->db->remove('account.move.line', $line);

            return;
        }
        $isSale = in_array($move['move_type'], self::SALES, true);
        $line ??= $this->db->add('account.move.line', ['move_id' => $move['id'], 'display_type' => 'payment_term', 'sequence' => 10000, 'name' => false, 'quantity' => 0.0, 'price_unit' => 0.0, 'discount' => 0.0, 'account_id' => $this->account($move['company_id'], $isSale ? '121000' : '211000')]);
        $this->setBalance($line, $owed, $move, $day, ['partner_id' => $move['partner_id'] ?? false, 'date_maturity' => $day, 'price_subtotal' => 0.0, 'price_total' => 0.0]);
        $others = 0.0;
        foreach (array_diff($this->lines($move['id']), [$line]) as $other) {
            $others += $this->db->value('account.move.line', $other, 'balance');
        }
        $balance = self::round(-$others, 6);
        $this->db->set('account.move.line', $line, ['balance' => $balance, 'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance)]);
    }

    // ---- days that are closed, and numbers -------------------------------------------------------------------------

    /** @param array<string, mixed> $move */
    private function closedUntil(array $move): ?string
    {
        $fields = ['fiscalyear_lock_date', 'hard_lock_date', in_array($move['move_type'], self::SALES, true) ? 'sale_lock_date' : 'purchase_lock_date'];
        $days = array_filter(array_map(fn (string $field): mixed => $move['move_type'] === 'entry' && str_contains($field, '_lock_date') && in_array($field, ['sale_lock_date', 'purchase_lock_date'], true) ? false : $this->db->value('res.company', $move['company_id'], $field), $fields));

        return $days === [] ? null : max($days);
    }

    /** The day it goes into the books: not into a closed period, and a bill of an earlier month at the end of that month. @param array<string, mixed> $move */
    private function bookedOn(array $move): string
    {
        $day = ($move['invoice_date'] ?? false) ?: ($move['move_type'] === 'entry' ? $move['date'] : $this->db->today());
        $closed = $this->closedUntil($move);
        $isClosed = $closed !== null && $day <= $closed;
        $day = $isClosed ? (new DateTimeImmutable($closed))->modify('+1 day')->format('Y-m-d') : $day;
        $today = $this->db->today();
        if (in_array($move['move_type'], self::SALES, true)) {
            return $isClosed ? min($today, substr($day, 0, 4) . '-12-31') : $day;
        }
        if ($move['move_type'] === 'entry' && !$isClosed) {
            return $day;
        }

        return substr($today, 0, 7) > substr($day, 0, 7) ? (new DateTimeImmutable($day))->format('Y-m-t') : max($day, $today);
    }

    /** `INV/2026/`, `BILL/2026/12/`: what stands before the number. */
    private function prefix(int $move): string
    {
        $row = $this->db->row('account.move', $move);
        $journal = $this->db->row('account.journal', $row['journal_id']);
        $isBack = in_array($row['move_type'], ['out_refund', 'in_refund'], true);
        $code = ($isBack ? 'R' : '') . (($row['payment_of_ours'] ?? false) ? 'P' : '') . $journal['code'];

        return in_array($journal['type'], ['sale', 'bank', 'cash', 'credit'], true) ? "{$code}/" . substr($row['date'], 0, 4) . '/' : "{$code}/" . substr($row['date'], 0, 4) . '/' . substr($row['date'], 5, 2) . '/';
    }

    private function numbered(string $prefix, int $number): string
    {
        return $prefix . sprintf(substr_count($prefix, '/') === 2 ? '%05d' : '%04d', $number);
    }

    private function highest(string $prefix, int $journal): int
    {
        $numbers = array_map(fn (int $move): int => (int) substr((string) $this->db->value('account.move', $move, 'name'), strlen($prefix)), $this->db->ids('account.move', static fn (array $row): bool => $row['journal_id'] === $journal && str_starts_with((string) ($row['name'] ?: ''), $prefix)));

        return $numbers === [] ? 0 : max($numbers);
    }

    // ---- figures ---------------------------------------------------------------------------------------------------

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'account.move' => $this->ofMove($id, $field),
            'account.move.line' => $this->ofLine($id, $field),
            'account.payment' => $this->ofPayment($id, $field),
            'account.payment.register' => $field === 'payment_difference' ? $this->owedBy($this->db->value($model, $id, 'line_ids')) - $this->db->value($model, $id, 'amount') : self::NOT_MINE,
            'account.bank.statement.line' => $this->ofBankLine($id, $field),
            'account.account' => $field === 'display_name' ? $this->nameOfAccount($env, $id) : self::NOT_MINE,
            'account.tax' => match (true) {
                $field === 'price_include' && $this->major() >= 18 => $this->isIncluded($id),
                default => self::NOT_MINE,
            },
            'account.analytic.account' => $field === 'balance' ? array_sum(array_map(fn (int $line): float => $this->db->value('account.analytic.line', $line, 'amount'), $this->db->ids('account.analytic.line', [$this->fieldOfPlan($id) => $id]))) + 0.0 : self::NOT_MINE,
            default => self::NOT_MINE,
        };
    }

    private function nameOfAccount(FakeOdooEnv $env, int $account): string
    {
        // From 19.0 on the number is shown to those who keep the books.
        $isShown = $this->major() < 19 || $env->isRoot || $this->db->mayDo($env, 'account.account', 'w');

        return ($isShown ? $this->db->value('account.account', $account, 'code') . ' ' : '') . $this->db->value('account.account', $account, 'name');
    }

    private function ofMove(int $id, string $field): mixed
    {
        $signed = fn (string $name): float => (in_array($this->db->value('account.move', $id, 'move_type'), ['out_refund', 'in_invoice', 'in_receipt'], true) ? -1 : 1) * $this->inCompanyMoney($id, $this->ofMove($id, $name) === self::NOT_MINE ? $this->db->value('account.move', $id, $name) : $this->ofMove($id, $name));

        return match ($field) {
            'invoice_line_ids' => array_values(array_filter($this->lines($id), fn (int $line): bool => $this->db->value('account.move', $id, 'move_type') !== 'entry' && in_array($this->db->value('account.move.line', $line, 'display_type'), self::OWN_LINES, true))),
            'amount_residual' => $this->residual($id),
            'amount_total_signed', 'amount_untaxed_signed', 'amount_tax_signed', 'amount_residual_signed' => $signed(substr($field, 0, -7)),
            'payment_state' => $this->paymentState($id),
            'status_in_payment' => in_array($this->db->value('account.move', $id, 'state'), ['draft', 'cancel'], true) ? $this->db->value('account.move', $id, 'state') : $this->paymentState($id),
            'sequence_number' => preg_match('/(\d+)$/', (string) $this->db->value('account.move', $id, 'name'), $found) === 1 ? (int) $found[1] : 0,
            'invoice_date_due' => $this->db->value('account.move', $id, 'move_type') === 'entry' ? false : ($this->db->value('account.move', $id, 'invoice_date') ?: $this->db->today()),
            'commercial_partner_id' => ($partner = $this->db->value('account.move', $id, 'partner_id')) ? $this->db->raw('res.partner', $partner, 'commercial_partner_id') : false,
            'display_name' => $this->nameOfMove($id),
            'invoice_partner_display_name' => ($partner = $this->db->value('account.move', $id, 'partner_id')) ? $this->db->value('res.partner', $partner, 'name') : false,
            'matched_payment_ids', 'reconciled_payment_ids' => $this->paymentsOf($id),
            default => self::NOT_MINE,
        };
    }

    private function inCompanyMoney(int $move, float $amount): float
    {
        $row = $this->db->row('account.move', $move);
        $own = $this->db->value('res.company', $row['company_id'], 'currency_id');

        return $own === $row['currency_id'] ? $amount + 0.0 : self::round($amount / $this->goods()->rate($row['currency_id'], $row['company_id'], ($row['invoice_date'] ?? false) ?: $row['date']), $this->goods()->decimals($own));
    }

    private function nameOfMove(int $id): string
    {
        $row = $this->db->row('account.move', $id);
        $name = $row['name'] && $row['name'] !== '/' ? $row['name'] : '';
        $reference = ($row['ref'] ?? false) ? " ({$row['ref']})" : '';
        if ($row['state'] !== 'draft') {
            return $name . $reference;
        }
        $kind = ['out_invoice' => 'Draft Invoice', 'out_refund' => 'Draft Credit Note', 'in_invoice' => 'Draft Bill', 'in_refund' => 'Draft Vendor Credit Note', 'out_receipt' => 'Draft Sales Receipt', 'in_receipt' => 'Draft Purchase Receipt', 'entry' => 'Draft Entry'][$row['move_type']];

        return $kind . ($name !== '' ? " {$name}" : ($this->major() < 18 ? " (* {$id})" : '')) . $reference;
    }

    /** What is open of a line: in the money of the company, and in that of the document. @return array{0: float, 1: float} */
    private function open(int $line): array
    {
        $row = $this->db->row('account.move.line', $line);
        if (!($row['account_id'] ?? false) || (!$this->isMatchable($row['account_id']) && !in_array($this->accountType($row['account_id']), ['asset_cash', 'liability_credit_card'], true)) || ($row['display_type'] ?? '') === 'line_note') {
            return [0.0, 0.0];
        }
        if (in_array($this->accountType($row['account_id']), ['asset_cash', 'liability_credit_card'], true) && !$this->isMatchable($row['account_id'])) {
            return [0.0, 0.0];
        }
        [$balance, $inCurrency] = [$row['balance'], $row['amount_currency'] ?? $row['balance']];
        foreach ($this->db->ids('account.partial.reconcile', static fn (array $one): bool => $one['debit_move_id'] === $line || $one['credit_move_id'] === $line) as $partial) {
            $one = $this->db->row('account.partial.reconcile', $partial);
            $isDebit = $one['debit_move_id'] === $line;
            $balance -= ($isDebit ? 1 : -1) * $one['amount'];
            $inCurrency -= $isDebit ? $one['debit_amount_currency'] : -$one['credit_amount_currency'];
        }

        return [self::round($balance, 6), self::round($inCurrency, 6)];
    }

    /** @return list<int> the lines a payment is set against */
    private function owedLines(int $move): array
    {
        return array_values(array_filter($this->lines($move), fn (int $line): bool => ($account = $this->db->value('account.move.line', $line, 'account_id')) && in_array($this->accountType($account), ['asset_receivable', 'liability_payable'], true)));
    }

    private function residual(int $move): float
    {
        $type = $this->db->value('account.move', $move, 'move_type');

        return $type === 'entry' ? 0.0 : self::round(abs(array_sum(array_map(fn (int $line): float => $this->open($line)[1], $this->owedLines($move)))), 6);
    }

    private function paymentState(int $move): string
    {
        $row = $this->db->row('account.move', $move);
        $others = $row['move_type'] === 'entry' ? [] : $this->setAgainst($move);
        $residual = $this->residual($move);
        if ($row['move_type'] === 'entry' || ($others === [] && ($residual > 0 || $row['state'] !== 'posted' || $this->lines($move) === []))) {
            return 'not_paid';
        }
        if ($residual > 0) {
            return 'partial';
        }
        $back = ['out_invoice' => 'out_refund', 'in_invoice' => 'in_refund'][$row['move_type']] ?? null;
        $isAllBack = $others !== [] && array_filter($others, fn (int $other): bool => $this->db->value('account.move', $other, 'move_type') !== $back) === [];

        return $isAllBack ? 'reversed' : 'paid';
    }

    /** @return list<int> the documents whose lines are set against those of this one */
    private function setAgainst(int $move): array
    {
        $found = [];
        $own = $this->owedLines($move);
        foreach ($this->db->ids('account.partial.reconcile') as $partial) {
            $row = $this->db->row('account.partial.reconcile', $partial);
            foreach ([['debit_move_id', 'credit_move_id'], ['credit_move_id', 'debit_move_id']] as [$mine, $theirs]) {
                if (in_array($row[$mine], $own, true)) {
                    $found[] = $this->db->value('account.move.line', $row[$theirs], 'move_id');
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** @return list<int> */
    private function paymentsOf(int $move): array
    {
        $entries = $this->setAgainst($move);

        return $this->db->ids('account.payment', static fn (array $row): bool => in_array($row['move_id'] ?? false, $entries, true));
    }

    private function ofLine(int $id, string $field): mixed
    {
        return match ($field) {
            'amount_residual' => $this->open($id)[0],
            'amount_residual_currency' => $this->open($id)[1],
            'reconciled' => $this->isMatched($id),
            'account_type' => ($account = $this->db->value('account.move.line', $id, 'account_id')) ? $this->accountType($account) : false,
            'display_name' => $this->nameOfMove($this->db->value('account.move.line', $id, 'move_id')) . (($name = $this->db->value('account.move.line', $id, 'name')) ? " {$name}" : ''),
            'payment_id' => $this->db->first('account.payment', ['move_id' => $this->db->value('account.move.line', $id, 'move_id')]) ?? false,
            'company_currency_id' => $this->db->value('res.company', $this->db->raw('account.move', $this->db->value('account.move.line', $id, 'move_id'), 'company_id'), 'currency_id'),
            default => self::NOT_MINE,
        };
    }

    private function isMatched(int $line): bool
    {
        return $this->open($line) === [0.0, 0.0] && $this->db->ids('account.partial.reconcile', static fn (array $one): bool => $one['debit_move_id'] === $line || $one['credit_move_id'] === $line) !== [];
    }

    // ---- posting ---------------------------------------------------------------------------------------------------

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return match ("{$model}.{$method}") {
            'account.move.action_post' => $this->post($env, $ids),
            'account.move.button_draft' => $this->backToDraft($env, $ids),
            'account.move.button_cancel' => $this->cancel($env, $ids),
            'account.move.js_assign_outstanding_line' => $this->assign($env, $ids[0], (int) ($arguments['line_id'] ?? 0)),
            'account.move.js_remove_outstanding_partial' => $this->takeApart($env, (int) ($arguments['partial_id'] ?? 0)),
            'account.move.reversal.refund_moves', 'account.move.reversal.reverse_moves' => $this->db->shape->method($model, $method) === null ? self::NOT_MINE : $this->reverse($env, $ids[0]),
            'account.move.line.reconcile' => $this->reconcileAsUser($env, $ids),
            'account.move.line.remove_move_reconcile' => $this->letGo($env, $ids),
            'account.payment.register.action_create_payments' => $this->registerPayments($env, $ids[0]),
            'account.payment.action_post' => $this->postPayments($env, $ids),
            'account.payment.action_draft' => $this->withdrawPayments($env, $ids, 'draft'),
            'account.payment.action_cancel' => $this->withdrawPayments($env, $ids, $this->major() < 18 ? 'cancel' : 'canceled'),
            default => self::NOT_MINE,
        };
    }

    /** @param list<int> $moves */
    public function post(FakeOdooEnv $env, array $moves): bool
    {
        $this->db->demand($env, 'account.move', 'w');
        $this->db->demandThere($env, 'account.move', $moves);
        foreach ($moves as $move) {
            $this->demandReady($env, $move);
        }
        foreach ($moves as $move) {
            $row = $this->db->row('account.move', $move);
            if ($row['move_type'] !== 'entry' && !($row['invoice_date'] ?? false)) {
                $this->db->set('account.move', $move, ['invoice_date' => $this->db->today()]);
                $this->settle($env, $move);
                $row = $this->db->row('account.move', $move);
            }
            $this->db->set('account.move', $move, ['date' => $this->bookedOn($row)]);
            $isNumbered = $row['name'] && $row['name'] !== '/';
            $prefix = $this->prefix($move);
            $name = $isNumbered ? $row['name'] : $this->numbered($prefix, $this->highest($prefix, $row['journal_id']) + 1);
            $this->db->set('account.move', $move, ['name' => $name, 'state' => 'posted', 'posted_before' => true] + (in_array($row['move_type'], self::SALES, true) && !($row['payment_reference'] ?? false) ? ['payment_reference' => $name] : []));
            $this->addCostOfGoods($env, $move);
            $this->shareOut($env, $move);
            $origin = $row['reversed_entry_id'] ?? false;
            if ($origin && $row['move_type'] !== 'entry' && $this->db->value('account.move', $origin, 'state') === 'posted') {
                $this->match(array_filter([...$this->owedLines($origin), ...$this->owedLines($move)], fn (int $line): bool => $this->open($line)[0] !== 0.0));
            }
        }

        return false;
    }

    private function demandReady(FakeOdooEnv $env, int $move): void
    {
        $row = $this->db->row('account.move', $move);
        if ($row['state'] !== 'draft') {
            throw FakeOdooRefusal::rule("The entry {$row['name']} (id {$move}) must be in draft.");
        }
        if (array_filter($this->lines($move), fn (int $line): bool => !in_array($this->db->value('account.move.line', $line, 'display_type'), ['line_section', 'line_subsection', 'line_note'], true)) === []) {
            throw FakeOdooRefusal::rule($this->major() < 18 ? 'You need to add a line before posting.' : 'Even magicians can\'t post nothing!');
        }
        if ($row['move_type'] === 'entry') {
            return;
        }
        $isSale = in_array($row['move_type'], self::SALES, true);
        if (!($row['partner_id'] ?? false)) {
            throw FakeOdooRefusal::rule($isSale ? "The field 'Customer' is required, please complete it to validate the Customer Invoice." : "The field 'Vendor' is required, please complete it to validate the Vendor Bill.");
        }
        if (!$isSale && !($row['invoice_date'] ?? false)) {
            throw FakeOdooRefusal::rule('The Bill/Refund date is required to validate this document.');
        }
        if ($row['amount_total'] < 0) {
            throw FakeOdooRefusal::rule('You cannot validate an invoice with a negative total amount. You should create a credit note instead. Use the action menu to transform it into a credit note or refund.');
        }
    }

    /** @param list<int> $moves */
    private function backToDraft(FakeOdooEnv $env, array $moves): ?bool
    {
        $this->db->demand($env, 'account.move', 'w');
        foreach ($moves as $move) {
            if ($this->db->value('account.move', $move, 'state') === 'draft') {
                throw FakeOdooRefusal::rule('Only posted/cancelled journal entries can be reset to draft.');
            }
            // 19.0 leaves an invoice that is paid set against its payment, even as a draft.
            $this->major() >= 19 ?: $this->unmatch($this->lines($move));
            foreach ($this->lines($move, 'cogs') as $line) {
                $this->db->remove('account.move.line', $line);
            }
            foreach ($this->db->ids('account.analytic.line', fn (array $row): bool => in_array($row['move_line_id'] ?? false, $this->lines($move), true)) as $line) {
                $this->db->remove('account.analytic.line', $line);
            }
            $this->db->set('account.move', $move, ['state' => 'draft']);
        }

        return $this->major() < 18 ? null : true;
    }

    /** @param list<int> $moves */
    private function cancel(FakeOdooEnv $env, array $moves): null
    {
        $this->db->demand($env, 'account.move', 'w');
        foreach ($moves as $move) {
            $this->unmatch($this->lines($move));
            $this->db->set('account.move', $move, ['state' => 'cancel']);
        }

        return null;
    }

    /** One line of the analytic books for each share. */
    private function shareOut(FakeOdooEnv $env, int $move): void
    {
        foreach ($this->lines($move) as $line) {
            $row = $this->db->row('account.move.line', $line);
            foreach ((array) (($row['analytic_distribution'] ?? false) ?: []) as $account => $share) {
                if (str_contains((string) $account, ',')) {
                    throw new FakeOdooDoesNotKnow('A share over several analytic plans is not simulated.');
                }
                $this->db->add('account.analytic.line', [
                    'name' => $row['name'] ?: $this->db->value('account.move', $move, 'name'), $this->fieldOfPlan((int) $account) => (int) $account, 'amount' => self::round(-$row['balance'] * $share / 100), 'move_line_id' => $line, 'unit_amount' => $row['quantity'],
                    'date' => $this->db->value('account.move', $move, 'date'), 'company_id' => $this->db->value('account.move', $move, 'company_id'), 'general_account_id' => $row['account_id'], 'product_id' => $row['product_id'] ?? false, 'partner_id' => $row['partner_id'] ?? false,
                ]);
            }
        }
    }

    /** Each plan but the first has a field of its own on an analytic line, and then `account_id` is empty. */
    private function fieldOfPlan(int $account): string
    {
        $plan = $this->db->value('account.analytic.account', $account, 'plan_id');

        return $plan === 1 ? 'account_id' : "x_plan{$plan}_id";
    }

    /** @return array<string, mixed> */
    private function reverse(FakeOdooEnv $env, int $window): array
    {
        $this->db->demand($env, 'account.move', 'c');
        $wizard = $this->db->row('account.move.reversal', $window);
        $made = [];
        foreach ($wizard['move_ids'] as $move) {
            $row = $this->db->row('account.move', $move);
            if ($row['state'] !== 'posted') {
                throw FakeOdooRefusal::rule('You can only reverse posted moves.');
            }
            $type = ['out_invoice' => 'out_refund', 'in_invoice' => 'in_refund', 'out_refund' => 'out_invoice', 'in_refund' => 'in_invoice', 'entry' => 'entry'][$row['move_type']] ?? throw new FakeOdooDoesNotKnow('The reversal of a receipt is not simulated.');
            $name = $row['name'];
            $made[] = $this->db->create($env->asRoot()->in($row['company_id']), 'account.move', [
                'move_type' => $type, 'partner_id' => $row['partner_id'] ?? false, 'company_id' => $row['company_id'], 'currency_id' => $row['currency_id'], 'journal_id' => $row['journal_id'], 'reversed_entry_id' => $move, 'date' => $wizard['date'],
                'ref' => ($wizard['reason'] ?? false) ? "Reversal of: {$name}, {$wizard['reason']}" : "Reversal of: {$name}", ...($type === 'entry' ? ['line_ids' => $this->copied($move, true)] : ['invoice_date' => $wizard['date'], 'invoice_line_ids' => $this->copied($move, false)]),
            ]);
        }
        $this->db->set('account.move.reversal', $window, ['new_move_ids' => $made]);

        return $this->window('account.move', 'Reverse Moves', ['default_move_type' => 'out_refund'], count($made) === 1 ? $made[0] : false);
    }

    /** @return list<array{0: int, 1: int, 2: array<string, mixed>}> */
    private function copied(int $move, bool $isEntry): array
    {
        $lines = $isEntry ? $this->lines($move) : $this->ofMove($move, 'invoice_line_ids');

        return array_map(function (int $line) use ($isEntry): array {
            $row = $this->db->row('account.move.line', $line);
            $kept = array_intersect_key($row, array_flip(['name', 'account_id', 'partner_id', 'product_id', 'analytic_distribution', 'purchase_line_id', 'display_type']));

            return [0, 0, $isEntry
                ? ['debit' => $row['credit'], 'credit' => $row['debit']] + $kept
                : $kept + ['quantity' => $row['quantity'], 'price_unit' => $row['price_unit'], 'discount' => $row['discount'], 'tax_ids' => [[6, 0, $row['tax_ids'] ?? []]], 'sale_line_ids' => [[6, 0, $row['sale_line_ids'] ?? []]]]];
        }, $lines);
    }

    /** Pieces on documents that stand: an invoice counts up, a credit note down, and a draft counts already. @param list<int> $lines */
    public function billed(array $lines, string $back): float
    {
        $sum = 0.0;
        foreach ($lines as $line) {
            $move = $this->db->row('account.move', $this->db->value('account.move.line', $line, 'move_id'));
            if ($move['state'] !== 'cancel') {
                $sum += ($move['move_type'] === $back ? -1 : 1) * $this->db->value('account.move.line', $line, 'quantity');
            }
        }

        return $sum;
    }

    // ---- setting one against another -------------------------------------------------------------------------------

    /** @param list<int> $lines */
    private function reconcileAsUser(FakeOdooEnv $env, array $lines): ?bool
    {
        $this->db->demand($env, 'account.move.line', 'w');
        $this->db->demandThere($env, 'account.move.line', $lines);
        if (array_filter($lines, fn (int $line): bool => $this->isMatched($line)) !== []) {
            throw FakeOdooRefusal::rule('You are trying to reconcile some entries that are already reconciled.');
        }
        if (array_filter($lines, fn (int $line): bool => $this->db->raw('account.move.line', $line, 'parent_state') !== 'posted') !== []) {
            throw FakeOdooRefusal::rule('You can only reconcile posted entries.');
        }
        if (count(array_unique(array_map(fn (int $line): int => $this->db->value('account.move.line', $line, 'account_id'), $lines))) > 1) {
            throw FakeOdooRefusal::rule('Entries are not from the same account: ' . implode(', ', array_unique(array_map(fn (int $line): string => $this->nameOfAccount($env->asRoot(), $this->db->value('account.move.line', $line, 'account_id')), $lines))));
        }
        $this->match($lines);

        return null;
    }

    /** @param array<int, int> $lines */
    private function match(array $lines): void
    {
        $debits = array_values(array_filter($lines, fn (int $line): bool => $this->open($line)[0] > 0));
        $credits = array_values(array_filter($lines, fn (int $line): bool => $this->open($line)[0] < 0));
        while ($debits !== [] && $credits !== []) {
            [$debit, $credit] = [$debits[0], $credits[0]];
            [$left, $right] = [$this->open($debit), $this->open($credit)];
            $amount = min($left[0], -$right[0]);
            $company = $this->db->raw('account.move', $this->db->value('account.move.line', $debit, 'move_id'), 'company_id');
            $partial = $this->db->add('account.partial.reconcile', [
                'debit_move_id' => $debit, 'credit_move_id' => $credit, 'amount' => $amount, 'company_id' => $company,
                'debit_amount_currency' => $amount === $left[0] ? $left[1] : self::round($left[1] * $amount / $left[0], 6), 'credit_amount_currency' => $amount === -$right[0] ? -$right[1] : self::round($right[1] * $amount / $right[0], 6),
            ]);
            foreach ([$debit, $credit] as $line) {
                $this->db->touch('account.move.line', $line);
                $this->db->touch('account.move', $this->db->value('account.move.line', $line, 'move_id'));
            }
            $this->demandOneRate($debit, $credit, $partial);
            $this->open($debit)[0] > 0 ?: array_shift($debits);
            $this->open($credit)[0] < 0 ?: array_shift($credits);
        }
        $this->tellPayments($lines);
    }

    private function demandOneRate(int $debit, int $credit, int $partial): void
    {
        foreach ([$debit, $credit] as $line) {
            [$own, $foreign] = $this->open($line);
            if (($own === 0.0) !== ($foreign === 0.0)) {
                throw new FakeOdooDoesNotKnow('An exchange difference between an invoice and its payment is not simulated.');
            }
        }
    }

    /** @param array<int, int> $lines */
    private function unmatch(array $lines): void
    {
        foreach ($this->db->ids('account.partial.reconcile', static fn (array $row): bool => in_array($row['debit_move_id'], $lines, true) || in_array($row['credit_move_id'], $lines, true)) as $partial) {
            $row = $this->db->row('account.partial.reconcile', $partial);
            $this->db->remove('account.partial.reconcile', $partial);
            $this->tellPayments([$row['debit_move_id'], $row['credit_move_id']]);
            foreach ([$row['debit_move_id'], $row['credit_move_id']] as $line) {
                $this->db->touch('account.move', $this->db->value('account.move.line', $line, 'move_id'));
            }
        }
    }

    /** @param list<int> $lines */
    private function letGo(FakeOdooEnv $env, array $lines): null
    {
        $this->db->demand($env, 'account.move.line', 'w');
        $this->unmatch($lines);

        return null;
    }

    private function takeApart(FakeOdooEnv $env, int $partial): ?bool
    {
        $this->db->demand($env, 'account.move', 'w');
        $row = $this->db->row('account.partial.reconcile', $partial);
        $this->db->remove('account.partial.reconcile', $partial);
        $this->tellPayments([$row['debit_move_id'], $row['credit_move_id']]);

        return null;
    }

    /** @return array<string, mixed>|null */
    private function assign(FakeOdooEnv $env, int $move, int $line): ?array
    {
        $this->db->demand($env, 'account.move', 'w');
        $account = $this->db->value('account.move.line', $line, 'account_id');
        $this->match([$line, ...array_filter($this->owedLines($move), fn (int $own): bool => $this->db->value('account.move.line', $own, 'account_id') === $account && !$this->isMatched($own))]);

        return null;
    }

    /** From 18.0 on a payment is `paid` once the bank has seen it. @param array<int, int> $lines */
    private function tellPayments(array $lines): void
    {
        foreach ($lines as $line) {
            $payment = $this->db->first('account.payment', ['move_id' => $this->db->value('account.move.line', $line, 'move_id')]);
            if ($payment !== null && $this->major() >= 18 && in_array($this->db->value('account.payment', $payment, 'state'), ['in_process', 'paid'], true)) {
                $this->db->set('account.payment', $payment, ['state' => $this->ofPayment($payment, 'is_matched') ? 'paid' : 'in_process']);
            }
        }
    }

    // ---- payments --------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function paymentDefaults(FakeOdooEnv $env, array $values): array
    {
        $company = isset($values['journal_id']) ? $this->db->value('account.journal', $values['journal_id'], 'company_id') : ($values['company_id'] ?? $env->company());

        return [
            'state' => 'draft', 'payment_type' => 'inbound', 'partner_type' => 'customer', 'date' => $this->db->today(), 'journal_id' => $this->journal($company, 'bank'), 'company_id' => $company, 'amount' => 0.0,
            'currency_id' => $this->db->value('res.company', $company, 'currency_id'), 'name' => $this->major() < 18 ? '/' : false,
        ];
    }

    private function memoField(): string
    {
        return $this->db->shape->named('account.payment', 'memo', 'ref');
    }

    private function ofPayment(int $id, string $field): mixed
    {
        $row = $this->db->row('account.payment', $id);
        $entry = $row['move_id'] ?? false;
        $of = fn (array $types): array => $entry ? array_values(array_filter($this->lines($entry), fn (int $line): bool => in_array($this->accountType($this->db->value('account.move.line', $line, 'account_id')), $types, true))) : [];
        $company = $row['company_id'];
        $documents = fn (): array => $entry ? $this->setAgainst($entry) : [];
        $ofType = fn (array $types): array => array_values(array_filter($documents(), fn (int $move): bool => in_array($this->db->value('account.move', $move, 'move_type'), $types, true)));

        return match ($field) {
            'is_reconciled' => ($owed = $of(['asset_receivable', 'liability_payable'])) !== [] && array_filter($owed, fn (int $line): bool => !$this->isMatched($line)) === [],
            'is_matched' => ($waiting = $of(['asset_current'])) !== [] && array_filter($waiting, fn (int $line): bool => !$this->isMatched($line)) === [],
            'display_name' => $row['name'] && $row['name'] !== '/' ? $row['name'] : 'Draft Payment',
            'outstanding_account_id' => $this->account($company, $row['payment_type'] === 'inbound' ? '101403' : '101404'),
            'destination_account_id' => $this->account($company, $row['partner_type'] === 'customer' ? '121000' : '211000'),
            'reconciled_invoice_ids' => $ofType(self::SALES),
            'reconciled_bill_ids' => $ofType(['in_invoice', 'in_refund', 'in_receipt']),
            'invoice_ids' => $documents(),
            default => self::NOT_MINE,
        };
    }

    /** The entry of a payment: from the account where it waits for the bank to what is owed. @param array{account: int, amount: float, name: string}|null $rest */
    private function writePayment(FakeOdooEnv $env, int $payment, ?array $rest = null): int
    {
        $row = $this->db->row('account.payment', $payment);
        $sign = $row['payment_type'] === 'inbound' ? 1 : -1;
        $own = $this->db->value('res.company', $row['company_id'], 'currency_id');
        $rate = $own === $row['currency_id'] ? 1.0 : $this->goods()->rate($row['currency_id'], $row['company_id'], $row['date']);
        $line = function (int $account, float $amount, string|false $name) use ($rate, $row, $own): array {
            $balance = self::round($amount / $rate, $this->goods()->decimals($own));

            return [0, 0, ['account_id' => $account, 'name' => $name, 'partner_id' => $row['partner_id'] ?? false, 'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance), 'amount_currency' => $amount, 'currency_id' => $row['currency_id']]];
        };
        $words = 'Manual Payment';
        $lines = [$line($this->ofPayment($payment, 'outstanding_account_id'), $sign * $row['amount'], $words), $line($this->ofPayment($payment, 'destination_account_id'), -$sign * ($row['amount'] + ($rest['amount'] ?? 0.0)), $words)];
        if ($rest !== null) {
            $lines[] = $line($rest['account'], $sign * $rest['amount'], $rest['name']);
        }
        $entry = $this->db->create($env->asRoot()->in($row['company_id']), 'account.move', ['move_type' => 'entry', 'journal_id' => $row['journal_id'], 'date' => $row['date'], 'ref' => $row[$this->memoField()] ?? false, 'partner_id' => $row['partner_id'] ?? false, 'currency_id' => $row['currency_id'], 'line_ids' => $lines]);
        $this->db->set('account.move', $entry, ['payment_of_ours' => true, 'name' => $this->major() < 18 ? '/' : false, $this->db->shape->named('account.move', 'origin_payment_id', 'payment_id') => $payment]);
        $this->db->set('account.payment', $payment, ['move_id' => $entry]);

        return $entry;
    }

    /** @param list<int> $payments @param array{account: int, amount: float, name: string}|null $rest */
    private function postPayments(FakeOdooEnv $env, array $payments, ?array $rest = null): null
    {
        $this->db->demand($env, 'account.payment', 'w');
        foreach ($payments as $payment) {
            $entry = $rest === null ? ($this->db->value('account.payment', $payment, 'move_id') ?: $this->writePayment($env, $payment)) : $this->writePayment($env, $payment, $rest);
            $this->post($env->asRoot(), [$entry]);
            $this->db->set('account.payment', $payment, ['state' => $this->major() < 18 ? 'posted' : 'in_process', 'name' => $this->db->value('account.move', $entry, 'name')]);
        }

        return null;
    }

    /** @param list<int> $payments */
    private function withdrawPayments(FakeOdooEnv $env, array $payments, string $state): null
    {
        $this->db->demand($env, 'account.payment', 'w');
        foreach ($payments as $payment) {
            $entry = $this->db->value('account.payment', $payment, 'move_id');
            if ($entry) {
                $this->unmatch($this->lines($entry));
                $isDropped = $state === 'canceled' && $this->db->value('account.move', $entry, 'state') === 'draft';
                $this->db->set('account.move', $entry, ['state' => $state === 'draft' ? 'draft' : 'cancel']);
                if ($isDropped) {
                    $this->db->unlink($env->asRoot(), 'account.move', [$entry]);
                    $this->db->set('account.payment', $payment, ['move_id' => false]);
                }
            }
            $this->db->set('account.payment', $payment, ['state' => $state]);
        }

        return null;
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function registerDefaults(FakeOdooEnv $env, array $values): array
    {
        $ids = array_values((array) $env->says('active_ids', []));
        $lines = $env->says('active_model') === 'account.move.line' ? $ids : array_merge([], ...array_map(function (int $move): array {
            if ($this->db->value('account.move', $move, 'state') !== 'posted') {
                throw FakeOdooRefusal::rule('You can only register payment for posted journal entries.');
            }

            return $this->owedLines($move);
        }, $ids));
        $lines = array_values(array_filter($lines, fn (int $line): bool => $this->open($line)[0] !== 0.0));
        if ($lines === []) {
            throw FakeOdooRefusal::rule($this->major() >= 19
                ? "There's nothing left to pay for the selected journal items, so no payment registration is necessary. You've got your finances under control like a boss!"
                : "You can't register a payment because there is nothing left to pay on the selected journal items.");
        }
        $moves = array_values(array_unique(array_map(fn (int $line): int => $this->db->value('account.move.line', $line, 'move_id'), $lines)));
        $first = $this->db->row('account.move', $moves[0]);

        return [
            'line_ids' => [[6, 0, $lines]], 'amount' => $this->owedBy($lines), 'payment_date' => $this->db->today(), 'journal_id' => $this->journal($first['company_id'], 'bank'), 'currency_id' => $first['currency_id'], 'company_id' => $first['company_id'],
            'partner_id' => $first['partner_id'] ?? false, 'payment_type' => array_sum(array_map(fn (int $line): float => $this->open($line)[0], $lines)) > 0 ? 'inbound' : 'outbound', 'partner_type' => in_array($first['move_type'], self::SALES, true) ? 'customer' : 'supplier',
            'communication' => $this->wordsFor($moves), 'group_payment' => count($moves) === 1, 'payment_difference_handling' => 'open',
        ];
    }

    /** @param list<int> $moves */
    private function wordsFor(array $moves): string
    {
        $names = array_map(fn (int $move): string => (string) ($this->db->value('account.move', $move, 'payment_reference') ?: $this->db->value('account.move', $move, 'ref') ?: $this->db->value('account.move', $move, 'name')), $moves);

        return count($moves) === 1 || $this->major() < 18 ? implode(' ', $names) : ($this->major() >= 19 ? 'GROUP/' : 'BATCH/') . substr($this->db->today(), 0, 4) . sprintf('/%05d', $this->db->next('payments at once'));
    }

    /** @param list<int> $lines */
    private function owedBy(array $lines): float
    {
        return self::round(abs(array_sum(array_map(fn (int $line): float => $this->open($line)[1], $lines))), 6);
    }

    /** @return array<string, mixed> */
    private function registerPayments(FakeOdooEnv $env, int $window): array
    {
        $this->db->demand($env, 'account.payment', 'c');
        $wizard = $this->db->row('account.payment.register', $window);
        $groups = [];
        foreach ($wizard['line_ids'] as $line) {
            $groups[$wizard['group_payment'] ? 0 : $this->db->value('account.move.line', $line, 'move_id')][] = $line;
        }
        if (count($groups) > 1 && $wizard['amount'] !== $this->owedBy($wizard['line_ids'])) {
            throw new FakeOdooDoesNotKnow('Several invoices with one amount written by hand, and no group_payment, is not simulated.');
        }
        if ($wizard['currency_id'] !== $this->db->value('account.move.line', $wizard['line_ids'][0], 'currency_id')) {
            throw new FakeOdooDoesNotKnow('A payment in another currency than the invoice is not simulated.');
        }
        $made = [];
        foreach ($groups as $lines) {
            $isOne = count($groups) === 1;
            $amount = $isOne ? $wizard['amount'] : $this->owedBy($lines);
            $difference = self::round($this->owedBy($lines) - $amount, 6);
            $rest = $wizard['payment_difference_handling'] === 'reconcile' && $difference !== 0.0 ? ['account' => (int) $wizard['writeoff_account_id'], 'amount' => $difference, 'name' => (string) ($wizard['writeoff_label'] ?? 'Write-Off')] : null;
            $made[] = $payment = $this->db->create($env, 'account.payment', [
                'amount' => $amount, 'date' => $wizard['payment_date'], 'journal_id' => $wizard['journal_id'], 'currency_id' => $wizard['currency_id'], 'partner_id' => $wizard['partner_id'], 'payment_type' => $wizard['payment_type'], 'partner_type' => $wizard['partner_type'],
                $this->memoField() => $isOne ? $wizard['communication'] : $this->wordsFor([$this->db->value('account.move.line', $lines[0], 'move_id')]),
            ]);
            if ($rest !== null && $this->db->value('account.payment', $payment, 'move_id')) {
                $this->db->unlink($env->asRoot(), 'account.move', [$this->db->value('account.payment', $payment, 'move_id')]);
            }
            $this->postPayments($env, [$payment], $rest);
            $this->match([...$lines, ...$this->owedLines($this->db->value('account.payment', $payment, 'move_id'))]);
        }

        $window = $this->window('account.payment', 'Payments', ['create' => false], count($made) === 1 ? $made[0] : false);

        return count($made) === 1 ? array_diff_key($window, ['target' => 0]) : ['domain' => [['id', 'in', $made]]] + array_diff_key($window, ['res_id' => 0, 'target' => 0]);
    }

    // ---- the bank --------------------------------------------------------------------------------------------------

    private function enterBankLine(FakeOdooEnv $env, int $id): void
    {
        $row = $this->db->row('account.bank.statement.line', $id);
        $journal = $this->db->row('account.journal', $row['journal_id']);
        $own = $this->db->value('res.company', $journal['company_id'], 'currency_id');
        [$foreign, $inForeign] = $this->foreignSideOf($row, $own);
        $line = static fn (int $account, float $amount, array $more = []): array => [0, 0, ['account_id' => $account, 'name' => $row['payment_ref'] ?? false, 'debit' => max(0.0, $amount), 'credit' => max(0.0, -$amount)] + $more];
        $entry = $this->db->create($env->asRoot()->in($journal['company_id']), 'account.move', [
            'move_type' => 'entry', 'journal_id' => $journal['id'], 'date' => $row['date'], 'partner_id' => $row['partner_id'] ?? false, 'line_ids' => [
                $line($journal['default_account_id'], $row['amount']),
                $line($journal['suspense_account_id'], -$row['amount'], $foreign === false ? [] : ['currency_id' => $foreign, 'amount_currency' => -$inForeign]),
            ],
        ]);
        $this->db->set('account.move', $entry, ['statement_line_id' => $id, 'name' => false]);
        $this->post($env->asRoot(), [$entry]);
        $this->db->set('account.bank.statement.line', $id, ['move_id' => $entry, 'currency_id' => $own, 'foreign_currency_id' => $foreign, 'amount_currency' => $inForeign]);
    }

    /** The currency of the bank itself is no foreign one and is dropped with its amount. @param array<string, mixed> $row @return array{0: int|false, 1: float} */
    private function foreignSideOf(array $row, int $own): array
    {
        $foreign = $row['foreign_currency_id'] ?? false;
        $amount = (float) ($row['amount_currency'] ?? 0.0);
        if ($foreign === false && $amount !== 0.0) {
            throw FakeOdooRefusal::invalid("You can't provide an amount in foreign currency without specifying a foreign currency.");
        }
        if ($foreign === false || $foreign === $own) {
            return [false, 0.0];
        }
        if ($amount === 0.0 && $this->db->first('res.currency.rate', ['currency_id' => $foreign]) !== null) {
            throw new FakeOdooDoesNotKnow('A bank line with a foreign currency and no amount in it is not simulated where that currency has a rate.');
        }

        return [$foreign, $amount === 0.0 ? (float) $row['amount'] : $amount];
    }

    private function ofBankLine(int $id, string $field): mixed
    {
        if (!in_array($field, ['is_reconciled', 'amount_residual', 'display_name'], true)) {
            return self::NOT_MINE;
        }
        $row = $this->db->row('account.bank.statement.line', $id);
        if ($field === 'display_name') {
            return $this->nameOfMove($row['move_id']);
        }
        $journal = $this->db->row('account.journal', $row['journal_id']);
        $open = 0.0;
        foreach ($this->lines($row['move_id']) as $line) {
            $account = $this->db->value('account.move.line', $line, 'account_id');
            $open += match (true) {
                $account === $journal['default_account_id'] => 0.0,
                $account === $journal['suspense_account_id'] => $this->db->value('account.move.line', $line, 'amount_currency'),
                default => $this->open($line)[0],
            };
        }

        return $field === 'amount_residual' ? $open + 0.0 : $open === 0.0;
    }

    // ---- the value of the goods ------------------------------------------------------------------------------------

    private function isValuedAtOnce(int $product, int $company): bool
    {
        return $this->goods()->isCounted($product) && $this->db->raw('product.product', $product, 'categ_id')
            && $this->db->get($this->db->rootEnv($company), 'product.category', $this->db->raw('product.product', $product, 'categ_id'), 'property_valuation') === 'real_time';
    }

    private function costMethod(int $product, int $company): string
    {
        $category = $this->db->raw('product.product', $product, 'categ_id');

        return $category ? $this->db->get($this->db->rootEnv($company), 'product.category', $category, 'property_cost_method') : 'standard';
    }

    private function cost(int $product, int $company): float
    {
        return $this->db->get($this->db->rootEnv($company), 'product.product', $product, 'standard_price');
    }

    /** Called for every movement that is done. 17.0 and 18.0 write a layer of value for it, and an entry where the goods are valued at once; 19.0 neither. */
    public function goodsMoved(FakeOdooEnv $env, int $move): void
    {
        $row = $this->db->row('stock.move', $move);
        [$product, $company] = [$row['product_id'], $row['company_id']];
        $stock = $this->db->app(FakeOdooStock::class);
        if (!$this->goods()->isCounted($product)) {
            return;
        }
        [$isFrom, $isTo] = [$stock->isShelf($row['location_id']), $stock->isShelf($row['location_dest_id'])];
        if (!$isFrom && !$isTo) {
            $unit = (float) (($row['price_unit'] ?? 0.0) ?: $this->cost($product, $company));
            $this->layer($move, $row['quantity'], $unit * $row['quantity']);
            $this->layer($move, -$row['quantity'], -$unit * $row['quantity']);

            return;
        }
        if ($isFrom === $isTo) {
            return;
        }
        $value = $isTo ? $this->take($row) : -$this->give($row);
        $this->db->set('stock.move', $move, ['value' => abs($value)]);
        $layer = $this->layer($move, $isTo ? $row['quantity'] : -$row['quantity'], $value);
        if ($this->major() < 19 && $this->isValuedAtOnce($product, $company) && $value !== 0.0) {
            $between = $this->account($company, $isTo === !($row['origin_returned_move_id'] ?? false) ? '110200' : '110300');
            $line = static fn (int $account, float $amount): array => [0, 0, ['account_id' => $account, 'debit' => max(0.0, $amount), 'credit' => max(0.0, -$amount)]];
            $entry = $this->db->create($env->asRoot()->in($company), 'account.move', [
                'move_type' => 'entry', 'journal_id' => $this->db->first('account.journal', ['code' => 'STJ', 'company_id' => $company]), 'date' => $this->db->today(),
                'ref' => $this->db->value('stock.picking', $row['picking_id'], 'name') . ' - ' . $this->db->raw('product.product', $product, 'name'), 'line_ids' => [$line($between, -$value), $line($this->account($company, '110100'), $value)],
            ]);
            $this->post($env->asRoot(), [$entry]);
            $this->db->set('stock.valuation.layer', (int) $layer, ['account_move_id' => $entry]);
        }
    }

    private function layer(int $move, float $quantity, float $value): ?int
    {
        return $this->major() >= 19 ? null : $this->db->add('stock.valuation.layer', ['stock_move_id' => $move, 'product_id' => $this->db->value('stock.move', $move, 'product_id'), 'company_id' => $this->db->value('stock.move', $move, 'company_id'), 'quantity' => $quantity, 'value' => $value, 'account_move_id' => false]);
    }

    /** @param array<string, mixed> $move */
    private function take(array $move): float
    {
        [$product, $company, $quantity] = [$move['product_id'], $move['company_id'], $move['quantity']];
        $cost = $this->cost($product, $company);
        $method = $this->costMethod($product, $company);
        $unit = $method === 'standard' ? $cost : (float) (($move['price_unit'] ?? 0.0) ?: $cost);
        if ($method !== 'standard') {
            $there = $this->db->get($this->db->rootEnv($company), 'product.product', $product, 'qty_available') - $quantity;
            $this->db->add('fake.batch', ['product_id' => $product, 'company_id' => $company, 'left' => $quantity, 'unit' => $unit]);
            if ($method === 'average' || $there <= 0) {
                $this->setCost($product, $company, $there > 0 ? ($there * $cost + $quantity * $unit) / ($there + $quantity) : $unit);
            }
        }

        return $quantity * $unit;
    }

    /** @param array<string, mixed> $move */
    private function give(array $move): float
    {
        [$product, $company, $quantity] = [$move['product_id'], $move['company_id'], $move['quantity']];
        $cost = $this->cost($product, $company);
        if ($this->costMethod($product, $company) !== 'fifo') {
            return $quantity * $cost;
        }
        $value = 0.0;
        foreach ($this->db->ids('fake.batch', static fn (array $row): bool => $row['product_id'] === $product && $row['company_id'] === $company && $row['left'] > 0) as $batch) {
            $row = $this->db->row('fake.batch', $batch);
            $part = min($quantity, $row['left']);
            $this->db->set('fake.batch', $batch, ['left' => $row['left'] - $part]);
            $value += $part * $row['unit'];
            $quantity -= $part;
            if ($quantity <= 0) {
                break;
            }
        }
        $next = $this->db->first('fake.batch', static fn (array $row): bool => $row['product_id'] === $product && $row['company_id'] === $company && $row['left'] > 0);
        $next === null ?: $this->setCost($product, $company, $this->db->row('fake.batch', $next)['unit']);

        return $value + $quantity * $cost;
    }

    private function setCost(int $product, int $company, float $cost): void
    {
        $this->db->set('product.product', $product, ['standard_price@' => [$company => $cost] + ($this->db->row('product.product', $product)['standard_price@'] ?? [])]);
    }

    /** The invoice of goods that are valued at once carries their cost by itself. */
    private function addCostOfGoods(FakeOdooEnv $env, int $move): void
    {
        $row = $this->db->row('account.move', $move);
        if (!in_array($row['move_type'], ['out_invoice', 'out_refund'], true) || !$this->db->value('res.company', $row['company_id'], 'anglo_saxon_accounting')) {
            return;
        }
        foreach ($this->lines($move, 'product') as $line) {
            $of = $this->db->row('account.move.line', $line);
            $product = $of['product_id'] ?? false;
            if (!$product || !$this->isValuedAtOnce($product, $row['company_id'])) {
                continue;
            }
            $cost = self::round($of['quantity'] * $this->unitCost($of, $row['company_id']), $this->goods()->decimals($this->db->value('res.company', $row['company_id'], 'currency_id')));
            $cost = $row['move_type'] === 'out_refund' ? -$cost : $cost;
            foreach ([[$this->major() >= 19 ? '110100' : '110300', -$cost], ['600000', $cost]] as [$code, $balance]) {
                $this->db->add('account.move.line', [
                    'move_id' => $move, 'display_type' => 'cogs', 'name' => $of['name'], 'product_id' => $product, 'account_id' => $this->account($row['company_id'], $code), 'quantity' => $of['quantity'], 'price_unit' => 0.0, 'discount' => 0.0, 'balance' => $balance,
                    'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance), 'amount_currency' => $balance, 'currency_id' => $row['currency_id'], 'partner_id' => $row['partner_id'] ?? false,
                ]);
            }
        }
    }

    /** What the delivered pieces of this sale cost, or, before anything left, what the goods cost now. @param array<string, mixed> $line */
    private function unitCost(array $line, int $company): float
    {
        $moves = $this->db->ids('stock.move', static fn (array $row): bool => in_array($row['sale_line_id'] ?? false, $line['sale_line_ids'] ?? [], true) && $row['state'] === 'done' && !($row['origin_returned_move_id'] ?? false) && isset($row['value']));
        $pieces = array_sum(array_map(fn (int $move): float => $this->db->value('stock.move', $move, 'quantity'), $moves));

        return $pieces > 0 ? array_sum(array_map(fn (int $move): float => $this->db->row('stock.move', $move)['value'], $moves)) / $pieces : $this->cost($line['product_id'], $company);
    }
}
