<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PaymentState;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\ShopExpense;
use App\Models\ShopExpenseContract;
use App\Models\ShopExpensePaper;
use App\Models\ShopExpenseRule;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpenseSeal;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The pages of the expenses, by the people who open them. */
class ExpensePagesTest extends ExpensesTestCase
{
    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_switched_off_there_is_no_page_and_nothing_is_written(): void
    {
        $expense = $this->write();
        $rows = DB::table('shop_expenses')->count();
        app(ExpenseSettings::class)->save(switches: [ExpenseSettings::CONTRACTS => true, ExpenseSettings::PHONE => true], roles: []);

        $this->as(self::MASTER);
        foreach (['index', 'create', 'quick', 'export', 'import.template', 'report', 'contracts.index'] as $page) {
            $this->get(route("admin.odoo.expenses.{$page}"))->assertNotFound();
        }
        $this->get(route('admin.odoo.expenses.show', $expense->id))->assertNotFound();
        $this->post(route('admin.odoo.expenses.store'), $this->form())->assertNotFound();
        $this->assertSame($rows, DB::table('shop_expenses')->count());
        $this->get(route('admin.odoo.expenses.settings.index'))->assertOk();
    }

    public function test_only_whoever_settles_it_opens_the_settings(): void
    {
        $this->as(self::DIRECTOR)->get(route('admin.odoo.expenses.settings.index'))->assertForbidden();
        $this->as(self::DIRECTOR)->post(route('admin.odoo.expenses.settings.save'), ['switches' => ['profit' => 1]])->assertForbidden();
        $this->as(self::STRANGER)->get(route('admin.odoo.expenses.index'))->assertRedirect();
        $this->assertFalse(app(ExpenseSettings::class)->isOn(switch: ExpenseSettings::PROFIT));
    }

    public function test_the_paper_photographed_on_a_phone_is_handed_in_at_once(): void
    {
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.quick'))->assertOk()->assertSee('data-k-exp-quick', false);
        $this->as(self::MAKER)->post(route('admin.odoo.expenses.store'), [
            'country' => 'SA', 'category' => 'telecoms', 'party_name' => 'Phone company', 'issued_on' => '2027-03-01', 'net' => '40.25', 'paid_by' => 'employee', 'employee_id' => self::MAKER,
            'document_type' => 'receipt', 'submit' => 1, 'papers' => [UploadedFile::fake()->image('slip.jpg', 60, 90)],
        ])->assertRedirect(route('admin.odoo.expenses.show', ShopExpense::query()->max('id')));

        $expense = ShopExpense::query()->latest('id')->firstOrFail();
        $this->assertSame([ExpenseState::Submitted, '40.250000', 1], [$expense->state, $expense->total, $expense->papers()->count()]);
    }

    public function test_nobody_writes_an_expense_in_the_name_of_another_without_seeing_all(): void
    {
        $this->as(self::MAKER)->post(route('admin.odoo.expenses.store'), $this->form(['paid_by' => 'employee', 'employee_id' => self::SECOND_MAKER]));

        $this->assertSame(0, ShopExpense::query()->count());
    }

