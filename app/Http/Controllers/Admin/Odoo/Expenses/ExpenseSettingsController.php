<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseAnswer;
use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseQuestion;
use App\Models\ShopExpenseBudget;
use App\Models\ShopExpenseRule;
use App\Services\AuditLogger;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseChoices;
use App\Services\Odoo\Expenses\ExpenseMoney;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The one page that answers while everything is off: here it is switched on, and only by whoever may settle it. */
class ExpenseSettingsController extends ExpensePagesController
{
    public function __construct(
        private readonly ExpenseSettings $settings,
        private readonly ExpenseAccess $access,
        private readonly ExpenseMoney $money,
        private readonly AuditLogger $audit,
        private readonly ExpenseChoices $choices,
    ) {
        $this->middleware(function (Request $request, Closure $next): Response {
            $this->mustBeAbleTo(ability: ExpenseAbility::Settle);

            return $next($request);
        });
    }

    public function index(ExpenseSending $sending): View
    {
        $countries = $this->access->countriesOf(admin: $this->admin());

        return view('admin-views.odoo.expenses.settings', [
            'settings' => $this->settings,
            'isConnected' => $sending->isConnected(),
            'roles' => DB::table('admin_roles')->where('id', '!=', 1)->where('status', 1)->orderBy('name')->pluck('name', 'id'),
            'rules' => ShopExpenseRule::query()->orderBy('country')->orderBy('from_amount')->get(),
            'budgets' => ShopExpenseBudget::query()->orderByDesc('period')->orderBy('country')->orderBy('category')->get(),
            'countries' => $countries,
            'choices' => $this->choices->allStanding(countries: $countries),
            'categories' => $this->choices->categoriesFor(admin: $this->admin()),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $asked = $request->validate(['switches' => ['nullable', 'array'], 'roles' => ['nullable', 'array'], 'roles.*' => ['array'], 'roles.*.*' => ['integer', Rule::exists('admin_roles', 'id')]]);
        $switches = array_fill_keys(array_keys((array) ($asked['switches'] ?? [])), true);

        return $this->attempt(function () use ($switches, $asked): void {
            $this->settings->save(switches: $switches, roles: $asked['roles'] ?? []);
            $this->tell(what: 'settings', facts: ['switches' => implode(',', array_keys($switches)), 'roles' => json_encode($asked['roles'] ?? [])]);
        }, done: 'expense_settings_were_kept');
    }

    public function addRule(Request $request): RedirectResponse
    {
        $typed = $request->validate([
            'country' => ['nullable', Rule::in($this->access->countriesOf(admin: $this->admin()))],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'from_amount' => ['required', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'],
            'role_id' => ['nullable', 'integer', Rule::exists('admin_roles', 'id')],
            'approvers' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        return $this->attempt(function () use ($typed): void {
            $rule = ShopExpenseRule::query()->create(['currency' => filled($typed['currency'] ?? null) ? strtoupper($typed['currency']) : null, 'is_active' => true, 'created_by' => $this->admin()->id] + $typed);
            $this->tell(what: 'rule_added', facts: ['rule' => $rule->id, 'from' => $typed['from_amount']], country: $rule->country);
        }, done: 'expense_rule_was_kept');
    }

    public function dropRule(int $id): RedirectResponse
    {
        $rule = ShopExpenseRule::query()->findOrFail($id);

        return $this->attempt(function () use ($rule): void {
            $rule->delete();
            $this->tell(what: 'rule_dropped', facts: ['rule' => $rule->id, 'from' => $rule->from_amount], country: $rule->country);
        }, done: 'expense_rule_was_dropped');
    }

    public function budget(Request $request): RedirectResponse
    {
        $typed = $request->validate([
            'country' => ['required', Rule::in($this->access->countriesOf(admin: $this->admin()))],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'period' => ['required', 'regex:/^\d{4}(-(0[1-9]|1[0-2]))?$/'],
            'amount' => ['required', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'],
        ]);

        return $this->attempt(function () use ($typed): void {
            $currency = $this->money->currencyOf(country: $typed['country']);
            $amount = $this->money->read(typed: $typed['amount'], currency: $currency);
            $which = array_intersect_key($typed, ['country' => true, 'category' => true, 'period' => true]);
            // Nothing planned is no plan, and not a plan of nothing.
            $amount->isZero()
                ? ShopExpenseBudget::query()->where($which)->delete()
                : ShopExpenseBudget::query()->updateOrCreate($which, ['currency' => $currency, 'amount' => $amount->toStorage(), 'created_by' => $this->admin()->id]);
            $this->tell(what: 'budget', facts: $which + ['amount' => $amount->toStorage()], country: $typed['country']);
        }, done: 'expense_budget_was_kept');
    }

    /** One answer for one company or, where none is named, for each of them. */
    public function choose(Request $request): RedirectResponse
    {
        $countries = $this->access->countriesOf(admin: $this->admin());
        $typed = $request->validate([
            'question' => ['required', Rule::enum(ExpenseQuestion::class)],
            'answer' => ['required', Rule::enum(ExpenseAnswer::class)],
            'country' => ['nullable', Rule::in($countries)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
            'categories' => ['nullable', 'array'],
            'categories.*' => [Rule::in(array_column(ExpenseChoices::MAY_ENTER_GOODS, 'value'))],
            'margin_percent' => ['nullable', 'string', 'max:11', 'regex:/^\d+(\.\d+)?$/'],
        ]);

        return $this->attempt(function () use ($typed, $countries): void {
            DB::transaction(function () use ($typed, $countries): void {
                foreach (filled($typed['country'] ?? null) ? [$typed['country']] : $countries as $country) {
                    $choice = $this->choices->choose(
                        country: $country,
                        question: ExpenseQuestion::from($typed['question']),
                        answer: ExpenseAnswer::from($typed['answer']),
                        reason: $typed['reason'],
                        admin: $this->admin(),
                        facts: array_intersect_key($typed, ['starts_on' => true, 'categories' => true, 'margin_percent' => true]),
                    );
                    $this->tell(what: 'chosen', facts: ['choice' => $choice->id, 'question' => $typed['question'], 'answer' => $typed['answer'], 'reason' => $choice->reason], country: $country);
                }
            });
        }, done: 'expense_choice_was_kept');
    }

    /** @param array<string, mixed> $facts */
    private function tell(string $what, array $facts, ?string $country = null): void
    {
        $this->audit->record(
            action: 'expense.' . $what,
            subject: ['type' => 'shop_expense_settings', 'id' => 0],
            context: $facts,
            country: $country,
            actor: ['type' => 'admin', 'id' => $this->admin()->id, 'name' => $this->admin()->name],
        );
    }
}
