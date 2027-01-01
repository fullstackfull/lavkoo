<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseAnswer;
use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseQuestion;
use App\Models\ShopExpense;
use App\Models\ShopExpenseChoice;
use App\Models\ShopExpenseCompanyPaper;
use App\Models\ShopExpenseGoodsPart;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseBetweenCompanies;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseChoices;
use App\Services\Odoo\Expenses\ExpenseIntoGoods;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\ExpenseSums;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What only the owner decides: closed until answered, recorded with its reason, and never told to Odoo. */
class ExpenseChoicesTest extends ExpensesTestCase
{
    private const DAY = ['starts_on' => '2027-03-01'];
    private const MASTER_TOO = 26;

    public function test_while_nobody_has_answered_nothing_of_the_three_can_be_done(): void
    {
        $freight = $this->freight();
        $shared = $this->shared();
        $this->order();

        $this->assertRefused('expense_nobody_has_chosen_this', fn () => app(ExpenseIntoGoods::class)->prepare($freight, 1, $this->admin(self::MASTER)));
        $this->assertRefused('expense_nobody_has_chosen_this', fn () => app(ExpenseBetweenCompanies::class)->prepare($shared->shares()->where('is_between_companies', true)->sole(), $this->admin(self::MASTER)));
        $this->assertRefused('expense_nobody_has_chosen_this', fn () => $this->write($this->wages(), self::MASTER));
        $this->assertNotContains(ExpenseCategory::Payroll, app(ExpenseChoices::class)->categoriesFor($this->admin(self::MASTER)));
        $this->assertSame([0, 0, 0], [ShopExpenseChoice::query()->count(), ShopExpenseGoodsPart::query()->count(), ShopExpenseCompanyPaper::query()->count()]);
    }

