<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\OdooDomain;
use App\Exceptions\ExpenseRefusedException;
use App\Models\ShopExpense;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\PostSupplierBill;

/**
 * An approved expense becomes one draft document in Odoo with its papers; a second event enters it into the books.
 *
 * Everything is asked again when the event is handled: the switch, the approval and what the approval was given to. An expense that has changed since is told nothing.
 */
final readonly class TellsExpenses implements TellsOdoo
{
    public const SEND = 'expense.send';
    public const POST = 'expense.post';

    public function __construct(private ExpenseSettings $settings, private ExpenseInOdoo $inOdoo, private ExpenseHistory $history)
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

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $expense = ShopExpense::query()->with(['lines', 'shares', 'papers'])->find((int) $event->of->id);
        if ($expense === null || !$this->mayBeTold(expense: $expense, event: $event)) {
            return;
        }
        if ($event->name === self::SEND) {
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
            && (string) $expense->version === $event->of->version
            && $expense->approved_seal === ExpenseSeal::of(expense: $expense);
    }

    private function send(OdooScope $scope, ShopExpense $expense): iterable
    {
        if ($this->inOdoo->documentOf(scope: $scope, expense: $expense) === null) {
            try {
                $write = $this->inOdoo->documentFor(scope: $scope, expense: $expense);
            } catch (ExpenseRefusedException $refused) {
                $expense->forceFill(['sending_state' => SendingState::Held, 'sending_reason' => $refused->reason])->save();
                $this->history->tell(expense: $expense, what: 'held_back', facts: ['why' => $refused->reason, 'named' => $refused->facts], by: ExpenseHistory::BY_ODOO);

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
            }
        }
    }

    private function post(OdooScope $scope, ShopExpense $expense): iterable
    {
        $document = $this->inOdoo->documentOf(scope: $scope, expense: $expense);
        if ($document === null || $document->model !== CreateSupplierBill::MODEL || $expense->posting_state === PostingState::Posted) {
            return;
        }
        yield new PostSupplierBill(scope: $scope, local: ExpenseInOdoo::refOf(expense: $expense), bill: $document);
    }
}
