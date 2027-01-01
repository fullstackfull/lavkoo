<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\PostingState;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;

/**
 * The receipt by which Odoo owes an employee their expenses.
 *
 * It may hold several of them, and what an expense itself says is not enough: 17 and 18 call it `done` from the first part that was paid, and the open amount that 19 shows on
 * it is the one of the whole receipt. So posting and payment are read from the receipt.
 */
final readonly class EmployeeReceipts
{
    public function __construct(private ReadsOdoo $odoo)
    {
    }

    /** Whether the server knows which line of a document came from which expense. */
    public function areKnown(OdooScope $scope): bool
    {
        return $this->odoo->has(scope: $scope, model: 'account.move.line', fields: ['expense_id']);
    }

    /** @return list<int> the expenses a document was made of; none for an ordinary bill */
    public function expensesOn(OdooScope $scope, int $document): array
    {
        return $this->areKnown(scope: $scope) ? $this->named(scope: $scope, where: [['move_id', '=', $document], ['expense_id', '!=', false]], field: 'expense_id') : [];
    }

    /** @return array{posting: PostingState, open: string|null}|null null while no receipt was made; `open` is null where a part was paid and nobody says for which expense */
    public function of(OdooScope $scope, RemoteRecord $expense): ?array
    {
        $documents = $this->areKnown(scope: $scope) ? $this->named(scope: $scope, where: [['expense_id', '=', $expense->ref->id]], field: 'move_id') : [];
        if ($documents === []) {
            return null;
        }
        // A receipt that was reversed stands beside the one made after it.
        $receipt = $this->odoo->one(scope: $scope, ref: new RemoteRef(model: CreateSupplierBill::MODEL, id: max($documents)), fields: ['state', 'payment_state', 'amount_total', 'amount_residual', 'currency_id']);
        if ($receipt === null) {
            return null;
        }
        $posting = self::postingOf(document: $receipt);

        return ['posting' => $posting, 'open' => $posting === PostingState::Posted ? $this->openOf(scope: $scope, receipt: $receipt, expense: $expense) : null];
    }

    public static function postingOf(RemoteRecord $document): PostingState
    {
        return match (true) {
            // Nothing is owed on what was reversed, and nobody was paid.
            ($document->values['state'] ?? null) === 'cancel', ($document->values['payment_state'] ?? null) === 'reversed' => PostingState::Cancelled,
            ($document->values['state'] ?? null) === 'posted' => PostingState::Posted,
            default => PostingState::NotPosted,
        };
    }

    private function openOf(OdooScope $scope, RemoteRecord $receipt, RemoteRecord $expense): ?string
    {
        $open = Money::of((string) $receipt->values['amount_residual']);
        if ($open->isZero()) {
            return '0';
        }
        if ($open->equals((string) $receipt->values['amount_total'])) {
            return (string) $expense->values['total_amount_currency'];
        }
        $isOneCurrency = ExpenseWrite::idOf($receipt->values['currency_id']) === ExpenseWrite::idOf($expense->values['currency_id'] ?? null);

        return $isOneCurrency && count($this->expensesOn(scope: $scope, document: $receipt->ref->id)) === 1 ? $open->toStorage() : null;
    }

    /** @param list<array{0: string, 1: string, 2: mixed}> $where @return list<int> */
    private function named(OdooScope $scope, array $where, string $field): array
    {
        $ids = [];
        foreach ($this->odoo->all(scope: $scope, model: 'account.move.line', where: $where, fields: [$field]) as $line) {
            $ids[] = ExpenseWrite::idOf($line->values[$field] ?? null);
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
