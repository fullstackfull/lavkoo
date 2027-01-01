<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseQuestion;
use App\Enums\Expenses\ShareKind;
use App\Exceptions\ExpenseRefusedException;
use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Http\Requests\Admin\Odoo\ExpenseRequest;
use App\Models\Admin;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ShopExpense;
use App\Models\ShopExpenseCompanyPaper;
use App\Models\Supplier;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseChoices;
use App\Services\Odoo\Expenses\ExpenseDesk;
use App\Services\Odoo\Expenses\ExpenseDivision;
use App\Services\Odoo\Expenses\ExpenseFilters;
use App\Services\Odoo\Expenses\ExpenseImport;
use App\Services\Odoo\Expenses\ExpenseIntoGoods;
use App\Services\Odoo\Expenses\ExpenseMoney;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpenseSeal;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\ExpenseStatement;
use App\Services\Odoo\Expenses\ExpenseSums;
use App\Utils\Helpers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends ExpensePagesController
{
    private const MOST_SUPPLIERS = 1000;
    private const HEADS = [
        'number', 'company', 'state', 'category', 'nature', 'payee', 'document_type', 'document_number', 'issued_on', 'due_on', 'currency', 'net', 'discount', 'tax_recoverable', 'tax_not_recoverable',
        'total', 'paid', 'open', 'rate', 'company_currency', 'company_cost', 'payment_state', 'sending_state', 'posting_state', 'matching_state', 'papers',
    ];

    public function __construct(
        private readonly ExpenseAccess $access,
        private readonly ExpenseMoney $money,
        private readonly ExpenseSettings $settings,
        private readonly ExpenseBook $book,
        private readonly ExpensePapers $papers,
    ) {
    }

    public function index(Request $request, ExpenseDesk $desk, ExpenseApprovals $approvals, ExpenseChoices $choices): View
    {
        $admin = $this->admin();
        $filters = ExpenseFilters::fromRequest(request: $request);
        $expenses = $filters->on(expenses: $this->access->visibleTo(admin: $admin))->withCount('papers')->orderByDesc('issued_on')->orderByDesc('id')
            ->paginate(Helpers::pagination_limit())->withQueryString();

        return view('admin-views.odoo.expenses.index', [
            'filters' => $filters,
            'categories' => $choices->categoriesFor(admin: $admin),
            'expenses' => $expenses,
            'counts' => $desk->counts(admin: $admin, filters: $filters),
            'stage' => $desk->stage(admin: $admin, country: $filters->country),
            'mayDecide' => $expenses->getCollection()->filter(fn (ShopExpense $expense): bool => $approvals->mayDecide(expense: $expense, admin: $admin))->modelKeys(),
            'countries' => $this->access->countriesOf(admin: $admin),
            'seesAll' => $this->access->seesAll(admin: $admin),
            'mayExport' => $this->access->may(admin: $admin, ability: ExpenseAbility::Export),
            'maySettle' => $this->access->may(admin: $admin, ability: ExpenseAbility::Settle),
            'hasContracts' => $this->settings->isOn(switch: ExpenseSettings::CONTRACTS),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin-views.odoo.expenses.' . ($request->routeIs('*.quick') ? 'quick' : 'form'), $this->choices() + ['expense' => null]);
    }

    public function store(ExpenseRequest $request, ExpenseApprovals $approvals): RedirectResponse
    {
        return $this->attempt(function () use ($request, $approvals): RedirectResponse {
            $expense = DB::transaction(function () use ($request): ShopExpense {
                $expense = $this->book->write(typed: $request->typed(), admin: $this->admin());
                foreach ($request->papers() as $paper) {
                    $this->papers->keep(expense: $expense, file: $paper, kind: $request->input('paper_kind', 'bill'), admin: $this->admin());
                }

                return $expense;
            });
            if ($request->boolean('submit')) {
                $this->submitIfItMay(expense: $expense, approvals: $approvals);
            }

            return redirect()->route('admin.odoo.expenses.show', $expense->id);
        }, done: 'expense_was_written_down');
    }

    public function show(int $id, ExpenseApprovals $approvals, ExpenseSending $sending, ExpenseDivision $division, ExpenseSums $sums, ExpenseIntoGoods $goods, ExpenseChoices $choices): View
    {
        $admin = $this->admin();
        $expense = $this->access->find(admin: $admin, id: $id)->load(['lines', 'shares', 'papers', 'payments', 'decisions', 'moments', 'evidence', 'supplier', 'employee']);
        $may = static fn (ExpenseAbility $ability): bool => app(ExpenseAccess::class)->mayIn(admin: $admin, ability: $ability, country: $expense->country);

        $parts = $goods->partsOf(expense: $expense);
        $mayEnterGoods = $may(ExpenseAbility::Send) && $goods->mayEnter(expense: $expense);

        return view('admin-views.odoo.expenses.show', [
            'expense' => $expense,
            'seal' => ExpenseSeal::of(expense: $expense),
            'like' => $expense->like_expense_id === null ? null : $this->access->visibleTo(admin: $admin)->find($expense->like_expense_id),
            'main' => $expense->evidence_of_id === null ? null : $this->access->visibleTo(admin: $admin)->find($expense->evidence_of_id),
            'undivided' => $division->undivided(expense: $expense),
            'stillAsked' => $approvals->stillAsked(expense: $expense),
            'roles' => $this->roleNames(),
            'names' => Admin::query()->whereIn('id', $expense->moments->pluck('admin_id')->filter()->unique())->pluck('name', 'id'),
            'mayDecide' => $approvals->mayDecide(expense: $expense, admin: $admin),
            'mayChange' => $may(ExpenseAbility::Enter) && ($this->access->seesAll(admin: $admin) || $expense->created_by === $admin->id)
                && $expense->state->isOpenToChange() && !$expense->sending_state->mayStandInOdoo() && $expense->evidence_of_id === null,
            'mayPay' => $may(ExpenseAbility::Pay),
            'mayExport' => $may(ExpenseAbility::Export),
            'maySend' => $may(ExpenseAbility::Send) && $sending->isPossible(),
            'mayPost' => $may(ExpenseAbility::Post) && $sending->isPossible(),
            'mayHandOn' => $may(ExpenseAbility::Send),
            'goodsParts' => $parts,
            'orderOfTheParts' => $parts->isEmpty() ? null : PurchaseOrder::query()->whereKey($parts[0]->purchase_order_id)->value('reference'),
            'productsOfTheParts' => $parts->isEmpty() ? collect() : Product::query()->whereKey($parts->pluck('product_id'))->pluck('name', 'id'),
            'orders' => $mayEnterGoods ? $goods->orders() : null,
            'reckoned' => ShopExpenseCompanyPaper::query()->where('expense_id', $expense->id)->get()->keyBy('share_id'),
            'reckonBy' => $may(ExpenseAbility::Send) ? $choices->open(country: $expense->country, question: ExpenseQuestion::BetweenCompanies, day: $expense->issued_on->toDateString())?->id : null,
            'heldBecause' => $expense->sending_reason === null ? null : strtr(translate($expense->sending_reason), (array) ($expense->moments->where('what', 'held_back')->last()?->facts['named'] ?? [])),
            'seesAll' => $this->access->seesAll(admin: $admin),
            'countries' => $this->access->countriesOf(admin: $admin),
            'overBudget' => $this->access->seesAll(admin: $admin) ? $sums->takesItOver(expense: $expense) : null,
        ]);
    }

    public function edit(int $id): View
    {
        $expense = $this->access->find(admin: $this->admin(), id: $id)->load(['lines', 'shares', 'papers']);

        return view('admin-views.odoo.expenses.form', $this->choices() + ['expense' => $expense]);
    }

    public function update(ExpenseRequest $request, int $id): RedirectResponse
    {
        $expense = $this->access->find(admin: $this->admin(), id: $id);
        $version = (int) $request->input('version');

        return $this->attempt(function () use ($request, $expense, $version): RedirectResponse {
            DB::transaction(function () use ($request, $expense, $version): void {
                $changed = $this->book->change(expense: $expense, typed: $request->typed(), admin: $this->admin(), version: $version);
                foreach ($request->papers() as $paper) {
                    $this->papers->keep(expense: $changed, file: $paper, kind: $request->input('paper_kind', 'bill'), admin: $this->admin());
                }
            });

            return redirect()->route('admin.odoo.expenses.show', $expense->id);
        }, done: 'expense_was_changed');
    }

    public function export(Request $request, CsvDownload $download): StreamedResponse
    {
        $this->mustBeAbleTo(ability: ExpenseAbility::Export);
        $expenses = ExpenseFilters::fromRequest(request: $request)->on(expenses: $this->access->visibleTo(admin: $this->admin()))->withCount('papers')->orderBy('id');
        $decimals = fn (ShopExpense $expense, mixed $amount): string => $amount === null ? '' : bcadd((string) $amount, '0', $this->money->decimalsOf(currency: $expense->currency));

        return $download->stream(filename: 'expenses-' . now()->format('Ymd-Hi') . '.csv', headings: self::HEADS, rows: $expenses->lazy()->map(fn (ShopExpense $expense): array => [
            $expense->name(), $expense->country, $expense->state->value, $expense->category->value, $expense->nature->value, $expense->party_name, $expense->document_type->value, $expense->document_number,
            $expense->issued_on->toDateString(), $expense->due_on?->toDateString(), $expense->currency, $decimals($expense, $expense->net), $decimals($expense, $expense->discount),
            $decimals($expense, $expense->tax_recoverable), $decimals($expense, $expense->tax_not_recoverable), $decimals($expense, $expense->total), $decimals($expense, $expense->paid()->toStorage()),
            $decimals($expense, $expense->open_amount), $expense->rate, $expense->company_currency, $expense->company_cost === null ? '' : bcadd($expense->company_cost, '0', $this->money->decimalsOf(currency: $expense->company_currency)),
            $expense->payment_state->value, $expense->sending_state->value, $expense->posting_state->value, $expense->matching_state->value, $expense->papers_count,
        ]));
    }

    /** Every bill and payment of the same payee in the same company, with what stayed open after each. */
    public function statement(int $id, ExpenseStatement $statement, CsvDownload $download): StreamedResponse
    {
        $expense = $this->access->find(admin: $this->admin(), id: $id);
        abort_unless($this->access->mayIn(admin: $this->admin(), ability: ExpenseAbility::Export, country: $expense->country), 403);

        return $download->stream(filename: 'statement-' . $expense->name() . '-' . now()->format('Ymd') . '.csv', headings: ExpenseStatement::HEADS, rows: $statement->of(expense: $expense, visible: $this->access->visibleTo(admin: $this->admin())));
    }

    public function import(Request $request, ExpenseImport $import): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimetypes:text/plain,text/csv,application/csv']]);

        try {
            $read = $import->read(path: $request->file('file')->getRealPath(), admin: $this->admin());
        } catch (ExpenseRefusedException $refused) {
            SafeToast::error(translate('expense_nothing_was_changed'), $refused->said());

            return back();
        }

        return redirect()->route('admin.odoo.expenses.index')->with('expenses_read', $read);
    }

    /** The empty file somebody fills in: the names of the columns and nothing else. */
    public function template(CsvDownload $download): StreamedResponse
    {
        return $download->stream(filename: 'expenses.csv', headings: ExpenseImport::COLUMNS, rows: []);
    }

    /** Written down it is in any case; whether it can go on by itself is another question, and what stops it is said on its page. */
    private function submitIfItMay(ShopExpense $expense, ExpenseApprovals $approvals): void
    {
        try {
            $approvals->submit(expense: $expense, admin: $this->admin());
        } catch (ExpenseRefusedException $refused) {
            SafeToast::warning(translate('expense_was_kept_as_a_draft'), $refused->said());
        }
    }

    /** @return array<string, mixed> what the two forms offer */
    private function choices(): array
    {
        $admin = $this->admin();
        $countries = $this->access->countriesOf(admin: $admin);
        $currencies = array_combine($countries, array_map($this->money->currencyOf(...), $countries));

        return [
            'countries' => $countries,
            'currencies' => $currencies,
            'decimals' => collect($currencies)->unique()->mapWithKeys(fn (string $code): array => [$code => $this->money->decimalsOf(currency: $code)])->all(),
            'suppliers' => Supplier::query()->ownedBy(null)->where('status', Supplier::STATUS_ACTIVE)->orderBy('name')->limit(self::MOST_SUPPLIERS)->pluck('name', 'id'),
            // Somebody who sees only their own expenses can only say that they paid themselves.
            'employees' => $this->access->seesAll(admin: $admin) ? Admin::query()->orderBy('name')->pluck('name', 'id') : collect([$admin->id => $admin->name]),
            'companies' => ExpenseAccess::companies(),
            'shareKinds' => ShareKind::cases(),
            'categories' => app(ExpenseChoices::class)->categoriesFor(admin: $admin),
        ];
    }

    /** @return array<int, string> */
    private function roleNames(): array
    {
        return DB::table('admin_roles')->pluck('name', 'id')->all();
    }
}
