<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\OdooDomain;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Expenses\Writes\AttachPaper;
use App\Services\Odoo\Expenses\Writes\CreateEmployeeExpense;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\PostSupplierBill;

/**
 * An approved expense becomes one draft document in Odoo with its papers; a second event enters it into the books.
 *
 * Everything is asked again when the event is handled: the switch, the right of whoever asked, the approval and what the approval was given to. An expense that has changed since is told nothing.
 */
final readonly class TellsExpenses implements DeclaresOdooWrites, TellsOdoo
{
    public const SEND = 'expense.send';
    public const POST = 'expense.post';

    /** Names, among the facts of an event, the employee whose act it is. */
    public const ASKED_BY = 'asked_by';

    public function __construct(private ExpenseSettings $settings, private ExpenseInOdoo $inOdoo, private ExpenseHistory $history, private ExpenseAccess $access)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Expenses;
    }

    public function hears(): array
    {
        return [self::SEND, self::POST];
    }

    public function operations(): array
    {
        $create = static fn (string $name, string $model): OdooOperation => new OdooOperation(name: $name, domain: OdooDomain::Expenses, model: $model, method: 'create');

        return [
            $create('expenses.create_supplier_bill', CreateSupplierBill::MODEL),
            $create('expenses.create_employee_expense', CreateEmployeeExpense::MODEL),
            $create('expenses.attach_paper', AttachPaper::MODEL),
            new OdooOperation(name: 'expenses.post_supplier_bill', domain: OdooDomain::Expenses, model: CreateSupplierBill::MODEL, method: 'action_post', hasOwnSwitch: true),
        ];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $expense = ShopExpense::query()->with(['lines', 'shares', 'papers'])->find((int) $event->of->id);
        if ($expense === null || !$this->mayBeTold(expense: $expense, event: $event)) {
            return;
        }
        $isSending = $event->name === self::SEND;
        $admin = Admin::query()->find((int) ($event->facts[self::ASKED_BY] ?? 0));
        if (!$this->access->mayIn(admin: $admin, ability: $isSending ? ExpenseAbility::Send : ExpenseAbility::Post, country: $expense->country)) {
            $this->holdBack(expense: $expense, reason: 'expense_you_may_not_do_this', isSending: $isSending);

            return;
        }
        if ($isSending) {
            yield from $this->send(scope: $scope, expense: $expense);
        } else {
            yield from $this->post(scope: $scope, expense: $expense);
        }
    }

    private function mayBeTold(ShopExpense $expense, ShopEvent $event): bool
    {
        return $this->settings->isOn(switch: ExpenseSettings::TO_ODOO)
            && $expense->state === ExpenseState::Approved
            && $expense->evidence_of_id === null
            && (string) $expense->version === strtok($event->of->version, '.')
            && $expense->approved_seal === ExpenseSeal::of(expense: $expense);
    }

    private function send(OdooScope $scope, ShopExpense $expense): iterable
    {
        if ($this->inOdoo->documentOf(scope: $scope, expense: $expense) === null) {
            try {
                $write = $this->inOdoo->documentFor(scope: $scope, expense: $expense);
            } catch (ExpenseRefusedException $refused) {
                $this->holdBack(expense: $expense, reason: $refused->reason, isSending: true, named: $refused->facts);

                return;
            }
            yield $write;
        }

        // Read again and not remembered: only what is tied now was really made.
        $document = $this->inOdoo->documentOf(scope: $scope, expense: $expense);
        if ($document === null) {
            return;
        }
        if ($expense->sending_state !== SendingState::Sent) {
            $expense->forceFill(['sending_state' => SendingState::Sent, 'sending_reason' => null])->save();
            $this->history->tell(expense: $expense, what: 'sent', facts: ['document' => $document->model . ' ' . $document->id], by: ExpenseHistory::BY_ODOO);
        }
        foreach ($expense->papers as $paper) {
            $attachment = $this->inOdoo->paperFor(scope: $scope, paper: $paper, document: $document);
            if ($attachment !== null) {
                yield $attachment;
            } else {
                $this->history->tell(expense: $expense, what: 'paper_not_found', facts: ['name' => $paper->name], by: ExpenseHistory::BY_ODOO);
            }
        }
    }

    private function post(OdooScope $scope, ShopExpense $expense): iterable
    {
        $document = $this->inOdoo->documentOf(scope: $scope, expense: $expense);
        if ($document === null || $document->model !== CreateSupplierBill::MODEL || $expense->posting_state === PostingState::Posted) {
            return;
        }
        // Odoo rounds and taxes by its own rules, and what it made of the bill is what would be entered.
        if ($this->inOdoo->totalThere(scope: $scope, document: $document)?->equals((string) $expense->total) !== true) {
            $this->holdBack(expense: $expense, reason: 'expense_odoo_holds_another_amount', isSending: false);

            return;
        }
        yield new PostSupplierBill(scope: $scope, local: ExpenseInOdoo::refOf(expense: $expense), bill: $document);
    }

    /** Nothing goes to Odoo; a person sees why and asks again. @param array<string, string> $named */
    private function holdBack(ShopExpense $expense, string $reason, bool $isSending, array $named = []): void
    {
        $expense->forceFill($isSending ? ['sending_state' => SendingState::Held, 'sending_reason' => $reason] : ['posting_state' => PostingState::NotPosted])->save();
        $this->history->tell(expense: $expense, what: 'held_back', facts: ['why' => $reason, 'named' => $named], by: ExpenseHistory::BY_ODOO);
    }
}
