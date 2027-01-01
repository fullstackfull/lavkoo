<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Enums\Expenses\PaymentState;
use App\Models\ShopExpense;
use App\Models\ShopExpenseBudget;
use App\Models\ShopExpensePayment;
use App\Models\ShopExpenseRule;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseBetweenCompanies;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseContracts;
use App\Services\Odoo\Expenses\ExpenseImport;
use App\Services\Odoo\Expenses\ExpenseLikeness;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpensePayments;
use App\Services\Odoo\Expenses\ExpenseFilters;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\ExpenseStatement;
use App\Services\Odoo\Expenses\ExpenseSums;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Models\ShopExpenseContract;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The figures of the owner's order, worked out by hand. */
class ExpenseMoneyTest extends ExpensesTestCase
{
    public function test_a_bill_of_120_divided_75_to_25_with_70_paid_leaves_50_open(): void
    {
        $expense = $this->approved(['shares' => $this->threeQuartersAndOne()]);

        $this->assertSame(['90.000000', '30.000000'], $expense->shares()->orderBy('id')->pluck('amount')->map(strval(...))->all());
        $this->assertSame(['75.000000', '25.000000'], $expense->shares()->orderBy('id')->pluck('cost')->map(strval(...))->all(), 'the tax that is given back is nobody\'s cost');

        foreach (range(1, 10) as $ignored) {
            $this->pay($expense, '70', 'TRANSFER-1');
        }

        $expense->refresh();
        $this->assertSame('50.000000', (string) $expense->open_amount);
        $this->assertSame(PaymentState::Partial, $expense->payment_state);
        $this->assertSame(1, ShopExpensePayment::query()->count(), 'one transfer, however often it is written down');
        $this->assertSame(1, ShopExpense::query()->count(), 'a payment is no second expense');
        $this->assertSame('100', (string) $this->sums()['cost']->toScale(0));

        $this->assertRefused('expense_no_more_than_what_is_open', fn () => $this->pay($expense, '50.01', 'TRANSFER-2'));
        $this->assertRefused('expense_reference_is_used', fn () => $this->pay($expense, '50', 'transfer-1'));
        $this->pay($expense, '50', 'TRANSFER-2');
        $this->assertSame(PaymentState::Paid, $expense->refresh()->payment_state);
    }

    public function test_parts_add_up_to_the_last_coin_of_three_decimals(): void
    {
        $expense = $this->write([
            'country' => 'KW', 'currency' => 'KWD', 'net' => '10.000', 'tax_recoverable' => '0',
            'shares' => array_map(static fn (string $name): array => ['kind' => 'product', 'target' => $name, 'percent' => '33.333333'], ['A', 'B', 'C']),
        ]);

        $parts = $expense->shares()->orderBy('id')->pluck('amount')->map(strval(...))->all();
        $this->assertSame('10.000000', bcadd(bcadd($parts[0], $parts[1], 6), $parts[2], 6));
        $this->assertSame([], array_filter($parts, static fn (string $part): bool => !str_ends_with($part, '000')), 'no part of a coin');
        $this->assertRefused('expense_too_many_decimals', fn () => $this->write(['net' => '10.001', 'document_number' => 'R-78']));
        $this->assertRefused('expense_the_parts_are_more_than_the_whole', fn () => $this->write(['document_number' => 'R-79', 'shares' => [['kind' => 'department', 'target' => 'Shop', 'amount' => '120.01']]]));
    }

    public function test_another_currency_keeps_its_rate_and_an_unknown_rate_stays_unknown(): void
    {
        $known = $this->approved(['currency' => 'USD', 'net' => '100', 'tax_recoverable' => '0', 'rate' => '3.75', 'rate_source' => 'bank', 'rate_on' => '2027-03-01']);
        $this->assertSame('375.000000', (string) $known->company_cost);
        DB::table('currencies')->update(['exchange_rate' => 7]);
        $this->assertSame('375.000000', (string) $known->refresh()->company_cost);

        $unknown = $this->approved(['currency' => 'EUR', 'document_number' => 'E-1', 'net' => '10', 'tax_recoverable' => '0']);
        $this->assertNull($unknown->rate);
        $this->assertNull($unknown->company_cost);
        $sums = $this->sums();
        $this->assertSame('375', $sums['cost']->toScale(0));
        $this->assertSame(1, $sums['unknown_rate']);
        $this->assertRefused('expense_a_rate_needs_its_source', fn () => $this->write(['currency' => 'EUR', 'rate' => '4', 'document_number' => 'E-2']));
    }

