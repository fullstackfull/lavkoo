<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\MatchingState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Exceptions\ExpenseRefusedException;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;
use BackedEnum;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What the two readers of Odoo's expenses share.
 *
 * What is tied here gets the posting, the payment and what is open as the books have them; the figures of the shop are never written over, and a difference is shown. What
 * began in Odoo becomes a draft here that people look at before it counts, and it is never sent back.
 */
abstract readonly class TakesFromOdoo implements HearsOdoo
{
    public function __construct(
        protected ExpenseSettings $settings,
        protected PolicyBook $policies,
        protected LinkBook $links,
        protected ReadsOdoo $odoo,
        protected ExpenseBook $book,
        protected ExpenseHistory $history,
        protected ExpenseInOdoo $inOdoo,
        protected EmployeeReceipts $receipts,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Expenses;
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->decide(scope: $scope, record: $record, isReal: false);
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return DB::transaction(fn (): InboundResult => $this->decide(scope: $scope, record: $record, isReal: true));
    }

    /** The record with what stands elsewhere in Odoo and is needed to judge it. */
    public function complete(OdooScope $scope, RemoteRecord $record): RemoteRecord
    {
        return $record;
    }

    /** The mark of the shop on a record of Odoo, which finds an expense whose answer was lost. */
    abstract protected function markOn(RemoteRecord $record): mixed;

    abstract public function postingOf(RemoteRecord $record): PostingState;

    abstract protected function dayOf(RemoteRecord $record): string;

    /** What is still to be paid; null where the books do not say it of this one. */
    abstract public function openOf(RemoteRecord $record): ?string;

    /** @return array<string, mixed>|null the fields of a new expense; null when it cannot be told whose it is */
    abstract protected function asTyped(OdooScope $scope, RemoteRecord $record, string $country): ?array;

    abstract protected function totalOf(RemoteRecord $record): string;

    private function decide(OdooScope $scope, RemoteRecord $record, bool $isReal): InboundResult
    {
        if (!$this->settings->isOn(switch: ExpenseSettings::FROM_ODOO) && !$this->settings->isOn(switch: ExpenseSettings::TO_ODOO)) {
            return InboundResult::OutOfScope;
        }
        if (ExpenseWrite::idOf($record->values['company_id'] ?? null) !== $scope->companyId) {
            return InboundResult::OutOfScope;
        }
        $local = $this->links->localOf(scope: $scope, remote: $record->ref, type: ExpenseInOdoo::LOCAL);
        $expense = ShopExpense::query()->lockForUpdate()->find((int) ($local?->id ?? $this->inOdoo->expenseOf(scope: $scope, mark: $this->markOn(record: $record))));
        if ($expense !== null) {
            return $this->bringUpToDate(scope: $scope, record: $this->complete(scope: $scope, record: $record), expense: $expense, isTied: $local !== null, isReal: $isReal);
        }

        return $this->settings->isOn(switch: ExpenseSettings::FROM_ODOO) ? $this->begin(scope: $scope, record: $record, isReal: $isReal) : InboundResult::OutOfScope;
    }

    private function bringUpToDate(OdooScope $scope, RemoteRecord $record, ShopExpense $expense, bool $isTied, bool $isReal): InboundResult
    {
        $total = Money::of($this->totalOf(record: $record));
        $openThere = Money::ofNullable($this->openOf(record: $record));
        $posting = $this->postingOf(record: $record);
        $agree = $total->equals((string) $expense->total);
        // Paid there and not here is a payment that was made; paid here and not there is one the books have yet to see.
        $paidThere = $agree && $openThere !== null && $posting === PostingState::Posted ? Money::of((string) $expense->open_amount)->minus($openThere) : Money::zero();
        $isMatched = $agree && $posting === PostingState::Posted && $openThere !== null && !$paidThere->isNegative();
        $said = [
            'sending_state' => $expense->sending_state === SendingState::FromOdoo ? SendingState::FromOdoo : SendingState::Sent,
            'posting_state' => $posting === PostingState::NotPosted && $expense->posting_state === PostingState::Waiting ? PostingState::Waiting : $posting,
            'matching_state' => match (true) {
                $isMatched => MatchingState::Matched,
                !$agree || $posting === PostingState::Cancelled || $paidThere->isNegative() => MatchingState::Differs,
                default => MatchingState::NotMatched,
            },
            'odoo_total' => $total->toStorage(),
            'odoo_open_amount' => $openThere?->toStorage(),
        ];
        $was = array_intersect_key($expense->getAttributes(), $said);
        $now = array_map(static fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $said);
        $isSame = $isTied && !$paidThere->isPositive()
            && array_filter($now, static fn (mixed $value, string $column): bool => in_array($column, ['odoo_total', 'odoo_open_amount'], true)
                ? !self::isTheSame(one: $was[$column] ?? null, other: $value)
                : ($was[$column] ?? null) !== $value, ARRAY_FILTER_USE_BOTH) === [];
        if ($isSame) {
            return InboundResult::Unchanged;
        }
        if (!$isReal) {
            return $agree ? InboundResult::Updated : InboundResult::Conflict;
        }

        if (!$isTied) {
            $this->links->tie(scope: $scope, local: ExpenseInOdoo::refOf(expense: $expense), remote: $record->ref, agreed: ['amount_total' => $total->toStorage()]);
        }
        $expense->forceFill($said + ['odoo_read_at' => now()]);
        if ($paidThere->isPositive()) {
            $this->writeThePayment(record: $record, expense: $expense, amount: $paidThere, open: $openThere);
        }
        $expense->save();
        $this->history->tell(expense: $expense, what: 'read_from_odoo', facts: [
            'posting' => $said['posting_state']->value, 'total' => $said['odoo_total'], 'open' => $said['odoo_open_amount'], 'matching' => $said['matching_state']->value,
        ], by: ExpenseHistory::BY_ODOO);

        return $agree ? InboundResult::Updated : InboundResult::Conflict;
    }

    private function writeThePayment(RemoteRecord $record, ShopExpense $expense, Money $amount, Money $open): void
    {
        $reference = $record->ref->model . '/' . $record->ref->id . '/' . $open->toStorage();
        ShopExpensePayment::query()->firstOrCreate(['once' => hash('sha256', $expense->id . '|' . $reference)], [
            'expense_id' => $expense->id,
            'kind' => $expense->isPaidByAnEmployee() ? ExpensePayments::TO_THE_EMPLOYEE : ExpensePayments::TO_THE_SUPPLIER,
            'amount' => $amount->toStorage(),
            'currency' => $expense->currency,
            'paid_on' => today()->toDateString(),
            'reference' => $reference,
            'source' => 'odoo',
        ]);
        $expense->forceFill(['open_amount' => $open->toStorage(), 'payment_state' => ExpensePayments::stateOf(total: Money::of((string) $expense->total), open: $open)]);
        $this->history->tell(expense: $expense, what: 'paid_in_odoo', facts: ['amount' => $amount->toStorage(), 'currency' => $expense->currency], by: ExpenseHistory::BY_ODOO);
    }

    private function begin(OdooScope $scope, RemoteRecord $record, bool $isReal): InboundResult
    {
        $start = $this->policies->startsOn(scope: $scope, domain: OdooDomain::Expenses);
        if ($start === null || $this->dayOf(record: $record) < $start) {
            return InboundResult::OutOfScope;
        }
        $record = $this->complete(scope: $scope, record: $record);
        if ($this->postingOf(record: $record) !== PostingState::Posted) {
            return InboundResult::OutOfScope;
        }
        $country = $this->countryOf(scope: $scope);
        $typed = $country === null ? null : $this->asTyped(scope: $scope, record: $record, country: $country);
        if ($typed === null) {
            return InboundResult::NeedsTying;
        }
        // An expense of the same number stands here and is not tied: a person says whether they are one.
        $number = ExpenseLikeness::keyOf(columns: $typed + ['country' => $country, 'party_name' => '']);
        if ($number !== null && ShopExpense::query()->counted()->where('document_key', $number)->exists()) {
            return InboundResult::NeedsTying;
        }
        if (!$isReal) {
            return InboundResult::Created;
        }

        $key = implode(':', ['odoo', $scope->database, $scope->companyId, $record->ref->model, $record->ref->id]);
        try {
            $expense = $this->book->write(typed: $typed, admin: null, source: ExpenseSource::Odoo, sourceKey: $key, also: ['sending_state' => SendingState::FromOdoo]);
        } catch (UniqueConstraintViolationException) {
            return InboundResult::NeedsTying;
        } catch (ExpenseRefusedException) {
            return InboundResult::Refused;
        }
        $this->links->tie(scope: $scope, local: ExpenseInOdoo::refOf(expense: $expense), remote: $record->ref, agreed: ['amount_total' => $this->totalOf(record: $record)]);
        $this->bringUpToDate(scope: $scope, record: $record, expense: $expense, isTied: true, isReal: true);

        return InboundResult::Created;
    }

    /** The company of the scope, as the shop names it: nothing is taken in for "the first one there is". */
    private function countryOf(OdooScope $scope): ?string
    {
        $companies = ExpenseAccess::companies();
        if ($scope->storefrontCountry !== '') {
            return in_array($scope->storefrontCountry, $companies, true) ? $scope->storefrontCountry : null;
        }

        return count($companies) === 1 ? $companies[0] : null;
    }

    protected function categoryOf(OdooScope $scope, ?int $journal): string
    {
        $categories = $this->policies->setting(scope: $scope, domain: OdooDomain::Expenses, name: 'categories_of_journals');
        $named = is_array($categories) && $journal !== null ? (string) ($categories[$journal] ?? '') : '';

        $category = ExpenseCategory::tryFrom($named) ?? ExpenseCategory::Other;

        // Wages come in through no journal of bills: whoever may see them is named for it, and a bill is read by all.
        return ($category === ExpenseCategory::Payroll ? ExpenseCategory::Other : $category)->value;
    }

    protected function supplierOf(OdooScope $scope, ?int $partner): ?int
    {
        $local = $partner === null ? null : $this->links->localOf(scope: $scope, remote: new RemoteRef(model: 'res.partner', id: $partner), type: ExpenseInOdoo::SUPPLIER);

        return $local === null ? null : (int) $local->id;
    }

    protected static function nameOf(mixed $value): string
    {
        return is_array($value) ? (string) ($value[1] ?? '') : '';
    }

    protected static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function isTheSame(mixed $one, mixed $other): bool
    {
        return $one === null || $other === null ? $one === $other : Money::of((string) $one)->equals((string) $other);
    }
}
