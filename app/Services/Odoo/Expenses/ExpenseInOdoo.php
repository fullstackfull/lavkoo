<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Odoo\OdooDomain;
use App\Exceptions\ExpenseRefusedException;
use App\Models\ShopExpense;
use App\Models\ShopExpenseLine;
use App\Models\ShopExpensePaper;
use App\Models\ShopExpenseShare;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\Writes\AttachPaper;
use App\Services\Odoo\Expenses\Writes\CreateEmployeeExpense;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;

/**
 * Turns an expense into the document Odoo keeps for its case: a supplier bill, a credit note, or an expense of an employee.
 *
 * Which journal, account, tax and analytic account is meant is written down in the policy of the scope and never guessed here. Where one is missing nothing is made, and
 * the reason is said by name.
 */
final readonly class ExpenseInOdoo
{
    public const LOCAL = 'expense';
    public const LOCAL_PAPER = 'expense_paper';
    public const SUPPLIER = 'supplier';
    public const EMPLOYEE = 'employee';

    private const CLOSING_DAYS = ['fiscalyear_lock_date', 'tax_lock_date', 'purchase_lock_date', 'hard_lock_date'];

    public function __construct(
        private PolicyBook $policies,
        private LinkBook $links,
        private ReadsOdoo $odoo,
        private ExpenseMoney $money,
        private ExpensePapers $papers,
        private NamesReferences $references,
        private ExpenseTaxes $taxes,
        private CostsOfABill $costs,
    ) {
    }

    /** What the document in Odoo carries, so that it is found there again. */
    public function markOf(OdooScope $scope, int|string $expenseId): string
    {
        return $this->references->referenceOf(scope: $scope, local: new LocalRef(type: self::LOCAL, id: (string) $expenseId));
    }

    /** The number of the expense a mark of this scope names; null for anything else. */
    public function expenseOf(OdooScope $scope, mixed $mark): ?int
    {
        $text = is_string($mark) ? trim(strip_tags($mark)) : '';
        $number = preg_match('/(\d+)$/', $text, $found) === 1 ? (int) $found[1] : 0;

        return $number > 0 && $this->markOf(scope: $scope, expenseId: $number) === $text ? $number : null;
    }

    /** What every mark of this scope begins with. */
    public function beginningOfMarks(OdooScope $scope): string
    {
        return substr($this->markOf(scope: $scope, expenseId: 0), 0, -1);
    }

    /**
     * Why the draft may not be entered as it stands, or null.
     *
     * Odoo taxes and rounds by its own rules, and moves a bill of a closed period to a later month without a word. So its sum and its month are read before, and the closing days of the company with them.
     *
     * @return array{reason: string, named: array<string, string>}|null
     */
    public function mayNotBePosted(OdooScope $scope, ShopExpense $expense, RemoteRef $document): ?array
    {
        $there = $this->odoo->one(scope: $scope, ref: $document, fields: ['amount_total', 'date']);
        if ($there === null || !Money::of((string) $there->values['amount_total'])->equals((string) $expense->total)) {
            return ['reason' => 'expense_odoo_holds_another_amount', 'named' => []];
        }
        $day = ($expense->served_on ?? $expense->issued_on)->toDateString();
        $closed = $this->closedUntil(scope: $scope);
        $booked = (string) $there->values['date'];
        $isMoved = substr($booked, 0, 7) !== substr($day, 0, 7);

        return $isMoved || ($closed !== null && $day <= $closed)
            ? ['reason' => 'expense_odoo_the_period_is_closed', 'named' => [':day' => $day]]
            : null;
    }

    private function closedUntil(OdooScope $scope): ?string
    {
        // Which of them a server has differs by release.
        $fields = array_values(array_filter(self::CLOSING_DAYS, fn (string $field): bool => $this->odoo->has(scope: $scope, model: 'res.company', fields: [$field])));
        $company = $fields === [] ? null : $this->odoo->one(scope: $scope, ref: new RemoteRef(model: 'res.company', id: $scope->companyId), fields: $fields);
        $days = array_filter($company?->values ?? [], static fn (mixed $day, string $field): bool => in_array($field, $fields, true) && is_string($day) && $day !== '', ARRAY_FILTER_USE_BOTH);

        return $days === [] ? null : max($days);
    }

    public static function refOf(ShopExpense $expense): LocalRef
    {
        return new LocalRef(type: self::LOCAL, id: (string) $expense->id, version: (string) $expense->version);
    }

    /** The document that stands for it, whichever of the two it is. */
    public function documentOf(OdooScope $scope, ShopExpense $expense): ?RemoteRef
    {
        return $this->links->remoteOf(scope: $scope, local: self::refOf(expense: $expense), model: self::modelOf(expense: $expense));
    }

    public static function modelOf(ShopExpense $expense): string
    {
        return $expense->isPaidByAnEmployee() ? CreateEmployeeExpense::MODEL : CreateSupplierBill::MODEL;
    }

    /** @throws ExpenseRefusedException when something is missing or the case has no document of its own */
    public function documentFor(OdooScope $scope, ShopExpense $expense): ExpenseWrite
    {
        if (in_array($expense->nature, [ExpenseNature::Transfer, ExpenseNature::Advance], true) || $expense->document_type === ExpenseDocument::BankDeduction) {
            // The money moved in the bank and the bank statement of Odoo says so already: it is tied to that entry, and no second one is made.
            throw new ExpenseRefusedException(reason: 'expense_odoo_tie_the_bank_entry');
        }

        if ($this->costs->areToldAsEntries($expense)) {
            throw new ExpenseRefusedException(reason: 'expense_its_costs_stand_in_odoo');
        }

        return $expense->isPaidByAnEmployee() ? $this->employeeExpense(scope: $scope, expense: $expense) : $this->supplierBill(scope: $scope, expense: $expense);
    }

    public function paperFor(OdooScope $scope, ShopExpensePaper $paper, RemoteRef $document): ?AttachPaper
    {
        $contents = $this->papers->contentsOf(paper: $paper);

        return $contents === null ? null : new AttachPaper(scope: $scope, local: new LocalRef(type: self::LOCAL_PAPER, id: (string) $paper->id, version: $paper->fingerprint), values: [
            'name' => $paper->name,
            'res_model' => $document->model,
            'res_id' => $document->id,
            'datas' => base64_encode($contents),
            'mimetype' => $paper->mime,
            'description' => $this->references->referenceOf(scope: $scope, local: new LocalRef(type: self::LOCAL_PAPER, id: (string) $paper->id)),
        ]);
    }

    public function currencyId(OdooScope $scope, string $code): int
    {
        foreach ($this->odoo->all(scope: $scope, model: 'res.currency', where: [['name', '=', $code]], fields: ['name']) as $currency) {
            return $currency->ref->id;
        }

        throw new ExpenseRefusedException(reason: 'expense_odoo_no_currency', facts: [':currency' => $code]);
    }

    private function supplierBill(OdooScope $scope, ShopExpense $expense): CreateSupplierBill
    {
        $partner = $expense->supplier_id === null ? null : $this->links->remoteOf(scope: $scope, local: new LocalRef(type: self::SUPPLIER, id: (string) $expense->supplier_id), model: 'res.partner');
        if ($partner === null) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_no_partner');
        }
        $this->mayNotStandThereAlready(scope: $scope, expense: $expense, partner: $partner);
        $decided = $this->decidedTaxes(scope: $scope, expense: $expense);
        $journal = $this->mapped(scope: $scope, setting: 'journals', key: (string) $expense->journal) ?? ExpenseWrite::idOf($this->setting(scope: $scope, name: 'journal'));
        if ($journal === null) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_no_journal');
        }

        return new CreateSupplierBill(scope: $scope, local: self::refOf(expense: $expense), values: array_filter([
            'move_type' => self::moveTypeOf(expense: $expense),
            'company_id' => $scope->companyId,
            'partner_id' => $partner->id,
            'journal_id' => $journal,
            'currency_id' => $this->currencyId(scope: $scope, code: $expense->currency),
            'invoice_date' => $expense->issued_on->toDateString(),
            'date' => ($expense->served_on ?? $expense->issued_on)->toDateString(),
            'invoice_date_due' => $expense->due_on?->toDateString(),
            'ref' => $expense->document_number ?? $expense->name(),
            'payment_reference' => $expense->settlement_reference,
            'invoice_origin' => $this->markOf(scope: $scope, expenseId: $expense->id),
            'invoice_line_ids' => array_map(static fn (array $line): array => [0, 0, $line], $this->linesOf(scope: $scope, expense: $expense, decided: $decided)),
            'fiscal_position_id' => $decided['position'] ?? null,
        ], static fn (mixed $value): bool => $value !== null), total: (string) $expense->total);
    }

    public static function moveTypeOf(ShopExpense $expense): string
    {
        return $expense->document_type === ExpenseDocument::CreditNote ? 'in_refund' : 'in_invoice';
    }

    /** Odoo only warns about a second bill of one number. One that somebody typed in there is tied by a person, and no other is made beside it. */
    private function mayNotStandThereAlready(OdooScope $scope, ShopExpense $expense, RemoteRef $partner): void
    {
        $number = trim((string) $expense->document_number);
        if ($number === '') {
            return;
        }
        $standing = $this->odoo->all(scope: $scope, model: CreateSupplierBill::MODEL, where: [
            ['company_id', '=', $scope->companyId], ['move_type', '=', self::moveTypeOf(expense: $expense)], ['partner_id', '=', $partner->id],
            ['ref', 'in', array_values(array_unique([$number, mb_strtoupper($number), mb_strtolower($number)]))], ['state', '!=', 'cancel'],
        ], fields: ['invoice_origin']);
        foreach ($standing as $bill) {
            // Our own, whose answer was lost, is found by its mark when it is written.
            if (($bill->values['invoice_origin'] ?? null) !== $this->markOf(scope: $scope, expenseId: $expense->id)) {
                throw new ExpenseRefusedException(reason: 'expense_odoo_that_number_is_there_already', facts: [':number' => $number]);
            }
        }
    }

    private function employeeExpense(OdooScope $scope, ShopExpense $expense): CreateEmployeeExpense
    {
        if (!$this->odoo->has(scope: $scope, model: CreateEmployeeExpense::MODEL, fields: ['total_amount_currency', 'payment_mode', 'employee_id'])) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_no_employee_expenses');
        }
        $employee = $this->links->remoteOf(scope: $scope, local: new LocalRef(type: self::EMPLOYEE, id: (string) $expense->employee_id), model: 'hr.employee');
        $product = ExpenseWrite::idOf($this->setting(scope: $scope, name: 'expense_product'));
        if ($employee === null || $product === null) {
            throw new ExpenseRefusedException(reason: $employee === null ? 'expense_odoo_no_employee' : 'expense_odoo_no_product');
        }
        $partner = $expense->supplier_id === null ? null : $this->links->remoteOf(scope: $scope, local: new LocalRef(type: self::SUPPLIER, id: (string) $expense->supplier_id), model: 'res.partner');
        $distribution = $this->distribution(scope: $scope, expense: $expense);
        $decided = $this->decidedTaxes(scope: $scope, expense: $expense);
        $taxes = $decided === null ? [$this->taxesOf(scope: $scope, expense: $expense)] : array_values(array_unique(array_column($decided['lines'], 'tax_ids'), SORT_REGULAR));
        if (count($taxes) > 1) {
            // One expense of Odoo is one line, and has the taxes of one.
            throw new ExpenseRefusedException(reason: 'expense_odoo_taxes_of_several_kinds');
        }

        return new CreateEmployeeExpense(scope: $scope, local: self::refOf(expense: $expense), values: array_filter([
            'name' => $expense->description ?? $expense->party_name,
            'company_id' => $scope->companyId,
            'employee_id' => $employee->id,
            'product_id' => $product,
            'date' => $expense->issued_on->toDateString(),
            'currency_id' => $this->currencyId(scope: $scope, code: $expense->currency),
            'total_amount_currency' => $this->written(amount: (string) $expense->total, currency: $expense->currency),
            'payment_mode' => 'own_account',
            'account_id' => $this->accountOf(scope: $scope, expense: $expense),
            'tax_ids' => [[6, 0, $taxes[0]]],
            'analytic_distribution' => $distribution === [] ? null : $distribution,
            'description' => $this->markOf(scope: $scope, expenseId: $expense->id),
            // Odoo 17 knows no vendor on it.
            'vendor_id' => $partner !== null && $this->odoo->has(scope: $scope, model: CreateEmployeeExpense::MODEL, fields: ['vendor_id']) ? $partner->id : null,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /** @param array{position: int|null, lines: list<array{name: string, price: string, tax_ids: list<int>}>}|null $decided @return list<array<string, mixed>> */
    private function linesOf(OdooScope $scope, ShopExpense $expense, ?array $decided): array
    {
        $distribution = $this->distribution(scope: $scope, expense: $expense);
        $common = ['account_id' => $this->accountOf(scope: $scope, expense: $expense)] + ($distribution === [] ? [] : ['analytic_distribution' => $distribution]);
        if ($decided !== null) {
            // The tie says what of a tax comes back, so the part that does not is no line of its own here.
            return array_map(fn (array $line): array => ['name' => $line['name'], 'quantity' => '1', 'price_unit' => $this->written(amount: $line['price'], currency: $expense->currency), 'tax_ids' => [[6, 0, $line['tax_ids']]]] + $common, $decided['lines']);
        }
        $taxed = $common + ['tax_ids' => [[6, 0, $this->taxesOf(scope: $scope, expense: $expense)]]];
        $written = fn (string $amount): string => $this->written(amount: $amount, currency: $expense->currency);
        $lines = $expense->lines->isEmpty()
            ? [['name' => $expense->description ?? $expense->party_name, 'quantity' => '1', 'price_unit' => $written((string) $expense->net)] + $taxed]
            : $expense->lines->map(static fn (ShopExpenseLine $line): array => ['name' => $line->description, 'quantity' => (string) $line->quantity, 'price_unit' => $written((string) $line->unit_price)] + $taxed)->all();
        if (Money::of((string) $expense->discount)->isPositive()) {
            $lines[] = ['name' => translate('discount'), 'quantity' => '1', 'price_unit' => $written(Money::of((string) $expense->discount)->negated()->toStorage())] + $taxed;
        }
        if (Money::of((string) $expense->tax_not_recoverable)->isPositive()) {
            // A tax nobody gives back is part of what the thing cost.
            $lines[] = ['name' => translate('expense_tax_not_recoverable'), 'quantity' => '1', 'price_unit' => $written((string) $expense->tax_not_recoverable), 'tax_ids' => [[6, 0, []]]] + $common;
        }

        return $lines;
    }

    private function accountOf(OdooScope $scope, ShopExpense $expense): int
    {
        $key = $expense->nature->isRunningCost() ? $expense->category->value : 'nature_' . $expense->nature->value;

        return $this->mapped(scope: $scope, setting: 'accounts', key: (string) $expense->account)
            ?? $this->mapped(scope: $scope, setting: 'accounts', key: $key)
            ?? throw new ExpenseRefusedException(reason: 'expense_odoo_no_account', facts: [':kind' => $expense->nature->isRunningCost() ? $expense->category->label() : $expense->nature->label()]);
    }

    /** @return array{position: int|null, lines: list<array{name: string, price: string, tax_ids: list<int>}>}|null */
    private function decidedTaxes(OdooScope $scope, ShopExpense $expense): ?array
    {
        $decided = $this->taxes->decided(scope: $scope, expense: $expense);
        if ($decided !== null && Money::of((string) $expense->tax_recoverable)->isPositive()) {
            $this->thatComeBack(scope: $scope, taxes: array_values(array_unique(array_merge(...array_column($decided['lines'], 'tax_ids')))));
        }

        return $decided;
    }

    /** @return list<int> */
    private function taxesOf(OdooScope $scope, ShopExpense $expense): array
    {
        if (!Money::of((string) $expense->tax_recoverable)->isPositive()) {
            return [];
        }

        $tax = ExpenseWrite::idOf($this->setting(scope: $scope, name: 'purchase_tax')) ?? throw new ExpenseRefusedException(reason: 'expense_odoo_no_tax');
        return $this->thatComeBack(scope: $scope, taxes: [$tax]);
    }

    /** A tax without an account of its own is booked as part of the cost (`account_tax.py`, `use_in_tax_closing`), and would not come back. @param list<int> $taxes @return list<int> */
    private function thatComeBack(OdooScope $scope, array $taxes): array
    {
        $comesBack = $this->odoo->count(scope: $scope, model: 'account.tax.repartition.line', where: [
            ['tax_id', 'in', $taxes], ['document_type', '=', 'invoice'], ['repartition_type', '=', 'tax'], ['use_in_tax_closing', '=', true],
        ]) > 0;

        return $comesBack ? $taxes : throw new ExpenseRefusedException(reason: 'expense_odoo_tax_does_not_come_back');
    }

    /** What of the cost each analytic account bears, in percent. The part of another company is no analytic part of this one. @return array<string, float> */
    private function distribution(OdooScope $scope, ShopExpense $expense): array
    {
        $distribution = [];
        foreach ($expense->shares->reject(static fn (ShopExpenseShare $share): bool => $share->is_between_companies) as $share) {
            $account = $this->mapped(scope: $scope, setting: 'analytics', key: $share->kind->value . ':' . ($share->target ?? $share->country))
                ?? throw new ExpenseRefusedException(reason: 'expense_odoo_no_analytic', facts: [':part' => (string) ($share->target ?? $share->country)]);
            $percent = Money::of((string) $share->amount)->times(100)->dividedBy((string) $expense->total);
            $distribution[(string) $account] = Money::of($distribution[(string) $account] ?? 0)->plus($percent)->toFloat();
        }

        return $distribution;
    }

    private function mapped(OdooScope $scope, string $setting, string $key): ?int
    {
        $map = $this->setting(scope: $scope, name: $setting);

        return $key !== '' && is_array($map) ? ExpenseWrite::idOf($map[$key] ?? null) : null;
    }

    private function setting(OdooScope $scope, string $name): mixed
    {
        return $this->policies->setting(scope: $scope, domain: OdooDomain::Expenses, name: $name);
    }

    private function written(string $amount, string $currency): string
    {
        return Money::of($amount)->toScale($this->money->decimalsOf(currency: $currency));
    }
}