    public function test_nobody_approves_what_they_had_a_hand_in(): void
    {
        $expense = app(ExpenseApprovals::class)->submit($this->write(by: self::MANAGER), $this->admin(self::MANAGER));

        $this->assertRefused('expense_is_your_own', fn () => $this->approve($expense, self::MANAGER));
        $this->assertRefused('expense_you_may_not_do_this', fn () => $this->approve($expense, self::MAKER));
        $this->assertRefused('expense_you_may_not_do_this', fn () => $this->approve($expense, self::STRANGER));
        $this->assertSame(ExpenseState::Approved, $this->approve($expense, self::SECOND_MANAGER)->state);

        $changed = app(ExpenseApprovals::class)->submit($this->write(['document_number' => 'R-80']), $this->admin(self::MAKER));
        $changed = app(ExpenseBook::class)->change($changed, $this->typed(['document_number' => 'R-80', 'note' => 'Checked']), $this->admin(self::MANAGER), version: 1);
        $this->assertSame(ExpenseState::Submitted, $changed->state, 'a note changes nothing the approval is given to');
        $this->assertRefused('expense_is_your_own', fn () => $this->approve($changed, self::MANAGER));
    }

    public function test_every_rule_that_fits_asks_for_its_people(): void
    {
        ShopExpenseRule::query()->create(['from_amount' => '100', 'role_id' => self::ROLE_OF_DIRECTORS, 'approvers' => 1, 'is_active' => true]);
        ShopExpenseRule::query()->create(['from_amount' => '0', 'category' => 'rent', 'role_id' => self::ROLE_OF_MANAGERS, 'approvers' => 2, 'is_active' => true]);
        ShopExpenseRule::query()->create(['from_amount' => '0', 'country' => 'KW', 'role_id' => 99, 'approvers' => 1, 'is_active' => true]);
        ShopExpenseRule::query()->create(['from_amount' => '0', 'currency' => 'USD', 'role_id' => 99, 'approvers' => 1, 'is_active' => true]);
        $expense = app(ExpenseApprovals::class)->submit($this->write(), $this->admin(self::MAKER));

        $this->assertSame(ExpenseState::Submitted, $this->approve($expense, self::MANAGER)->state);
        $this->assertRefused('expense_waits_for_another_role', function () use ($expense): void {
            $this->approve($expense, self::DIRECTOR);
            $this->approve($expense, self::DIRECTOR);
        });
        $this->assertSame(ExpenseState::Submitted, $expense->refresh()->state);
        $this->assertSame(ExpenseState::Approved, $this->approve($expense, self::SECOND_MANAGER)->state);
    }

    public function test_an_approval_falls_with_the_amount_the_payee_the_company_or_the_division(): void
    {
        $changes = [
            ['net' => '101'], ['supplier_id' => 2], ['country' => 'KW'], ['shares' => $this->threeQuartersAndOne()], ['category' => 'software'], ['nature' => 'asset'],
        ];
        foreach ($changes as $number => $change) {
            $expense = $this->approved(['document_number' => 'F-' . $number]);
            $changed = app(ExpenseBook::class)->change($expense, $this->typed($change + ['document_number' => 'F-' . $number]), $this->admin(self::MAKER_WHO_SEES_ALL), version: 1);
            $this->assertSame(ExpenseState::Draft, $changed->state, json_encode($change));
            $this->assertNull($changed->approved_seal);
        }

        $expense = $this->approved(['document_number' => 'F-9']);
        $this->assertSame(ExpenseState::Approved, app(ExpenseBook::class)->change($expense, $this->typed(['document_number' => 'F-9', 'due_on' => '2027-04-30']), $this->admin(self::MANAGER), version: 1)->state);
        $this->assertRefused('expense_changed_since_you_read_it', fn () => app(ExpenseBook::class)->change($expense, $this->typed(), $this->admin(self::MANAGER), version: 1));
    }

    private const MAKER_WHO_SEES_ALL = self::DIRECTOR;

