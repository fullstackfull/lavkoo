<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\MatchingState;
use App\Enums\Expenses\PaymentState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\SyncDirection;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseEvents;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpensePayments;
use App\Services\Odoo\Expenses\ExpenseRows;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\HearsBills;
use App\Services\Odoo\Expenses\HearsEmployeeExpenses;
use App\Services\Odoo\Expenses\TellsExpenses;
use Illuminate\Http\UploadedFile;

class ExpenseOdooTest extends ExpensesTestCase
{
    private BooksInMemory $books;

    protected function setUp(): void
    {
        parent::setUp();
        $this->switchOn(ExpenseSettings::TO_ODOO, ExpenseSettings::FROM_ODOO);
        $this->books = $this->connect();
        $this->books->tie($this->scope('SA'), new LocalRef(type: 'supplier', id: '1'), new RemoteRef(model: 'res.partner', id: 501));
    }

    public function test_an_approved_expense_becomes_one_bill_with_its_papers_however_often_it_is_told(): void
    {
        $expense = $this->write(['shares' => $this->threeQuartersAndOne()]);
        app(ExpensePapers::class)->keep($expense, UploadedFile::fake()->createWithContent('bill.pdf', "%PDF-1.4\nrent"), 'bill', $this->admin(self::MAKER));
        $this->assertRefused('expense_is_sent_after_approval', fn () => app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER)));
        $expense = $this->approve(app(ExpenseApprovals::class)->submit($expense, $this->admin(self::MAKER)));

        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->assertSame(SendingState::Waiting, $expense->refresh()->sending_state);
        foreach (range(1, 10) as $ignored) {
            $this->books->handle(app(TellsExpenses::class));
        }

        $this->assertCount(1, $this->books->records['account.move']);
        $this->assertCount(1, $this->books->records['ir.attachment']);
        $bill = $this->bill();
        $this->assertSame([11, 501, 5, 'in_invoice', 'R-77', '2027-03-31', 'draft'], [$bill['company_id'], $bill['partner_id'], $bill['journal_id'], $bill['move_type'], $bill['ref'], $bill['invoice_date_due'], $bill['state']]);
        $this->assertSame(['account_id' => 600, 'analytic_distribution' => ['71' => 75.0, '72' => 25.0], 'tax_ids' => [[6, 0, [9]]]], array_intersect_key($bill['invoice_line_ids'][0][2], ['account_id' => 1, 'analytic_distribution' => 1, 'tax_ids' => 1]));
        $this->assertSame('120.000', $bill['amount_total']);
        $this->assertSame(SendingState::Sent, $expense->refresh()->sending_state);
        $this->assertRefused('expense_stands_in_odoo', fn () => app(ExpenseBook::class)->change($expense, $this->typed(['net' => '1']), $this->admin(self::MANAGER), $expense->version));
        foreach ($this->books->asked as $write) {
            $this->assertSame([], array_diff(array_keys($write->values()), $write->mayFill()));
        }
    }

    public function test_a_lost_answer_finds_the_bill_and_makes_no_second(): void
    {
        $this->sent(losingTheAnswer: true);

        $this->assertCount(1, $this->books->records['account.move']);
        $this->assertSame(SendingState::Waiting, ShopExpense::query()->sole()->sending_state, 'an unknown answer is not called sent');

        $this->books->handle(app(TellsExpenses::class));
        $this->assertCount(1, $this->books->records['account.move']);
        $this->assertSame(SendingState::Sent, ShopExpense::query()->sole()->sending_state);
    }

    public function test_what_changed_since_it_was_told_is_not_sent(): void
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        ShopExpense::query()->update(['net' => '1', 'total' => '21']);

        $this->books->handle(app(TellsExpenses::class));

        $this->assertSame([], $this->books->records['account.move']);
    }

    public function test_what_is_missing_holds_it_back_by_name(): void
    {
        foreach ([
            'expense_odoo_no_partner' => ['supplier_id' => 2], 'expense_odoo_no_account' => ['category' => 'telecoms'], 'expense_odoo_no_analytic' => ['shares' => [['kind' => 'department', 'target' => 'Unknown', 'percent' => '100']]],
            'expense_odoo_no_currency' => ['currency' => 'EUR'], 'expense_odoo_tie_the_bank_entry' => ['document_type' => 'bank_deduction', 'net' => '33'],
        ] as $reason => $change) {
            $expense = $this->approved($change + ['document_number' => $reason]);
            app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
            $this->books->handle(app(TellsExpenses::class));
            $this->assertSame([SendingState::Held, $reason], [$expense->refresh()->sending_state, $expense->sending_reason]);
        }
        $this->assertSame([], $this->books->records['account.move']);
        $this->assertSame([], $this->books->asked);
    }

    public function test_posting_and_paying_in_the_books_come_back_once(): void
    {
        $expense = $this->sent();
        $this->assertRefused('expense_you_may_not_do_this', fn () => app(ExpenseSending::class)->post($expense, $this->admin(self::MANAGER)));
        app(ExpenseSending::class)->post($expense, $this->admin(self::DIRECTOR));
        $this->books->handle(app(TellsExpenses::class));
        $this->assertSame('posted', $this->bill()['state']);

        $this->assertSame(InboundResult::Updated, $this->hear());
        $this->assertSame([PostingState::Posted, MatchingState::Matched, PaymentState::Unpaid], $this->statesOf($expense));

        $this->books->records['account.move'][101]['amount_residual'] = '50';
        $this->assertSame(InboundResult::Updated, app(HearsBills::class)->preview($this->scope('SA'), $this->record()), 'a preview says so');
        $this->assertSame('120.000000', $expense->refresh()->open_amount, 'and changes nothing');
        $this->assertSame([InboundResult::Updated, InboundResult::Unchanged, InboundResult::Unchanged], [$this->hear(), $this->hear(), $this->hear()]);

        $this->assertSame('50.000000', $expense->refresh()->open_amount);
        $this->assertSame([PostingState::Posted, MatchingState::Matched, PaymentState::Partial], $this->statesOf($expense));
        $this->assertSame(['70.000000'], ShopExpensePayment::query()->pluck('amount')->all());
    }

    public function test_a_payment_written_down_here_first_is_not_taken_a_second_time_from_the_books(): void
    {
        $expense = $this->sent();
        $this->books->records['account.move'][101]['state'] = 'posted';
        app(ExpensePayments::class)->record($expense, ['amount' => '70', 'paid_on' => '2027-03-05', 'reference' => 'T-1'], $this->admin(self::MANAGER));

        $this->hear();
        $this->assertSame(MatchingState::Differs, $expense->refresh()->matching_state, 'the bank entry has not reached the books');
        $this->books->records['account.move'][101]['amount_residual'] = '50';
        $this->hear();

        $this->assertSame(['50.000000', MatchingState::Matched, 1], [$expense->refresh()->open_amount, $expense->matching_state, ShopExpensePayment::query()->count()]);
    }

    public function test_another_amount_in_the_books_is_shown_and_not_written_over(): void
    {
        $expense = $this->sent();
        $this->books->records['account.move'][101] = ['amount_total' => '130', 'amount_residual' => '130'] + $this->bill();

        $this->assertSame(InboundResult::Conflict, $this->hear());

        $expense->refresh();
        $this->assertSame(['120.000000', '130.000000', MatchingState::Differs], [$expense->total, $expense->odoo_total, $expense->matching_state]);
        $this->assertRefused('expense_odoo_holds_another_amount', fn () => app(ExpenseSending::class)->post($expense, $this->admin(self::DIRECTOR)));
    }

    public function test_an_expense_that_began_in_odoo_comes_in_once_as_a_draft(): void
    {
        $this->books->records['account.move'][300] = $this->billOfTheAccountant();
        $first = $this->hear(300);
        $again = $this->hear(300);

        $this->assertSame([InboundResult::Created, InboundResult::Unchanged], [$first, $again]);
        $expense = ShopExpense::query()->sole();
        $this->assertSame([ExpenseSource::Odoo, ExpenseState::Draft, SendingState::FromOdoo, PostingState::Posted], [$expense->source, $expense->state, $expense->sending_state, $expense->posting_state]);
        $this->assertSame(['SA', 1, '46.000000', '46.000000'], [$expense->country, $expense->supplier_id, $expense->total, $expense->open_amount]);
        $this->assertRefused('expense_is_sent_after_approval', fn () => app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER)));

        $other = new RemoteRecord(new RemoteRef('account.move', 301), ['company_id' => [22, 'Other']] + $this->billOfTheAccountant());
        $this->assertSame(InboundResult::OutOfScope, app(HearsBills::class)->take($this->scope('SA'), $other));
        $draft = new RemoteRecord(new RemoteRef('account.move', 302), ['state' => 'draft'] + $this->billOfTheAccountant());
        $this->assertSame(InboundResult::OutOfScope, app(HearsBills::class)->take($this->scope('SA'), $draft));
    }

    public function test_the_same_number_on_both_sides_waits_for_a_person(): void
    {
        $this->write(['document_number' => 'ACC-1']);
        $this->books->records['account.move'][300] = $this->billOfTheAccountant();

        $this->assertSame(InboundResult::NeedsTying, $this->hear(300));
        $this->assertSame(1, ShopExpense::query()->count());
    }

    public function test_a_bill_that_stands_in_odoo_is_tied_and_no_second_is_made(): void
    {
        $expense = $this->approved(['net' => '40', 'tax_recoverable' => '6', 'document_type' => 'bank_deduction']);
        $this->books->records['account.move'][300] = $this->billOfTheAccountant();
        $this->books->records['account.move'][301] = ['amount_total' => '47'] + $this->billOfTheAccountant();

        $this->assertRefused('expense_odoo_that_is_another_document', fn () => app(ExpenseSending::class)->tie($expense, 301, $this->admin(self::MANAGER)));
        app(ExpenseSending::class)->tie($expense, 300, $this->admin(self::MANAGER));

        $this->assertSame([SendingState::Sent, PostingState::Posted, MatchingState::Matched], [$expense->refresh()->sending_state, $expense->posting_state, $expense->matching_state]);
        $this->assertSame([], $this->books->asked);
    }

    public function test_a_bill_the_accountant_typed_in_already_gets_no_second_beside_it(): void
    {
        $this->books->records['account.move'][300] = ['ref' => 'acc-1'] + $this->billOfTheAccountant();
        $expense = $this->approved(['net' => '40', 'tax_recoverable' => '6', 'document_number' => 'ACC-1']);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));

        $this->assertSame([300], array_keys($this->books->records['account.move']));
        $this->assertSame([SendingState::Held, 'expense_odoo_that_number_is_there_already'], [$expense->refresh()->sending_state, $expense->sending_reason]);

        app(ExpenseSending::class)->tie($expense, 300, $this->admin(self::MANAGER));
        $this->assertSame([SendingState::Sent, MatchingState::Matched], [$expense->refresh()->sending_state, $expense->matching_state]);
    }

    public function test_a_bill_is_not_tied_to_the_credit_note_or_the_sales_invoice_of_the_same_sum(): void
    {
        $expense = $this->approved(['net' => '40', 'tax_recoverable' => '6']);
        foreach (['in_refund', 'out_invoice', 'out_refund'] as $number => $type) {
            $this->books->records['account.move'][300 + $number] = ['move_type' => $type] + $this->billOfTheAccountant();
            $this->assertRefused('expense_odoo_that_is_another_document', fn () => app(ExpenseSending::class)->tie($expense, 300 + $number, $this->admin(self::MANAGER)));
        }
    }

    public function test_what_an_employee_paid_goes_to_the_expenses_of_odoo_where_the_server_has_them(): void
    {
        $this->books->tie($this->scope('SA'), new LocalRef(type: 'employee', id: (string) self::SECOND_MAKER), new RemoteRef(model: 'hr.employee', id: 900));
        $claim = ['category' => 'employee_claims', 'paid_by' => 'employee', 'employee_id' => self::SECOND_MAKER, 'net' => '40', 'tax_recoverable' => '0'];
        $this->books->lacks = ['hr.expense'];
        $expense = $this->approved($claim, by: self::SECOND_MAKER);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));
        $this->assertSame('expense_odoo_no_employee_expenses', $expense->refresh()->sending_reason);

        $this->books->lacks = ['hr.expense.vendor_id'];
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));

        $this->assertSame([], $this->books->records['account.move'], 'no supplier bill beside it');
        $kept = $this->books->records['hr.expense'][101];
        $this->assertSame(['own_account', 900, '40.00', 630], [$kept['payment_mode'], $kept['employee_id'], $kept['total_amount_currency'], $kept['account_id']]);
        $this->assertArrayNotHasKey('vendor_id', $kept);

        $this->books->records['hr.expense'][101] = ['state' => 'done', 'date' => '2027-03-01'] + $kept;
        $receipt = ['company_id' => [11, 'One'], 'currency_id' => [1, 'SAR'], 'state' => 'posted', 'payment_state' => 'partial', 'amount_total' => '100', 'amount_residual' => '70'];
        $this->books->records['account.move'][400] = $receipt;
        $this->books->records['account.move.line'] = [1 => ['move_id' => [400, 'RCPT'], 'expense_id' => [101, 'Mine']], 2 => ['move_id' => [400, 'RCPT'], 'expense_id' => [102, 'Another']], 3 => ['move_id' => [400, 'RCPT'], 'expense_id' => false]];
        $hear = fn (): InboundResult => app(HearsBills::class)->take($this->scope('SA'), new RemoteRecord(new RemoteRef('account.move', 400), $this->books->records['account.move'][400]));

        $this->assertSame(InboundResult::Updated, $hear());
        $this->assertSame([PostingState::Posted, MatchingState::NotMatched, PaymentState::Unpaid, '40.000000'], [...$this->statesOf($expense), $expense->refresh()->open_amount], 'a part of a receipt of two expenses is not said to be of either');
        $this->books->records['account.move'][400] = ['payment_state' => 'reversed', 'amount_residual' => '0'] + $receipt;
        $hear();
        $this->assertSame([PostingState::Cancelled, MatchingState::Differs, PaymentState::Unpaid], $this->statesOf($expense), 'reversed is not paid');
        $rows = collect(iterator_to_array(app(ExpenseRows::class)->rows($this->scope('SA'), new MatchingPeriod('2027-03-01', '2027-03-31', 'UTC')), preserve_keys: false));
        $this->assertSame([], $rows->filter(static fn (MatchingRow $row): bool => $row->remote?->model === 'account.move')->all(), 'the receipt is no bill beside its expenses');

        $this->books->records['account.move'][400] = ['payment_state' => 'paid', 'amount_residual' => '0'] + $receipt;
        $record = new RemoteRecord(new RemoteRef('hr.expense', 101), $this->books->records['hr.expense'][101]);
        $this->assertSame([InboundResult::Updated, InboundResult::Unchanged], [app(HearsEmployeeExpenses::class)->take($this->scope('SA'), $record), app(HearsEmployeeExpenses::class)->take($this->scope('SA'), $record)]);
        $this->assertSame([MatchingState::Matched, 1], [$expense->refresh()->matching_state, ShopExpense::query()->count()]);
        $this->assertSame([PaymentState::Paid, 'repayment'], [$expense->refresh()->payment_state, ShopExpensePayment::query()->sole()->kind]);
    }

    public function test_both_sides_meet_in_the_rows_and_what_only_odoo_has_is_seen(): void
    {
        $expense = $this->sent();
        $this->books->records['account.move'][101]['state'] = 'posted';
        $this->books->records['account.move'][300] = $this->billOfTheAccountant();
        $rows = collect(iterator_to_array(app(ExpenseRows::class)->rows($this->scope('SA'), new MatchingPeriod('2027-03-01', '2027-03-31', 'UTC')), preserve_keys: false))->groupBy(static fn (MatchingRow $row): string => $row->event);

        $this->assertSame(['odoo', 'shop'], $rows['expense:' . $expense->id]->pluck('side')->sort()->values()->all());
        $this->assertSame(0, bccomp($rows['expense:' . $expense->id][0]->amount, $rows['expense:' . $expense->id][1]->amount, 6));
        $this->assertSame(['odoo'], $rows['odoo:account.move:300']->pluck('side')->all());
        $this->assertCount(2, iterator_to_array(app(ExpenseRows::class)->rowsOf($this->scope('SA'), new LocalRef('expense', (string) $expense->id)), preserve_keys: false));
        $this->assertSame([], iterator_to_array(app(ExpenseRows::class)->rowsOf($this->scope('KW'), new LocalRef('expense', (string) $expense->id)), preserve_keys: false), 'not from the books of another company');
    }

    public function test_with_the_switch_off_nothing_is_told_heard_or_matched(): void
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        app(ExpenseSettings::class)->save(switches: [], roles: []);
        $this->books->records['account.move'][300] = $this->billOfTheAccountant();

        $this->books->handle(app(TellsExpenses::class));

        $this->assertSame([], $this->books->asked);
        $this->assertSame(InboundResult::OutOfScope, $this->hear(300));
        $this->assertSame([], iterator_to_array(app(ExpenseRows::class)->rows($this->scope('SA'), new MatchingPeriod('2027-03-01', '2027-03-31', 'UTC'))));
        $this->assertRefused('expense_odoo_is_not_connected', fn () => app(ExpenseSending::class)->send($expense, $this->admin(self::MASTER)));
    }

    public function test_a_scope_that_only_reads_is_not_written_to_and_every_kind_of_money_has_its_one_place(): void
    {
        $this->books->direction = SyncDirection::FromOdoo;
        $this->assertRefused('expense_odoo_no_place_for_this_company', fn () => app(ExpenseSending::class)->send($this->approved(), $this->admin(self::MANAGER)));

        $codes = array_column(app(ExpenseEvents::class)->kinds(), 'code');
        $this->assertSame($codes, array_unique($codes));
        foreach (['odoo.tells', 'odoo.hears', 'odoo.financial_events', 'odoo.matching'] as $tag) {
            $this->assertNotEmpty(iterator_to_array($this->app->tagged($tag)), $tag);
        }
    }

    private function sent(bool $losingTheAnswer = false): ShopExpense
    {
        $expense = $this->approved();
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->losesTheNextAnswer = $losingTheAnswer;
        $this->books->handle(app(TellsExpenses::class));

        return $expense->refresh();
    }

    /** @return array<string, mixed> */
    private function bill(): array
    {
        return $this->books->records['account.move'][101];
    }

    private function record(int $id = 101): RemoteRecord
    {
        return new RemoteRecord(ref: new RemoteRef(model: 'account.move', id: $id), values: $this->books->records['account.move'][$id]);
    }

    private function hear(int $id = 101): InboundResult
    {
        return app(HearsBills::class)->take(scope: $this->scope('SA'), record: $this->record($id));
    }

    /** @return array{0: PostingState, 1: MatchingState, 2: PaymentState} */
    private function statesOf(ShopExpense $expense): array
    {
        $expense->refresh();

        return [$expense->posting_state, $expense->matching_state, $expense->payment_state];
    }

    /** @return array<string, mixed> */
    private function billOfTheAccountant(): array
    {
        return [
            'name' => 'BILL/2027/03/0001', 'move_type' => 'in_invoice', 'state' => 'posted', 'payment_state' => 'not_paid', 'company_id' => [11, 'Company'], 'partner_id' => [501, 'Office owner'], 'journal_id' => [5, 'Expenses'],
            'currency_id' => [1, 'SAR'], 'invoice_date' => '2027-03-02', 'invoice_date_due' => false, 'ref' => 'ACC-1', 'invoice_origin' => false, 'amount_untaxed' => '40', 'amount_tax' => '6', 'amount_total' => '46', 'amount_residual' => '46',
        ];
    }
}