    public function test_an_answer_needs_its_day_its_reason_and_what_it_rests_on_and_the_earlier_ones_stay(): void
    {
        $this->assertRefused('expense_you_may_not_do_this', fn () => $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::MonthlyTotal, self::DAY, by: self::DIRECTOR));
        $this->assertRefused('expense_that_is_no_answer_to_this', fn () => $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::ByValue, self::DAY));
        $this->assertRefused('expense_say_from_which_day', fn () => $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::MonthlyTotal));
        $this->assertRefused('expense_name_the_costs_that_enter_goods', fn () => $this->choose(ExpenseQuestion::CostOfGoods, ExpenseAnswer::ByValue, self::DAY + ['categories' => ['rent']]));
        foreach ([null, '0', '100.5', '-3'] as $margin) {
            $this->assertRefused('expense_say_which_margin', fn () => $this->choose(ExpenseQuestion::BetweenCompanies, ExpenseAnswer::WithAMargin, self::DAY + ['margin_percent' => $margin]));
        }
        $this->assertRefused('expense_a_reason_is_needed', fn () => app(ExpenseChoices::class)->choose('SA', ExpenseQuestion::Payroll, ExpenseAnswer::Elsewhere, ' ', $this->admin(self::MASTER)));

        $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::MonthlyTotal, self::DAY);
        $choices = app(ExpenseChoices::class);
        $this->assertSame([false, true, false], [
            $choices->open('SA', ExpenseQuestion::Payroll, '2027-02-28') !== null, $choices->open('SA', ExpenseQuestion::Payroll, '2027-03-01') !== null, $choices->open('KW', ExpenseQuestion::Payroll, '2027-03-01') !== null,
        ]);
        $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::Closed);
        $this->assertNull($choices->open('SA', ExpenseQuestion::Payroll, '2027-03-01'));
        $this->assertSame(['monthly_total', 'closed'], ShopExpenseChoice::query()->orderBy('id')->pluck('answer')->map->value->all());
    }

    public function test_a_cost_is_divided_over_the_goods_to_the_last_coin_and_no_cost_price_or_sum_changes(): void
    {
        $this->order();
        $freight = $this->freight();
        $rent = $this->approved(['document_number' => 'R-9']);
        $before = [DB::table('purchase_order_items')->get()->toJson(), $this->sums()];
        $this->choose(ExpenseQuestion::CostOfGoods, ExpenseAnswer::ByValue, self::DAY + ['categories' => ['shipping']]);
        $goods = app(ExpenseIntoGoods::class);
        $this->assertRefused('expense_you_may_not_do_this', fn () => $goods->prepare($freight, 1, $this->admin(self::MAKER)));
        $this->assertRefused('expense_goods_have_not_come', fn () => $goods->prepare($freight, 2, $this->admin(self::MANAGER)));
        $this->assertRefused('expense_this_cost_does_not_enter_goods', fn () => $goods->prepare($rent, 1, $this->admin(self::MANAGER)));

        // Lines of 3 × 10, 3 × 10 and 1 × 30 came: a third each of 100.
        $this->assertSame(['33.340000', '33.330000', '33.330000'], $goods->prepare($freight, 1, $this->admin(self::MANAGER))->pluck('cost')->all());
        $this->choose(ExpenseQuestion::CostOfGoods, ExpenseAnswer::ByQuantity, self::DAY + ['categories' => ['shipping']]);
        $this->assertSame(['42.860000', '42.860000', '14.280000'], $goods->prepare($freight, 1, $this->admin(self::MANAGER))->pluck('cost')->all());

        $this->assertSame(3, ShopExpenseGoodsPart::query()->count(), 'the record is made anew and not added to');
        $this->assertSame($before, [DB::table('purchase_order_items')->get()->toJson(), $this->sums()]);
        $goods->takeBack($freight, $this->admin(self::MANAGER));
        $this->assertSame(0, ShopExpenseGoodsPart::query()->count());
    }

    public function test_the_amount_between_two_companies_is_reckoned_by_the_answer_and_asked_of_the_paper(): void
    {
        $share = $this->shared()->shares()->where('is_between_companies', true)->sole();
        $papers = app(ExpenseBetweenCompanies::class);
        $this->choose(ExpenseQuestion::BetweenCompanies, ExpenseAnswer::ByTheAccountants);
        $this->assertRefused('expense_nobody_has_chosen_this', fn () => $papers->prepare($share, $this->admin(self::MANAGER)));
        $this->choose(ExpenseQuestion::BetweenCompanies, ExpenseAnswer::AtCost, self::DAY);
        $this->assertSame('25.000000', $papers->prepare($share, $this->admin(self::MANAGER))->net);
        $this->choose(ExpenseQuestion::BetweenCompanies, ExpenseAnswer::WithAMargin, self::DAY + ['margin_percent' => '7.5']);

        $paper = $papers->prepare($share, $this->admin(self::MANAGER));

        $this->assertSame(['25.000000', '7.500000', '26.880000', 1], [$paper->refresh()->cost, $paper->margin_percent, $paper->net, ShopExpenseCompanyPaper::query()->count()]);
        $this->assertNull($share->refresh()->paper_number, 'reckoned is not written');
        // The other company counts in its own currency, so its amount is what its paper says.
        $papers->writeThePaper($share, 'IC-1', '2027-03-10', '2.150', $this->admin(self::MANAGER));
        $this->assertRefused('expense_paper_between_companies_after_approval', fn () => $papers->prepare($share, $this->admin(self::MANAGER)));
    }

    public function test_what_was_prepared_falls_with_the_division_it_rested_on(): void
    {
        $shared = $this->shared();
        $this->choose(ExpenseQuestion::BetweenCompanies, ExpenseAnswer::AtCost, self::DAY);
        app(ExpenseBetweenCompanies::class)->prepare($shared->shares()->where('is_between_companies', true)->sole(), $this->admin(self::MANAGER));

        app(ExpenseBook::class)->change($shared, $this->typed(['net' => '200']), $this->admin(self::MANAGER), $shared->refresh()->version);

        $this->assertSame(0, ShopExpenseCompanyPaper::query()->count());
    }

    public function test_payroll_is_one_sum_seen_by_those_named_for_it_and_never_sent(): void
    {
        $books = $this->connect();
        $this->switchOn(ExpenseSettings::TO_ODOO);
        $this->choose(ExpenseQuestion::Payroll, ExpenseAnswer::MonthlyTotal, self::DAY);
        $this->assertRefused('expense_you_may_not_do_this', fn () => $this->write($this->wages(), self::MANAGER));
        $this->assertRefused('expense_payroll_is_one_sum', fn () => $this->write($this->wages(['supplier_id' => 1]), self::MASTER));

        $wages = $this->approved($this->wages(), by: self::MASTER, approver: self::MASTER_TOO);

        $access = app(ExpenseAccess::class);
        $this->assertTrue($access->visibleTo($this->admin(self::MASTER))->whereKey($wages->id)->exists());
        $this->assertFalse($access->visibleTo($this->admin(self::DIRECTOR))->whereKey($wages->id)->exists());
        $this->assertNotContains(ExpenseCategory::Payroll, app(ExpenseChoices::class)->categoriesFor($this->admin(self::DIRECTOR)));
        $this->assertContains(ExpenseCategory::Payroll, app(ExpenseChoices::class)->categoriesFor($this->admin(self::MASTER)));
        $this->assertRefused('expense_payroll_is_not_sent', fn () => app(ExpenseSending::class)->send($wages, $this->admin(self::MASTER)));
        $this->assertRefused('expense_payroll_is_not_sent', fn () => app(ExpenseSending::class)->tie($wages, 101, $this->admin(self::MASTER)));
        $this->assertSame([], $books->asked);
    }

    public function test_the_owner_answers_on_the_page_and_the_expense_shows_what_it_opens(): void
    {
        $freight = $this->freight();
        $shared = $this->shared();
        $this->order();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $freight->id))->assertOk()->assertDontSee(translate('what_the_goods_would_bear'));
        $this->as(self::DIRECTOR)->post(route('admin.odoo.expenses.settings.choices.save'), ['question' => 'payroll', 'answer' => 'monthly_total'])->assertForbidden();
        $this->as(self::MASTER)->get(route('admin.odoo.expenses.settings.index'))->assertOk()->assertSee(translate('expense_nobody_has_answered'));
        $answer = ['country' => 'SA', 'starts_on' => '2027-03-01', 'reason' => 'So decided'];
        $this->as(self::MASTER)->post(route('admin.odoo.expenses.settings.choices.save'), ['question' => 'cost_of_goods', 'answer' => 'by_value', 'categories' => ['shipping', 'customs_duties']] + $answer)->assertRedirect();
        $this->as(self::MASTER)->post(route('admin.odoo.expenses.settings.choices.save'), ['question' => 'between_companies', 'answer' => 'with_a_margin', 'margin_percent' => '5'] + $answer)->assertRedirect();
        $this->as(self::MASTER)->get(route('admin.odoo.expenses.settings.index'))->assertOk()->assertSee('So decided')->assertSee(translate('expense_answer_by_value'));

        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $freight->id))->assertOk()->assertSee('PO-1')->assertDontSee('PO-2');
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.goods.divide', $freight->id), ['purchase_order' => 1])->assertRedirect();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $freight->id))->assertOk()->assertSee('33.34');
        $this->as(self::MANAGER)->delete(route('admin.odoo.expenses.goods.take_back', $freight->id))->assertRedirect();
        $this->assertSame(0, ShopExpenseGoodsPart::query()->count());

        $share = $shared->shares()->where('is_between_companies', true)->sole();
        $this->as(self::MANAGER)->post(route('admin.odoo.expenses.shares.reckon', [$shared->id, $share->id]))->assertRedirect();
        $this->as(self::MANAGER)->get(route('admin.odoo.expenses.show', $shared->id))->assertOk()->assertSee('26.25');
        $this->as(self::MASTER)->post(route('admin.odoo.expenses.settings.choices.save'), ['question' => 'payroll', 'answer' => 'elsewhere', 'reason' => 'Another unit'])->assertRedirect();
        $this->assertSame(count(ExpenseAccess::companies()), ShopExpenseChoice::query()->where('question', 'payroll')->count(), 'without a company it is the answer of each');
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('admins')->insert(['id' => self::MASTER_TOO, 'name' => 'Employee 26', 'email' => '26@example.test', 'admin_role_id' => 1]);
    }

    private function choose(ExpenseQuestion $question, ExpenseAnswer $answer, array $facts = [], int $by = self::MASTER): ShopExpenseChoice
    {
        return app(ExpenseChoices::class)->choose(country: 'SA', question: $question, answer: $answer, reason: 'The owner said so', admin: $this->admin($by), facts: $facts);
    }

    private function freight(): ShopExpense
    {
        return $this->approved(['category' => 'shipping', 'document_number' => 'F-1', 'supplier_id' => 2]);
    }

    private function shared(): ShopExpense
    {
        return $this->approved(['shares' => [['kind' => 'shop', 'country' => 'SA', 'percent' => '75'], ['kind' => 'shop', 'country' => 'KW', 'percent' => '25']]]);
    }

    /** @return array<string, mixed> */
    private function wages(array $other = []): array
    {
        return $other + ['category' => 'payroll', 'supplier_id' => null, 'party_name' => 'Payroll of March', 'document_type' => 'claim', 'document_number' => 'P-3', 'net' => '9000', 'tax_recoverable' => '0'];
    }

    private function order(): void
    {
        DB::table('purchase_orders')->insert([['id' => 1, 'reference' => 'PO-1', 'status' => 'received', 'currency' => 'SAR'], ['id' => 2, 'reference' => 'PO-2', 'status' => 'ordered', 'currency' => 'SAR']]);
        DB::table('purchase_order_items')->insert(array_map(static fn (array $line): array => array_combine(['purchase_order_id', 'product_id', 'qty_ordered', 'qty_received', 'unit_cost', 'line_total'], $line), [
            [1, 7, 3, 3, 10, 30], [1, 8, 3, 3, 10, 30], [1, 9, 2, 1, 30, 60], [1, 10, 5, 0, 30, 150], [2, 7, 5, 0, 10, 50],
        ]));
    }

    private function sums(): string
    {
        $sums = app(ExpenseSums::class)->of(country: 'SA', from: CarbonImmutable::parse('2027-03-01'), to: CarbonImmutable::parse('2027-03-31'));

        return (string) $sums['cost'];
    }
}
