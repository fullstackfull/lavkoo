<?php

namespace Tests\Support\Odoo;

/** What an employee paid: over a report before 19.0, by itself from 19.0 on. */
final class FakeOdooExpenses extends FakeOdooApp
{
    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        return match ($model) {
            'hr.employee' => ['company_id' => $env->company(), 'active' => true],
            'hr.expense' => $this->expenseDefaults($env, $values),
            'hr.expense.sheet' => ['company_id' => $env->company(), 'state' => 'draft'],
            'hr.expense.post.wizard' => ['accounting_date' => $this->db->today()],
            default => [],
        };
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function expenseDefaults(FakeOdooEnv $env, array $values): array
    {
        $company = (int) ($values['company_id'] ?? $env->company());
        $product = $values['product_id'] ?? false;
        $cost = $product ? $this->db->get($env->asRoot()->in($company), 'product.product', $product, 'standard_price') : 0.0;
        $employee = $this->db->first('hr.employee', ['user_id' => $env->userId]);

        return [
            'state' => 'draft', 'company_id' => $company, 'employee_id' => $values['employee_id'] ?? $employee ?? false, 'date' => $this->db->today(), 'quantity' => 1.0, 'payment_mode' => 'own_account',
            'currency_id' => $this->db->value('res.company', $company, 'currency_id'), 'price_unit' => $cost, 'name' => $product ? $this->db->label($env, 'product.product', $product) : false,
            'tax_ids' => [[6, 0, $product ? $this->db->app(FakeOdooBooks::class)->taxesOf($product, 'supplier_taxes_id', $company) : []]],
        ];
    }

