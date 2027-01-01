<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Models\ShopExpense;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Illuminate\Http\UploadedFile;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** An expense on its way through the outbox, the gate and the writing door as they are, to an Odoo that is not. */
class ExpensesThroughTheEngineTest extends ExpensesTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    private OdooInMemory $odoo;

    private OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        $this->switchOn(ExpenseSettings::TO_ODOO);
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->odoo = $this->books();
        $this->scope = $this->openOdooScope(account: $this->odooEngineConnection(), country: 'SA');
        $this->setOdooPolicy($this->scope, OdooDomain::Expenses, SyncDirection::ToOdoo, ['settings' => [
            'journal' => 5, 'purchase_tax' => 9, 'accounts' => ['rent' => 600], 'analytics' => ['department:Shop' => 71, 'department:Store' => 72],
        ]]);
        app(LinkBook::class)->tie($this->scope, new LocalRef('supplier', '1'), new RemoteRef('res.partner', 501));
    }

    public function test_one_bill_with_its_paper_reaches_the_books_and_is_posted_once_by_whoever_may(): void
    {
        $expense = $this->write(['shares' => $this->threeQuartersAndOne()]);
        app(ExpensePapers::class)->keep($expense, UploadedFile::fake()->createWithContent('bill.pdf', "%PDF-1.4\nrent"), 'bill', $this->admin(self::MAKER));
        $expense = $this->approve(app(ExpenseApprovals::class)->submit($expense, $this->admin(self::MAKER)));
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));

        $this->assertSame(['told' => 1], $this->run10Times(), $this->reasons());
        $this->assertCount(1, $this->odoo->records['account.move']);
        $this->assertCount(1, $this->odoo->records['ir.attachment']);
        $bill = reset($this->odoo->records['account.move']);
        $this->assertSame([['71' => 75, '72' => 25], 100.0, [[6, 0, [9]]]], [$bill['invoice_line_ids'][0][2]['analytic_distribution'], (float) $bill['invoice_line_ids'][0][2]['price_unit'], $bill['invoice_line_ids'][0][2]['tax_ids']]);
        $this->assertSame(SendingState::Sent, $expense->refresh()->sending_state);

        app(ExpenseSending::class)->post($expense, $this->admin(self::DIRECTOR));
        $this->assertSame(['held' => 1], app(TellingRun::class)->run(), 'posting has a switch of its own');
        $this->assertSame('operation_closed', OdooEvent::query()->where('name', 'expense.post')->value('reason'));
        OdooPolicy::query()->update(['operations' => json_encode(['expenses.post_supplier_bill'])]);
        OdooEvent::query()->update(['due_at' => now()->subMinute()]);
        $this->assertSame(['told' => 1], $this->run10Times(), $this->reasons());
        $this->assertSame(1, $this->odoo->countCalls('action_post'));
        $this->assertSame('posted', reset($this->odoo->records['account.move'])['state']);
    }

    public function test_an_answer_that_was_lost_makes_no_second_bill(): void
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->odoo->nextWrites = ['lost_after'];
        $this->run10Times();

        $this->assertCount(1, $this->odoo->records['account.move']);
        $this->assertSame(1, $this->odoo->countCalls('create'));
        $this->assertSame(SendingState::Sent, $expense->refresh()->sending_state);
    }

    public function test_what_was_held_back_is_told_when_it_is_asked_for_again(): void
    {
        $settings = OdooPolicy::query()->sole()->settings;
        OdooPolicy::query()->sole()->update(['settings' => ['journal' => null] + $settings]);
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->run10Times();
        $this->assertSame([SendingState::Held, 'expense_odoo_no_journal'], [$expense->refresh()->sending_state, $expense->sending_reason]);

        OdooPolicy::query()->sole()->update(['settings' => $settings]);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->run10Times();
        $this->assertSame(SendingState::Sent, $expense->refresh()->sending_state, $this->reasons());
    }

    public function test_a_tax_that_odoo_books_as_a_cost_holds_the_bill_back(): void
    {
        $this->odoo->records['account.tax.repartition.line'][1]['use_in_tax_closing'] = false;
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->run10Times();

        $this->assertSame([SendingState::Held, 'expense_odoo_tax_does_not_come_back'], [$expense->refresh()->sending_state, $expense->sending_reason]);
        $this->assertArrayNotHasKey('account.move', $this->odoo->records);
    }

    public function test_a_right_that_was_taken_away_meanwhile_sends_and_posts_nothing(): void
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        app(ExpenseSettings::class)->save(switches: [ExpenseSettings::ENTRY => true, ExpenseSettings::TO_ODOO => true], roles: [ExpenseAbility::Send->value => [self::ROLE_OF_DIRECTORS]]);
        $this->run10Times();

        $this->assertArrayNotHasKey('account.move', $this->odoo->records);
        $this->assertSame([SendingState::Held, 'expense_you_may_not_do_this'], [$expense->refresh()->sending_state, $expense->sending_reason]);
    }

    public function test_a_bill_that_odoo_added_up_otherwise_is_not_posted(): void
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->run10Times();
        OdooPolicy::query()->update(['operations' => json_encode(['expenses.post_supplier_bill'])]);
        $id = array_key_first($this->odoo->records['account.move']);
        $this->odoo->records['account.move'][$id]['amount_total'] = 120.01;
        app(ExpenseSending::class)->post($expense->refresh(), $this->admin(self::DIRECTOR));
        $this->run10Times();

        $this->assertSame(0, $this->odoo->countCalls('action_post'));
        $this->assertSame(PostingState::NotPosted, $expense->refresh()->posting_state);
        $this->assertSame(translate('expense_odoo_holds_another_amount'), $expense->moments()->where('what', 'held_back')->sole()->said());
    }

    public function test_with_the_expenses_or_the_engine_off_nothing_is_asked_of_odoo(): void
    {
        $calls = count($this->odoo->calls);
        $expense = $this->approved();
        $this->switchOn();
        $this->assertRefused('expense_odoo_is_not_connected', fn () => app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER)));
        $this->switchOn(ExpenseSettings::TO_ODOO);
        config(['odoo.enabled' => false]);
        $this->assertRefused('expense_odoo_no_place_for_this_company', fn () => app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER)));

        $this->assertSame([$calls, 0], [count($this->odoo->calls), OdooEvent::query()->count()]);
        $this->assertSame(SendingState::NotSent, ShopExpense::query()->sole()->sending_state);
    }

    public function test_a_document_that_odoo_does_not_show_is_a_word_and_no_error(): void
    {
        $expense = $this->approved();
        unset($this->odoo->shapes['account.move']);

        $this->assertRefused('expense_odoo_did_not_answer', fn () => app(ExpenseSending::class)->tie($expense, 300, $this->admin(self::MANAGER)));
    }

    /** @return array<string, int> how the events of the first run ended */
    private function run10Times(): array
    {
        $first = app(TellingRun::class)->run();
        foreach (range(2, 10) as $ignored) {
            app(TellingRun::class)->run();
        }

        return $first;
    }

    private function reasons(): string
    {
        return (string) json_encode(OdooEvent::query()->get(['name', 'state', 'reason']));
    }

    private function books(): OdooInMemory
    {
        $odoo = (new OdooInMemory(self::ODOO_HOST))->listen();
        $of = static fn (string $type, array $names): array => array_fill_keys($names, ['type' => $type]);
        $company = ['company_id' => ['type' => 'many2one', 'relation' => 'res.company'], 'id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime']];
        $odoo->shapes += [
            'res.currency' => $of('integer', ['id']) + $of('char', ['name']),
            'account.move' => $company + $of('many2one', ['partner_id', 'journal_id', 'currency_id']) + $of('char', ['ref', 'payment_reference', 'invoice_origin', 'move_type', 'state', 'payment_state'])
                + $of('date', ['invoice_date', 'date', 'invoice_date_due']) + $of('monetary', ['amount_total', 'amount_residual']) + ['invoice_line_ids' => ['type' => 'one2many', 'relation' => 'account.move.line']],
            'account.move.line' => $company + $of('char', ['name']) + $of('float', ['quantity', 'price_unit']) + $of('many2one', ['account_id']) + $of('many2many', ['tax_ids']) + $of('json', ['analytic_distribution']),
            'ir.attachment' => $company + $of('char', ['name', 'res_model', 'mimetype']) + $of('text', ['description']) + $of('binary', ['datas']) + $of('many2one_reference', ['res_id']),
        ];
        $odoo->shapes['account.tax.repartition.line'] = $company + $of('many2one', ['tax_id']) + $of('selection', ['document_type', 'repartition_type']) + $of('boolean', ['use_in_tax_closing']);
        $odoo->records['account.tax.repartition.line'] = [1 => ['tax_id' => 9, 'document_type' => 'invoice', 'repartition_type' => 'tax', 'use_in_tax_closing' => true, 'company_id' => 1]];
        $odoo->records['res.currency'] = [3 => ['name' => 'SAR']];
        $odoo->methods['account.move.action_post'] = static function (OdooInMemory $odoo, array $ids): bool {
            $odoo->put('account.move', ['state' => 'posted'], $ids[0]);

            return false;
        };
        $odoo->beforeAnswer = static function (string $model, string $method) use ($odoo): void {
            if ($model !== 'account.move' || $method !== 'create') {
                return;
            }
            $id = array_key_last($odoo->records['account.move']);
            $net = array_sum(array_map(static fn (array $line): float => $line[2]['quantity'] * $line[2]['price_unit'], $odoo->records['account.move'][$id]['invoice_line_ids']));
            $odoo->records['account.move'][$id] += ['state' => 'draft', 'amount_total' => round($net * 1.2, 2)];
        };

        return $odoo;
    }
}
