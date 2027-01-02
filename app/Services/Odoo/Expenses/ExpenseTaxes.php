<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Exceptions\ExpenseRefusedException;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxPartySeat;
use App\Models\ShopExpense;
use App\Models\ShopExpenseLine;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxDecisionBook;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\TaxWords;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;
use App\Services\Odoo\Taxes\Who\PartySeats;
use App\Services\OperationalCosts\Support\Money;

/**
 * Asks the tax part about every line of an expense before it goes to Odoo, and holds the expense where the answer is open.
 *
 * Both are switches of the tax part, by company: `decide` keeps the decisions, `hold` makes them binding. Without `hold` an expense goes with the one purchase tax of the settings.
 */
final readonly class ExpenseTaxes
{
    public function __construct(private TaxDesk $desk, private TaxDecisionBook $book, private TaxesOfADocument $taxes, private TaxSwitches $switches, private ExpenseMoney $money, private PartySeats $seats)
    {
    }

    /**
     * @return array{position: int|null, lines: list<array{name: string, price: string, tax_ids: list<int>}>}|null null where the company does not hold its documents by these decisions
     * @throws ExpenseRefusedException when a line is not decided, or its tax is another one than the paper says
     */
    public function decided(OdooScope $scope, ShopExpense $expense): ?array
    {
        if ($scope->legalEntityId === null) {
            return null;
        }
        $lines = $this->linesOf(expense: $expense);
        $subject = self::subjectOf(expense: $expense);
        // What goes back is taxed by its original, and a credit note here does not name one. Asked by its own day it could meet another rate.
        $mayBeAsked = $subject !== null && $expense->document_type !== ExpenseDocument::CreditNote;
        if ($mayBeAsked) {
            $this->desk->ask(array_map(fn (array $line): TaxQuestion => $this->question(scope: $scope, expense: $expense, subject: $subject, line: $line), $lines));
        }
        $this->book->setLinesAside(legalEntityId: $scope->legalEntityId, type: ExpenseInOdoo::LOCAL, id: (string) $expense->id, exceptLines: $mayBeAsked ? array_column($lines, 'line') : []);

        $held = $this->desk->heldBecause(legalEntityId: $scope->legalEntityId, type: ExpenseInOdoo::LOCAL, id: (string) $expense->id);
        if ($held !== null) {
            throw $mayBeAsked ? $this->open(because: $held) : new ExpenseRefusedException(reason: $subject === null ? 'expense_odoo_tax_goods_or_service' : 'expense_odoo_tax_of_a_credit_note');
        }

        return $this->switches->isOn(ability: TaxSwitches::HOLD, legalEntityId: $scope->legalEntityId) ? $this->carried(scope: $scope, expense: $expense, lines: $lines) : null;
    }

    /** @param list<array{line: string, name: string, net: string, tax: string}> $lines */
    private function carried(OdooScope $scope, ShopExpense $expense, array $lines): array
    {
        $answer = $this->taxes->of(scope: $scope, type: ExpenseInOdoo::LOCAL, id: (string) $expense->id);
        if ($answer['held'] !== null) {
            throw $this->open(because: $answer['held']);
        }
        $comesBack = $this->book->ofDocument(legalEntityId: (int) $scope->legalEntityId, type: ExpenseInOdoo::LOCAL, id: (string) $expense->id)
            ->filter(static fn (OdooTaxDecision $row): bool => $row->tax_kind === TaxKind::Consumption && $row->treatment !== TaxTreatment::ReverseCharge)
            ->map(static fn (OdooTaxDecision $row): string => (string) ($row->deductible ?? '0'));
        if (!Money::sum($comesBack)->equals((string) $expense->tax_recoverable)) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_tax_is_another');
        }

        return [
            'position' => $answer['position'],
            'lines' => array_map(static function (array $line) use ($answer): array {
                $decided = $answer['lines'][$line['line']];

                return [
                    'name' => $line['name'],
                    'price' => $decided['includes_tax_there'] === true ? Money::of($decided['net'])->plus($decided['tax'])->toStorage() : $decided['net'],
                    'tax_ids' => $decided['tax_ids'],
                ];
            }, $lines),
        ];
    }

    /** The lines with their part of the discount taken off and their part of the tax beside them, each adding up to the last decimal. @return list<array{line: string, name: string, net: string, tax: string}> */
    private function linesOf(ShopExpense $expense): array
    {
        $net = Money::of((string) $expense->net)->minus((string) $expense->discount);
        $tax = Money::of((string) $expense->tax_recoverable)->plus((string) $expense->tax_not_recoverable);
        if ($expense->lines->isEmpty() || !Money::of((string) $expense->net)->isPositive()) {
            return [['line' => '', 'name' => $expense->description ?? $expense->party_name, 'net' => $net->toStorage(), 'tax' => $tax->toStorage()]];
        }
        $decimals = $this->money->decimalsOf(currency: $expense->currency);
        $across = static fn (Money $whole): array => $whole->acrossParts(
            $expense->lines->map(static fn (ShopExpenseLine $line): Money => $whole->times((string) $line->net)->dividedBy((string) $expense->net))->all(),
            $decimals,
        );
        [$nets, $taxes] = [$across($net), $across($tax)];

        return $expense->lines->values()->map(static fn (ShopExpenseLine $line, int $index): array => [
            'line' => (string) $line->id, 'name' => $line->description, 'net' => $nets[$index]->toStorage(), 'tax' => $taxes[$index]->toStorage(),
        ])->all();
    }

    /** @param array{line: string, name: string, net: string, tax: string} $line */
    private function question(OdooScope $scope, ShopExpense $expense, string $subject, array $line): TaxQuestion
    {
        return new TaxQuestion(
            of: new LocalRef(type: ExpenseInOdoo::LOCAL, id: (string) $expense->id, line: $line['line'], version: (string) $expense->version),
            direction: TaxDirection::Purchase,
            subject: $subject,
            amount: $line['net'],
            legalEntityId: $scope->legalEntityId,
            country: $expense->country,
            taxDate: $expense->issued_on->toDateString(),
            currency: $expense->currency,
            decimals: $this->money->decimalsOf(currency: $expense->currency),
            priceIncludesTax: false,
            chargedTax: $line['tax'],
            facts: ['from' => $this->seats->countryOf(party: OdooTaxPartySeat::SUPPLIER, partyId: $expense->supplier_id)],
            evidence: ['source' => 'shop_expenses', 'tax_date' => 'the day of the paper', 'subject' => 'the category', 'origin' => 'the country written for the supplier'],
        );
    }

    /** Null where the category does not say whether goods or a service were bought. Nobody guesses it. */
    private static function subjectOf(ShopExpense $expense): ?string
    {
        if ($expense->nature === ExpenseNature::Stock) {
            return TaxQuestion::GOODS;
        }

        return match ($expense->category) {
            ExpenseCategory::Goods, ExpenseCategory::DamagedGoods, ExpenseCategory::Packaging => TaxQuestion::GOODS,
            ExpenseCategory::Shipping => TaxQuestion::SHIPPING,
            ExpenseCategory::BankFees => TaxQuestion::FEE,
            ExpenseCategory::Services, ExpenseCategory::Advertising, ExpenseCategory::Influencers, ExpenseCategory::CustomsClearance, ExpenseCategory::Warehousing,
            ExpenseCategory::Rent, ExpenseCategory::Software, ExpenseCategory::Subscriptions, ExpenseCategory::Telecoms => TaxQuestion::SERVICE,
            default => null,
        };
    }

    private function open(string $because): ExpenseRefusedException
    {
        $code = strtok($because, ':');

        return match ($code) {
            'tax_never_asked' => new ExpenseRefusedException(reason: 'expense_odoo_tax_never_asked'),
            'tax_total_is_not_what_was_charged' => new ExpenseRefusedException(reason: 'expense_odoo_tax_is_another'),
            'tax_side_not_chosen', 'tax_not_tied', 'tax_tie_differs', 'tax_positions_conflict' => new ExpenseRefusedException(reason: 'expense_odoo_tax_not_tied'),
            default => new ExpenseRefusedException(reason: 'expense_odoo_tax_not_decided', facts: [':why' => TaxWords::say('tax_gap_' . $code)]),
        };
    }
}