    public function beforeChange(FakeOdooEnv $env, string $model, int $id, array $values): void
    {
        $figures = ['total_amount', 'total_amount_currency', 'quantity', 'price_unit', 'product_id', 'tax_ids', 'currency_id'];
        if ($model === 'hr.expense' && $this->entryOf($id) !== false && array_intersect(array_keys($values), $figures) !== []) {
            throw new FakeOdooDoesNotKnow('A changed amount of an expense that is in the books is not simulated.');
        }
    }

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'hr.expense' => $this->ofExpense($id, $field),
            'hr.expense.sheet' => $this->ofSheet($id, $field),
            'hr.employee' => $field === 'work_contact_id' ? $this->contactOf($id) : self::NOT_MINE,
            default => self::NOT_MINE,
        };
    }

    private function contactOf(int $employee): int|false
    {
        $user = $this->db->value('hr.employee', $employee, 'user_id');

        return $this->db->value('hr.employee', $employee, 'work_contact_id') ?: ($user ? $this->db->value('res.users', $user, 'partner_id') : false);
    }

    private function totalOf(int $expense): float
    {
        $row = $this->db->row('hr.expense', $expense);

        return (float) ($row['total_amount_currency'] ?? $row['total_amount'] ?? self::round($row['price_unit'] * $row['quantity'], $this->decimalsOf($expense)));
    }

    private function decimalsOf(int $expense): int
    {
        return $this->db->app(FakeOdooCatalogue::class)->decimals($this->db->value('hr.expense', $expense, 'currency_id'));
    }

    /** The tax of an expense is always inside what was paid. */
    private function untaxedOf(int $expense): float
    {
        $share = 0.0;
        foreach ($this->db->value('hr.expense', $expense, 'tax_ids') as $tax) {
            if ($this->db->value('account.tax', $tax, 'amount_type') !== 'percent') {
                throw new FakeOdooDoesNotKnow('Of the taxes of an expense only percent is simulated.');
            }
            $share += $this->db->value('account.tax', $tax, 'amount') / 100;
        }

        return self::round($this->totalOf($expense) / (1 + $share), $this->decimalsOf($expense));
    }

    private function entryOf(int $expense): int|false
    {
        $line = $this->db->first('account.move.line', ['expense_id' => $expense]);

        return $line === null ? false : $this->db->value('account.move.line', $line, 'move_id');
    }

    private function ofExpense(int $id, string $field): mixed
    {
        $entry = fn (): int|false => $this->entryOf($id);

        return match ($field) {
            'total_amount', 'total_amount_currency' => $this->totalOf($id),
            'untaxed_amount', 'untaxed_amount_currency' => $this->untaxedOf($id),
            'tax_amount', 'tax_amount_currency' => self::round($this->totalOf($id) - $this->untaxedOf($id), $this->decimalsOf($id)),
            'account_move_id' => $entry(),
            'state' => $this->stateOf($id),
            'nb_attachment' => count($this->db->ids('ir.attachment', ['res_model' => 'hr.expense', 'res_id' => $id])),
            'attachment_ids' => $this->db->ids('ir.attachment', ['res_model' => 'hr.expense', 'res_id' => $id]),
            default => self::NOT_MINE,
        };
    }

    private function stateOf(int $expense): string
    {
        $sheet = $this->db->value('hr.expense', $expense, 'sheet_id');
        if ($this->major() < 19) {
            return $sheet ? ['draft' => 'reported', 'submit' => 'submitted', 'approve' => 'approved', 'post' => 'done', 'done' => 'done', 'cancel' => 'refused'][$this->sheetState($sheet)] : 'draft';
        }
        $entry = $this->entryOf($expense);
        if ($entry !== false && $this->db->value('account.move', $entry, 'state') !== 'cancel') {
            return ['paid' => 'paid', 'in_payment' => 'in_payment', 'partial' => 'in_payment'][$this->db->raw('account.move', $entry, 'payment_state')] ?? 'posted';
        }

        return ($this->db->value('hr.expense', $expense, 'approval_state') ?: 'draft');
    }

    private function sheetState(int $sheet): string
    {
        $entries = $this->entriesOf($sheet);
        $stored = $this->db->value('hr.expense.sheet', $sheet, 'state') ?: 'draft';

        return $entries === [] ? $stored : ($this->db->raw('account.move', $entries[0], 'payment_state') === 'paid' ? 'done' : 'post');
    }

    /** @return list<int> */
    private function entriesOf(int $sheet): array
    {
        return array_values(array_unique(array_filter(array_map($this->entryOf(...), $this->db->ids('hr.expense', ['sheet_id' => $sheet])))));
    }

    private function ofSheet(int $id, string $field): mixed
    {
        $sum = fn (callable $of): float => array_sum(array_map($of, $this->db->ids('hr.expense', ['sheet_id' => $id]))) + 0.0;

        return match ($field) {
            'total_amount' => $sum($this->totalOf(...)),
            'untaxed_amount' => $sum($this->untaxedOf(...)),
            'state' => $this->sheetState($id),
            'account_move_ids' => $this->entriesOf($id),
            'payment_state' => $this->entriesOf($id) === [] ? 'not_paid' : $this->db->raw('account.move', $this->entriesOf($id)[0], 'payment_state'),
            default => self::NOT_MINE,
        };
    }

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return match ("{$model}.{$method}") {
            'hr.expense.action_submit' => $this->decide($env, $ids, [false], 'submitted'),
            'hr.expense.action_approve' => $this->decide($env, $ids, ['submitted'], 'approved'),
            'hr.expense.action_refuse' => $this->decide($env, $ids, ['submitted', 'approved'], 'refused'),
            'hr.expense.action_reset' => $this->decide($env, $ids, ['submitted', 'approved', 'refused'], false),
            'hr.expense.action_post' => $this->askHowToPost($env, $ids),
            'hr.expense.post.wizard.action_post_entry' => $this->postAll($env, array_values((array) $env->says('active_ids', [])), $this->db->value('hr.expense.post.wizard', $ids[0], 'accounting_date')),
            'hr.expense.sheet.action_submit_sheet' => $this->decideSheet($env, $ids, 'submit'),
            'hr.expense.sheet.action_approve_expense_sheets' => $this->decideSheet($env, $ids, 'approve'),
            'hr.expense.sheet.action_sheet_move_post', 'hr.expense.sheet.action_sheet_move_create' => $this->db->shape->method($model, $method) === null ? self::NOT_MINE : $this->postSheets($env, $ids),
            default => self::NOT_MINE,
        };
    }

    /** @param list<int> $ids @param list<string|false> $from */
    private function decide(FakeOdooEnv $env, array $ids, array $from, string|false $to): null
    {
        $this->db->demand($env, 'hr.expense', 'w');
        foreach ($ids as $id) {
            if (in_array($this->db->value('hr.expense', $id, 'approval_state'), $from, true) && $this->entryOf($id) === false) {
                $this->db->set('hr.expense', $id, ['approval_state' => $to]);
            }
        }

        return null;
    }

    /** @param list<int> $ids @return array<string, mixed> */
    private function askHowToPost(FakeOdooEnv $env, array $ids): array
    {
        $this->demandApproved($ids);

        return $this->window('hr.expense.post.wizard', 'Post expenses paid by the employee', ['active_ids' => $ids]);
    }

    /** @param list<int> $ids */
    private function demandApproved(array $ids): void
    {
        foreach ($ids as $id) {
            if ($this->stateOf($id) !== 'approved') {
                throw FakeOdooRefusal::rule('You can only generate an accounting entry for approved expense(s).');
            }
        }
    }

    /** One receipt for each employee, dated by the window and not by the expense. @param list<int> $ids @return array<string, mixed> */
    private function postAll(FakeOdooEnv $env, array $ids, string|false $day): array
    {
        $this->demandApproved($ids);
        $ofEach = [];
        foreach ($ids as $id) {
            $ofEach[$this->db->value('hr.expense', $id, 'employee_id')][] = $id;
        }
        $made = array_map(fn (array $expenses): int => $this->post($env, $expenses, 'in_receipt', $day), array_values($ofEach));

        return $this->window('account.move', 'New expense entries', [], count($made) === 1 ? $made[0] : false);
    }

    /** @param list<int> $sheets */
    private function decideSheet(FakeOdooEnv $env, array $sheets, string $state): null
    {
        $this->db->demand($env, 'hr.expense.sheet', 'w');
        foreach ($sheets as $sheet) {
            $this->entriesOf($sheet) === [] && $this->db->set('hr.expense.sheet', $sheet, ['state' => $state]);
        }

        return null;
    }

    /** @param list<int> $sheets */
    private function postSheets(FakeOdooEnv $env, array $sheets): null
    {
        $this->db->demand($env, 'hr.expense.sheet', 'w');
        foreach ($sheets as $sheet) {
            if ($this->sheetState($sheet) !== 'approve') {
                throw FakeOdooRefusal::rule('You can only generate accounting entry for approved expense(s).');
            }
            $this->post($env, $this->db->ids('hr.expense', ['sheet_id' => $sheet]), 'in_invoice');
        }

        return null;
    }

    /** @param list<int> $expenses */
    private function post(FakeOdooEnv $env, array $expenses, string $kind, string|false $day = false): int
    {
        $first = $this->db->row('hr.expense', $expenses[0]);
        foreach ($expenses as $expense) {
            if ($this->db->value('hr.expense', $expense, 'payment_mode') !== 'own_account') {
                throw new FakeOdooDoesNotKnow('The entry of an expense paid by the company is not simulated: only what an employee paid.');
            }
            if ($this->db->value('hr.expense', $expense, 'tax_ids') !== []) {
                throw new FakeOdooDoesNotKnow('The entry of an expense with a tax is not simulated: ask the lab to add it.');
            }
        }
        $root = $env->asRoot()->in($first['company_id']);
        $entry = $this->db->create($root, 'account.move', [
            'move_type' => $kind, 'company_id' => $first['company_id'], 'partner_id' => $this->contactOf($first['employee_id']), 'invoice_date' => $day ?: $first['date'], 'currency_id' => $first['currency_id'],
            'ref' => match (true) {
                $this->major() < 19 && ($first['sheet_id'] ?? false) => $this->db->value('hr.expense.sheet', $first['sheet_id'], 'name'),
                count($expenses) > 1 => 'Expenses of ' . $this->db->value('hr.employee', $first['employee_id'], 'name'),
                default => $first['name'],
            },
            'invoice_line_ids' => array_map(fn (int $expense): array => [0, 0, [
                'name' => $this->db->value('hr.employee', $first['employee_id'], 'name') . ': ' . $this->db->value('hr.expense', $expense, 'name'), 'product_id' => $this->db->value('hr.expense', $expense, 'product_id'), 'quantity' => 1.0,
                'price_unit' => $this->totalOf($expense), 'tax_ids' => [[6, 0, []]], 'expense_id' => $expense, 'analytic_distribution' => $this->db->value('hr.expense', $expense, 'analytic_distribution'),
            ]], $expenses),
        ]);
        $this->db->app(FakeOdooBooks::class)->post($root, [$entry]);

        return $entry;
    }
}
