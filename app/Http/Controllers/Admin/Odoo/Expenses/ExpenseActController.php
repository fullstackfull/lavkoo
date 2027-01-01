<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Http\Requests\Admin\Odoo\ExpenseRequest;
use App\Models\ShopExpense;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseBetweenCompanies;
use App\Services\Odoo\Expenses\ExpenseIntoGoods;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseLikeness;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpensePayments;
use App\Services\Odoo\Expenses\ExpenseSending;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What is done to one expense from its page. Who may do it is asked by each service, under its lock. */
class ExpenseActController extends ExpensePagesController
{
    public function __construct(private readonly ExpenseAccess $access)
    {
    }

    public function submit(int $id, ExpenseApprovals $approvals): RedirectResponse
    {
        return $this->attempt(fn (): ShopExpense => $approvals->submit(expense: $this->find($id), admin: $this->admin()), done: 'expense_was_handed_in');
    }

    public function decide(Request $request, int $id, ExpenseApprovals $approvals): RedirectResponse
    {
        $asked = $request->validate(['decision' => ['required', 'in:approve,send_back,refuse'], 'seal' => ['required', 'string', 'size:64'], 'reason' => ['nullable', 'string', 'max:500']]);
        $expense = $this->find($id);

        return $this->attempt(fn (): mixed => match ($asked['decision']) {
            'approve' => $approvals->approve(expense: $expense, admin: $this->admin(), seal: $asked['seal']),
            'send_back' => $approvals->sendBack(expense: $expense, admin: $this->admin(), reason: (string) ($asked['reason'] ?? '')),
            'refuse' => $approvals->refuse(expense: $expense, admin: $this->admin(), reason: (string) ($asked['reason'] ?? '')),
        }, done: 'expense_decision_was_kept');
    }

    public function cancel(Request $request, int $id, ExpenseBook $book): RedirectResponse
    {
        return $this->attempt(fn (): mixed => $book->cancel(expense: $this->find($id), admin: $this->admin(), reason: (string) $request->string('reason')->limit(500, '')), done: 'expense_was_cancelled');
    }

    public function likeness(Request $request, int $id, ExpenseLikeness $likeness): RedirectResponse
    {
        $asked = $request->validate(['answer' => ['required', 'in:two,one'], 'of' => ['required_if:answer,one', 'nullable', 'integer']]);
        $expense = $this->find($id);

        return $this->attempt(function () use ($asked, $expense, $likeness): null {
            if ($asked['answer'] === 'two') {
                $likeness->sayTheyAreTwo(expense: $expense, admin: $this->admin());
            } else {
                $likeness->keepAsEvidence(expense: $expense, of: $this->find((int) $asked['of']), admin: $this->admin());
            }

            return null;
        }, done: 'expense_decision_was_kept');
    }

    public function pay(Request $request, int $id, ExpensePayments $payments): RedirectResponse
    {
        $typed = $request->validate([
            'amount' => ['required', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:120'], 'method' => ['nullable', 'string', 'max:60'],
        ]);

        return $this->attempt(fn (): mixed => $payments->record(expense: $this->find($id), typed: $typed, admin: $this->admin()), done: 'expense_payment_was_written_down');
    }

    public function addPapers(Request $request, int $id, ExpensePapers $papers): RedirectResponse
    {
        $request->validate(['papers' => ['required', 'array']] + ExpenseRequest::ofPapers());
        $expense = $this->find($id);

        return $this->attempt(function () use ($request, $expense, $papers): null {
            foreach ((array) $request->file('papers') as $file) {
                $papers->keep(expense: $expense, file: $file, kind: (string) $request->input('paper_kind', 'other'), admin: $this->admin());
            }

            return null;
        }, done: 'expense_paper_was_added');
    }

    /** Found through its expense, so whoever may not see the expense is told that there is no such paper. */
    public function paper(int $id, int $paper, ExpensePapers $papers): StreamedResponse
    {
        return $papers->read(paper: $this->find($id)->papers()->findOrFail($paper));
    }

    public function send(int $id, ExpenseSending $sending): RedirectResponse
    {
        return $this->attempt(fn (): mixed => $sending->send(expense: $this->find($id), admin: $this->admin()), done: 'expense_waits_to_be_sent');
    }

    public function post(int $id, ExpenseSending $sending): RedirectResponse
    {
        return $this->attempt(fn (): mixed => $sending->post(expense: $this->find($id), admin: $this->admin()), done: 'expense_waits_to_be_posted');
    }

    public function tie(Request $request, int $id, ExpenseSending $sending): RedirectResponse
    {
        $asked = $request->validate(['document' => ['required', 'integer', 'min:1']]);

        return $this->attempt(fn (): mixed => $sending->tie(expense: $this->find($id), moveId: (int) $asked['document'], admin: $this->admin()), done: 'expense_was_tied');
    }

    public function betweenCompanies(Request $request, int $id, int $share, ExpenseBetweenCompanies $papers): RedirectResponse
    {
        $asked = $request->validate(['number' => ['required', 'string', 'max:120'], 'day' => ['required', 'date_format:Y-m-d'], 'amount' => ['required', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/']]);

        return $this->attempt(fn (): mixed => $papers->writeThePaper(
            share: $this->find($id)->shares()->findOrFail($share),
            number: $asked['number'],
            day: $asked['day'],
            amount: $asked['amount'],
            admin: $this->admin(),
        ), done: 'expense_paper_was_added');
    }

    public function reckonPaper(int $id, int $share, ExpenseBetweenCompanies $papers): RedirectResponse
    {
        return $this->attempt(function () use ($id, $share, $papers): void {
            $papers->prepare(share: $this->find($id)->shares()->findOrFail($share), admin: $this->admin());
        }, done: 'expense_paper_was_reckoned');
    }

    public function intoGoods(Request $request, int $id, ExpenseIntoGoods $goods): RedirectResponse
    {
        $asked = $request->validate(['purchase_order' => ['required', 'integer', 'min:1']]);

        return $this->attempt(function () use ($id, $asked, $goods): void {
            $goods->prepare(expense: $this->find($id), orderId: (int) $asked['purchase_order'], admin: $this->admin());
        }, done: 'expense_was_divided_over_goods');
    }

    public function outOfGoods(int $id, ExpenseIntoGoods $goods): RedirectResponse
    {
        return $this->attempt(function () use ($id, $goods): void {
            $goods->takeBack(expense: $this->find($id), admin: $this->admin());
        }, done: 'expense_was_taken_from_goods');
    }

    private function find(int $id): ShopExpense
    {
        return $this->access->find(admin: $this->admin(), id: $id);
    }
}