    public function test_a_claim_is_repaid_once_and_not_after_its_amount_changed(): void
    {
        $claim = ['category' => 'employee_claims', 'paid_by' => 'employee', 'employee_id' => self::SECOND_MAKER, 'supplier_id' => null, 'party_name' => 'Taxi', 'document_type' => 'claim', 'document_number' => null, 'net' => '40', 'tax_recoverable' => '0'];
        $expense = $this->write($claim, by: self::SECOND_MAKER);
        $paper = UploadedFile::fake()->createWithContent('taxi.pdf', "%PDF-1.4\ntaxi");
        app(ExpensePapers::class)->keep($expense, $paper, 'receipt', $this->admin(self::SECOND_MAKER));

        $again = $this->write(['party_name' => 'Taxi of the airport', 'net' => '55'] + $claim, by: self::SECOND_MAKER);
        app(ExpensePapers::class)->keep($again, UploadedFile::fake()->createWithContent('renamed.pdf', "%PDF-1.4\ntaxi"), 'receipt', $this->admin(self::SECOND_MAKER));
        $again->refresh();
        $this->assertSame([Likeness::Possible, ExpenseLikeness::SAME_FILE], [$again->likeness, $again->likeness_reason]);
        $this->assertRefused('expense_may_be_a_second_one', fn () => app(ExpenseApprovals::class)->submit($again, $this->admin(self::SECOND_MAKER)));

        $approved = $this->approve(app(ExpenseApprovals::class)->submit($expense, $this->admin(self::SECOND_MAKER)));
        $changed = app(ExpenseBook::class)->change($approved, $this->typed(['net' => '44'] + $claim), $this->admin(self::SECOND_MAKER), version: $approved->version);
        $this->assertSame(ExpenseState::Draft, $changed->state);
        $this->assertRefused('expense_is_paid_after_approval', fn () => $this->pay($changed, '44', 'CASH-1'));

        app(ExpenseBook::class)->cancel($again, $this->admin(self::SECOND_MAKER), 'The same paper');
        $approved = $this->approve(app(ExpenseApprovals::class)->submit($changed, $this->admin(self::SECOND_MAKER)));
        $this->pay($approved, '44', 'CASH-1');
        $this->pay($approved, '44', 'CASH-1');
        $this->assertSame('0.000000', (string) $approved->refresh()->open_amount);
        $this->assertRefused('expense_no_more_than_what_is_open', fn () => $this->pay($approved, '44', 'CASH-2'));
    }

    public function test_one_fee_with_four_papers_is_one_cost(): void
    {
        $fee = ['category' => 'subscriptions', 'supplier_id' => 2, 'settlement_reference' => 'SET-5', 'net' => '30', 'tax_recoverable' => '0'];
        $bill = $this->write(['document_number' => 'FEE-1', 'document_type' => 'bill'] + $fee);
        $papers = [
            $this->write(['document_number' => 'API-9', 'document_type' => 'platform_statement'] + $fee),
            $this->write(['document_number' => 'FEE 1', 'document_type' => 'bill', 'settlement_reference' => null] + $fee),
            $this->write(['document_number' => null, 'document_type' => 'bank_deduction', 'settlement_reference' => null, 'issued_on' => '2027-03-03'] + $fee),
        ];
        $this->assertSame([ExpenseLikeness::SAME_SETTLEMENT, ExpenseLikeness::SAME_NUMBER, ExpenseLikeness::SAME_AMOUNT], array_map(static fn (ShopExpense $paper): ?string => $paper->likeness_reason, $papers));

        foreach ($papers as $paper) {
            app(ExpenseLikeness::class)->keepAsEvidence($paper, $bill, $this->admin(self::MANAGER));
            $this->assertRefused('expense_is_not_a_draft', fn () => app(ExpenseApprovals::class)->submit($paper, $this->admin(self::MAKER)));
        }
        $this->approve(app(ExpenseApprovals::class)->submit($bill, $this->admin(self::MAKER)));

        $this->assertSame('30', $this->sums()['cost']->toScale(0));
        $this->assertSame(0, $this->sums()['waiting_count']);
    }

