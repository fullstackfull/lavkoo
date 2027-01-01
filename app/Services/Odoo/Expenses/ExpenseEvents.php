<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Models\OperationalCostEntry;
use App\Models\OperationalCostInvoice;
use App\Models\ShopExpense;
use App\Models\ShopExpenseBudget;
use App\Models\ShopExpenseCompanyPaper;
use App\Models\ShopExpenseContract;
use App\Models\ShopExpenseGoodsPart;
use App\Models\ShopExpenseLine;
use App\Models\ShopExpensePayment;
use App\Models\ShopExpenseRule;
use App\Models\ShopExpenseShare;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\EventFacts;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;
use App\Services\Odoo\Documents\Register\StatesFactsOfEvents;
use App\Services\Odoo\Expenses\Writes\CreateEmployeeExpense;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;

/** Every way money moves in the expenses, and the one place each is entered. */
final readonly class ExpenseEvents implements DeclaresFinancialEvents, NamesMoneyPlaces, StatesFactsOfEvents
{
    private const COMPANY = 'the company of `shop_expenses.country`';

    public function kinds(): array
    {
        $kind = static fn (string $code, string $model, FinancialDecision $decision, ?string $odooModel, string $why): FinancialEventKind => new FinancialEventKind(
            code: $code,
            domain: OdooDomain::Expenses,
            source: (new $model())->getTable(),
            decision: $decision,
            odooModel: $odooModel,
            why: $why,
        );

        return [
            $kind('expense.bill', ShopExpense::class, FinancialDecision::CreatesADocument, CreateSupplierBill::MODEL, 'One bill for one approved expense, found by the mark of the shop before a second is made.'),
            $kind('expense.credit_note', ShopExpense::class, FinancialDecision::CreatesADocument, CreateSupplierBill::MODEL, 'A paper of its own that takes back; the first bill is not changed.'),
            $kind('expense.employee', ShopExpense::class, FinancialDecision::CreatesADocument, CreateEmployeeExpense::MODEL, 'What an employee paid is owed to the employee; no supplier bill is made beside it.'),
            $kind('expense.payment', ShopExpensePayment::class, FinancialDecision::MatchedOnly, null, 'The payment is entered from the bank statement in Odoo. Entering it from here too would pay the bill twice in the books.'),
            $kind('expense.repayment', ShopExpensePayment::class, FinancialDecision::MatchedOnly, null, 'It closes what is owed to the employee and is no expense.'),
            $kind('expense.bank_deduction', ShopExpense::class, FinancialDecision::TiesToADocument, CreateSupplierBill::MODEL, 'The bank statement of Odoo holds the entry already; the expense is tied to it.'),
            $kind('expense.further_paper', ShopExpense::class, FinancialDecision::MatchedOnly, null, 'A card slip, a statement and a bill of one fee are three papers of one expense.'),
            $kind('expense.transfer', ShopExpense::class, FinancialDecision::TiesToADocument, CreateSupplierBill::MODEL, 'Money between two accounts of one company, or an advance, is no cost; its bank entry stands in Odoo.'),
            $kind('expense.between_companies', ShopExpenseShare::class, FinancialDecision::HeldWithAReason, null, 'Two companies settle by papers the accountants make. Which papers is a question of policy, so the shop keeps their numbers and makes none.'),
            $kind('expense.cost_of_goods', ShopExpenseGoodsPart::class, FinancialDecision::HeldWithAReason, null, 'What the goods of a purchase order would bear of a cost that brought them in. Whether it enters their value is a question of policy; the record is kept and nothing is made of it. The bill itself is `expense.bill`.'),
            $kind('expense.payroll', ShopExpense::class, FinancialDecision::HeldWithAReason, null, 'The wages of a month as one sum, where the owner has opened it. Their entry belongs to the payroll, so the shop makes none.'),
            $kind('expense.cost_of_an_order', OperationalCostEntry::class, FinancialDecision::CreatesADocument, CreateSupplierBill::MODEL, 'Picking, packing, storage, delivery and the like, from `OperationalCosts`. The draft entries that stand (`PKSA-COST-…`) stay the one way they are told; this part tells none. A bill for the same service replaces the estimate and is not told beside it.'),
            $kind('expense.service_bill', OperationalCostInvoice::class, FinancialDecision::CreatesADocument, CreateSupplierBill::MODEL, 'A bill of kind `service`. One `in_invoice` per provider and number; the costs it covers become what it says. This part tells none; an expense written for the same paper names it in `cost_invoice_id`.'),
        ];
    }

    public function facts(): array
    {
        $facts = static fn (string $dates, string $takenBackBy, string $currency = '`shop_expenses.currency`'): EventFacts => new EventFacts(
            part: 'expenses', company: self::COMPANY, currency: $currency, dates: $dates, takenBackBy: $takenBackBy,
        );
        $ofThePaper = '`issued_on` of the paper, `served_on` for the books, `due_on`';

        return [
            'expense.bill' => $facts($ofThePaper, '`expense.credit_note`'),
            'expense.credit_note' => $facts($ofThePaper, 'a new bill'),
            'expense.employee' => $facts('`issued_on`', 'the refusal in Odoo before it is posted, an approved reversal after'),
            'expense.payment' => $facts('`paid_on`', 'the bank', '`shop_expense_payments.currency`'),
            'expense.repayment' => $facts('`paid_on`', 'the bank', '`shop_expense_payments.currency`'),
            'expense.bank_deduction' => $facts('the day of the bank', 'the bank'),
            'expense.further_paper' => $facts('`issued_on`', 'nothing: it moves no money of its own'),
            'expense.transfer' => $facts('the day of the bank', 'the bank'),
            'expense.between_companies' => $facts('the day the papers were made', 'the accountants'),
            'expense.cost_of_goods' => new EventFacts(part: 'expenses', company: self::COMPANY, currency: '`shop_expense_goods_parts.currency`', dates: '`issued_on` of the expense', takenBackBy: 'taking the record back'),
            'expense.payroll' => $facts('`issued_on`', 'the payroll'),
            'expense.cost_of_an_order' => new EventFacts(part: 'expenses', company: 'the company of the scope', currency: '`operational_cost_entries.base_currency`', dates: '`period_date`', takenBackBy: 'the entry that supersedes it'),
            'expense.service_bill' => new EventFacts(part: 'expenses', company: 'the company of the scope', currency: '`operational_cost_invoices.currency`', dates: '`invoice_date`', takenBackBy: 'a credit note of the provider'),
        ];
    }

    public function recordsBesideTheSource(): array
    {
        return [
            (new ShopExpenseLine())->getTable() => ['expense.bill', 'expense.credit_note'],
            (new ShopExpenseCompanyPaper())->getTable() => ['expense.between_companies'],
        ];
    }

    public function holdNoMovement(): array
    {
        return [
            (new ShopExpenseContract())->getTable() => 'What a draft of the next period begins with. Nothing is owed until a paper is approved.',
            (new ShopExpenseBudget())->getTable() => 'What may be spent. A plan.',
            (new ShopExpenseRule())->getTable() => 'From which amount on whose approval is needed.',
        ];
    }
}