    public function test_the_full_form_keeps_its_division_and_leaves_out_the_empty_rows(): void
    {
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.create'))->assertOk();
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.store'), $this->form([
            'lines' => [['description' => '', 'quantity' => '', 'unit_price' => '']],
            'shares' => [...$this->threeQuartersAndOne(), ['kind' => 'department', 'target' => '', 'percent' => '', 'amount' => '']],
        ]))->assertRedirect();

        $expense = ShopExpense::query()->firstOrFail();
        $this->assertSame(['90.000000', '30.000000'], $expense->shares()->orderBy('id')->pluck('amount')->map(static fn (mixed $amount): string => bcadd((string) $amount, '0', 6))->all());
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.edit', $expense->id))->assertOk()->assertSee('value="75"', false);
    }

    public function test_an_approval_is_given_paid_and_shown_on_the_page(): void
    {
        $expense = app(ExpenseApprovals::class)->submit($this->write(['shares' => $this->threeQuartersAndOne()]), $this->admin(self::MAKER));
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertDontSee('value="approve"', false);
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertSee('value="approve"', false);
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.decide', $expense->id), ['decision' => 'approve', 'seal' => ExpenseSeal::of($expense->refresh())]);
        $payment = ['amount' => '70', 'paid_on' => today()->toDateString(), 'reference' => 'TR-1'];
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.pay', $expense->id), $payment);
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.pay', $expense->id), $payment);

        $expense->refresh();
        $this->assertSame([ExpenseState::Approved, PaymentState::Partial, '50.000000', 1], [$expense->state, $expense->payment_state, $expense->open_amount, $expense->payments()->count()]);
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertSee('50.00')->assertSee('TR-1');
    }

    public function test_a_change_seen_by_the_approver_in_an_old_page_is_not_approved(): void
    {
        $expense = app(ExpenseApprovals::class)->submit($this->write(), $this->admin(self::MAKER));
        $old = ExpenseSeal::of($expense->refresh());
        $this->as(self::MAKER)->post(route('admin.odoo.expenses.update', $expense->id), $this->form(['net' => '900', 'version' => $expense->version]));
        app(ExpenseApprovals::class)->submit($expense->refresh(), $this->admin(self::MAKER));
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.decide', $expense->id), ['decision' => 'approve', 'seal' => $old]);

        $this->assertSame([ExpenseState::Submitted, '920.000000'], [$expense->refresh()->state, $expense->total]);
    }

    public function test_the_expense_and_the_paper_of_another_are_not_there(): void
    {
        $expense = $this->write();
        $paper = $this->paperOf($expense);
        $address = route('admin.odoo.expenses.papers.read', [$expense->id, $paper->id]);
        $this->as(self::MAKER)->get($address)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->as(self::SECOND_MAKER)->get($address)->assertNotFound();
        $this->as(self::SECOND_MAKER)->get(route('admin.odoo.expenses.show', $expense->id))->assertNotFound();
        $this->as(self::SECOND_MAKER)->post(route('admin.odoo.expenses.cancel', $expense->id), ['reason' => 'no'])->assertNotFound();
        $this->as(self::STRANGER)->get($address)->assertRedirect();

        $another = $this->write(['document_number' => 'R-78']);
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.papers.read', [$another->id, $paper->id]))->assertNotFound();
        $this->assignStaffCountries(self::MANAGER, ['KW']);
        $this->as(self::MANAGER)->get($address)->assertNotFound();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.index'))->assertOk()->assertDontSee($expense->name());
    }

    public function test_the_part_of_another_company_is_hidden_from_whoever_does_not_work_for_it(): void
    {
        $expense = $this->write(['shares' => [['kind' => 'shop', 'country' => 'SA', 'percent' => '75'], ['kind' => 'shop', 'country' => 'KW', 'percent' => '25']]]);
        $this->assignStaffCountries(self::MANAGER, ['SA']);

        $this->as(self::SECOND_MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertSee('30.00');
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertDontSee('30.00')->assertSee(translate('another_company'));
    }

    public function test_the_list_counts_filters_and_exports_what_one_may_see(): void
    {
        $rent = $this->write();
        $this->write(['document_number' => 'F-1', 'category' => 'telecoms', 'net' => '7', 'supplier_id' => 2]);
        $page = $this->as(self::MANAGER)->get(route('admin.odoo.expenses.index', ['category' => 'rent']))->assertOk();
        $page->assertSee($rent->name())->assertDontSee('F-1');

        $this->as(self::MAKER)->get(route('admin.odoo.expenses.export'))->assertForbidden();
        $file = $this->as(self::MANAGER)->get(route('admin.odoo.expenses.export', ['category' => 'rent']))->assertOk()->streamedContent();
        $this->assertStringContainsString('R-77', $file);
        $this->assertStringNotContainsString('F-1', $file);
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.statement', $rent->id))->assertForbidden();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.statement', $rent->id))->assertOk();
    }

    public function test_an_empty_page_a_file_and_its_wrong_lines_are_shown(): void
    {
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.index'))->assertOk()->assertSee(translate('no_expenses_yet'));
        $file = UploadedFile::fake()->createWithContent('costs.csv', "country,category,party_name,issued_on,currency,net\nSA,telecoms,Phone company,2027-03-01,SAR,10.505\nSA,telecoms,Phone company,2027-03-01,SAR,10.50\n");
        $this->as(self::MAKER)->followingRedirects()->post(route('admin.odoo.expenses.import'), ['file' => $file])->assertOk()->assertSee('SAR')->assertDontSee(':decimals');

        $this->assertSame(1, ShopExpense::query()->count());
    }

    public function test_a_likeness_is_answered_on_the_page_by_whoever_sees_both(): void
    {
        $first = $this->approved();
        $second = $this->write([], self::SECOND_MAKER);
        $this->as(self::SECOND_MAKER)->get(route('admin.odoo.expenses.show', $second->id))->assertOk()->assertSee('k-exp-twin', false)->assertDontSee('name="answer"', false);
        $this->as(self::SECOND_MAKER)->post(route('admin.odoo.expenses.likeness', $second->id), ['answer' => 'two']);
        $this->assertSame('possible', $second->refresh()->likeness->value);
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.likeness', $second->id), ['answer' => 'one', 'of' => $first->id]);

        $this->assertSame($first->id, $second->refresh()->evidence_of_id);
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $second->id))->assertOk()->assertSee($first->name());
    }

    public function test_rules_budgets_contracts_and_the_report(): void
    {
        $this->switchOn(ExpenseSettings::CONTRACTS, ExpenseSettings::PROFIT);
        $this->as(self::MASTER);
        $this->post(route('admin.odoo.expenses.settings.rules.add'), ['from_amount' => '1000', 'currency' => 'sar', 'role_id' => self::ROLE_OF_DIRECTORS, 'approvers' => 1])->assertRedirect();
        $this->post(route('admin.odoo.expenses.settings.budgets.save'), ['country' => 'SA', 'category' => 'rent', 'period' => '2027-03', 'amount' => '90'])->assertRedirect();
        $this->post(route('admin.odoo.expenses.contracts.store'), ['name' => 'Office', 'country' => 'SA', 'category' => 'rent', 'supplier_id' => 1, 'net' => '100', 'every' => 'month', 'starts_on' => '2027-04-01'])->assertRedirect();
        $this->assertSame('SAR', ShopExpenseRule::query()->value('currency'));
        $this->assertSame('100.000000', ShopExpenseContract::query()->firstOrFail()->net);
        $this->approved(['shares' => $this->threeQuartersAndOne()]);

        $this->get(route('admin.odoo.expenses.settings.index'))->assertOk()->assertSee('Role 24');
        $this->get(route('admin.odoo.expenses.contracts.index'))->assertOk()->assertSee('Office');
        $this->get(route('admin.odoo.expenses.report', ['country' => 'SA', 'from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()->assertSee('is-late', false)->assertSee(translate('what_is_left_of_the_profit'));
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.report'))->assertForbidden();
        $this->as(self::MAKER)->get(route('admin.odoo.expenses.contracts.index'))->assertForbidden();
    }

    public function test_what_stands_at_odoo_and_why_it_was_held_back_is_said_in_words(): void
    {
        $this->switchOn(ExpenseSettings::TO_ODOO);
        $books = $this->connect();
        $expense = $this->approved();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertSee(translate('send_to_odoo_as_a_draft'));
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.send', $expense->id))->assertRedirect();

        $this->assertSame('waiting', $expense->refresh()->sending_state->value);
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $expense->id))->assertOk()->assertSee(translate('expense_sending_waiting'));
        $this->assertNotNull($books);
    }

    private function as(int $admin): static
    {
        return $this->actingAs($this->admin($admin), 'admin');
    }

    /** @param array<string, mixed> $other @return array<string, mixed> */
    private function form(array $other = []): array
    {
        return $other + $this->typed();
    }

    private function paperOf(ShopExpense $expense): ShopExpensePaper
    {
        return app(ExpensePapers::class)->keep(expense: $expense, file: UploadedFile::fake()->image('bill.png', 40, 60), kind: 'bill', admin: $this->admin((int) $expense->created_by));
    }
}