    public function test_a_contract_gives_one_draft_for_a_period_however_often_it_runs(): void
    {
        $contract = ShopExpenseContract::query()->create([
            'name' => 'Software of the shop', 'country' => 'SA', 'nature' => 'running', 'category' => 'subscriptions', 'supplier_id' => 2, 'party_name' => 'Advertising house', 'currency' => 'SAR', 'net' => '30',
            'tax_recoverable' => '0', 'tax_not_recoverable' => '0', 'every' => 'month', 'starts_on' => '2027-01-31', 'days_to_pay' => 10, 'is_active' => true,
        ]);
        $contract->forceFill(['created_at' => '2027-01-31'])->save();
        $this->assertSame(0, app(ExpenseContracts::class)->run(CarbonImmutable::parse('2027-03-31')), 'nothing while it is switched off');
        $this->switchOn(ExpenseSettings::CONTRACTS);

        $made = array_map(static fn (): int => app(ExpenseContracts::class)->run(CarbonImmutable::parse('2027-03-31')), range(1, 10));

        $this->assertSame([3, 0, 0, 0, 0, 0, 0, 0, 0, 0], $made);
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], ShopExpense::query()->orderBy('id')->pluck('contract_period')->all());
        $this->assertSame([ExpenseState::Draft], ShopExpense::query()->get()->pluck('state')->unique()->values()->all());

        $bill = $this->write(['category' => 'subscriptions', 'supplier_id' => 2, 'document_number' => 'S-3', 'issued_on' => '2027-03-10', 'net' => '31', 'tax_recoverable' => '0']);
        $this->assertSame(ExpenseLikeness::SAME_CONTRACT, $bill->likeness_reason, 'the final bill is asked about beside the draft of its period');
    }

    public function test_the_part_of_another_company_moves_only_by_a_paper(): void
    {
        $expense = $this->approved(['tax_recoverable' => '0', 'net' => '120', 'shares' => [['kind' => 'shop', 'country' => 'SA', 'percent' => '75'], ['kind' => 'shop', 'country' => 'KW', 'percent' => '25']]]);
        $this->assertSame('120', $this->sums()['cost']->toScale(0));
        $this->assertSame('0', $this->sums('KW')['cost']->toScale(0));

        $share = $expense->shares()->where('country', 'KW')->sole();
        app(ExpenseBetweenCompanies::class)->writeThePaper($share, number: 'IC-1', day: '2027-03-05', amount: '2.450', admin: $this->admin(self::DIRECTOR));

        $this->assertSame('90', $this->sums()['cost']->toScale(0));
        $this->assertSame('30', $this->sums()['handed_on']->toScale(0));
        $this->assertSame('2.450', $this->sums('KW')['cost']->toScale(3));
        $this->assertRefused('expense_paper_between_companies_after_approval', fn () => app(ExpenseBetweenCompanies::class)->writeThePaper($share, 'IC-2', '2027-03-05', '2.450', $this->admin(self::DIRECTOR)));
    }

    public function test_what_the_company_still_holds_is_no_cost_and_a_credit_note_gives_back(): void
    {
        foreach (['asset', 'deposit', 'stock', 'advance', 'transfer', 'prepayment'] as $nature) {
            $this->approved(['nature' => $nature, 'document_number' => 'N-' . $nature]);
        }
        $this->approved(['document_number' => 'R-1']);
        $this->approved(['document_number' => 'C-1', 'document_type' => 'credit_note', 'net' => '40', 'tax_recoverable' => '8']);
        $sums = $this->sums();

        $this->assertSame('60', $sums['cost']->toScale(0));
        $this->assertCount(6, $sums['not_costs']);
        $this->assertSame('100', $sums['not_costs']['asset']->toScale(0));
        $this->assertSame('60', $sums['undivided']->toScale(0));
    }

    public function test_a_file_read_twice_makes_its_lines_once(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'expenses');
        file_put_contents($path, implode("\n", [
            'country,category,party_name,issued_on,currency,net,document_number', 'SA,telecoms,Phone company,2027-03-01,SAR,10.50,T-1', 'SA,parking,Garage,2027-03-01,SAR,5,', 'SA,telecoms,Phone company,2027-13-01,SAR,1,T-2',
            'KW,telecoms,Phone company,2027-03-01,KWD,1.255,T-1',
        ]));

        $first = app(ExpenseImport::class)->read($path, $this->admin(self::MAKER));
        $second = app(ExpenseImport::class)->read($path, $this->admin(self::MAKER));

        $this->assertSame(['made' => 2, 'there' => 0, 'wrong' => [['line' => 3, 'reason' => 'expense_file_unknown_kind', 'named' => []], ['line' => 4, 'reason' => 'expense_file_wrong_day', 'named' => []]]], $first);
        $this->assertSame([0, 2], [$second['made'], $second['there']]);
    }

    public function test_an_employee_of_one_company_never_sees_another(): void
    {
        $here = $this->write();
        $there = $this->write(['country' => 'KW', 'currency' => 'KWD', 'document_number' => 'K-1']);
        $this->assignStaffCountries(self::MANAGER, ['KW']);

        $access = app(ExpenseAccess::class);
        $this->assertSame([$there->id], $access->visibleTo($this->admin(self::MANAGER))->pluck('id')->all());
        $this->assertSame([], $access->visibleTo($this->admin(self::SECOND_MAKER))->pluck('id')->all(), 'a maker sees their own');
        $this->assertRefused('expense_you_may_not_do_this', fn () => $this->approve(app(ExpenseApprovals::class)->submit($here, $this->admin(self::MAKER))));
    }

    public function test_the_lines_of_a_paper_are_kept_with_it_and_written_again_when_it_changes(): void
    {
        $expense = $this->write(['lines' => [['description' => 'Rent', 'quantity' => '1', 'unit_price' => '90'], ['description' => 'Cleaning', 'quantity' => '2', 'unit_price' => '5']]]);
        $this->assertSame(['Rent', 'Cleaning'], DB::table('shop_expense_lines')->where('expense_id', $expense->id)->orderBy('id')->pluck('description')->all());

        app(ExpenseBook::class)->change(expense: $expense, typed: $this->typed(['lines' => [['description' => 'Rent and cleaning', 'quantity' => '1', 'unit_price' => '100']]]), admin: $this->admin(self::MAKER), version: $expense->version);
        $this->assertSame(['Rent and cleaning'], DB::table('shop_expense_lines')->pluck('description')->all());
    }

    public function test_the_statement_of_a_payee_is_their_bills_and_payments_with_what_stays_open(): void
    {
        $bill = $this->approved();
        $this->pay($bill, '70', 'TR-1');
        $this->approved(['document_number' => 'C-1', 'document_type' => 'credit_note', 'net' => '10', 'tax_recoverable' => '2', 'issued_on' => '2027-03-09']);
        $this->approved(['supplier_id' => 2, 'document_number' => 'F-9']);
        $this->write(['document_number' => 'R-not-approved']);

        $lines = app(ExpenseStatement::class)->of(expense: $bill->refresh(), visible: app(ExpenseAccess::class)->visibleTo($this->admin(self::MANAGER)))->all();

        $this->assertSame([
            ['SAR', '2027-03-01', 'bill', $bill->name(), 'R-77', '120.00', '', '120.00'], ['SAR', '2027-03-05', 'payment', $bill->name(), 'TR-1', '', '70.00', '50.00'],
            ['SAR', '2027-03-09', 'credit_note', $lines[2][3], 'C-1', '-12.00', '', '38.00'],
        ], $lines);
    }

    public function test_the_view_over_budget_holds_the_expenses_of_what_cost_more_than_was_planned(): void
    {
        $rent = $this->approved();
        $this->approved(['document_number' => 'T-1', 'category' => 'telecoms']);
        $this->approved(['document_number' => 'R-feb', 'issued_on' => '2027-02-01']);
        $view = fn (): array => ExpenseFilters::ofView(ShopExpense::query(), ExpenseFilters::OVER_BUDGET)->pluck('id')->all();
        $this->assertSame([], $view());

        ShopExpenseBudget::query()->insert([
            ['country' => 'SA', 'category' => 'rent', 'period' => '2027-03', 'amount' => '99.99', 'currency' => 'SAR'], ['country' => 'SA', 'category' => 'telecoms', 'period' => '2027-03', 'amount' => '100', 'currency' => 'SAR'],
        ]);
        $this->assertSame([$rent->id], $view(), 'what was planned exactly is not over it');
    }

    private function pay(ShopExpense $expense, string $amount, string $reference): void
    {
        app(ExpensePayments::class)->record($expense, ['amount' => $amount, 'paid_on' => '2027-03-05', 'reference' => $reference], $this->admin(self::MANAGER));
    }

    /** @return array<string, mixed> */
    private function sums(string $country = 'SA'): array
    {
        return app(ExpenseSums::class)->of(country: $country, from: CarbonImmutable::parse('2027-03-01'), to: CarbonImmutable::parse('2027-03-31'));
    }
}
