<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Http\Requests\Admin\Odoo\ExpenseContractRequest;
use App\Models\ShopExpense;
use App\Models\ShopExpenseContract;
use App\Models\Supplier;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseContracts;
use App\Services\Odoo\Expenses\ExpenseMoney;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExpenseContractController extends ExpensePagesController
{
    public function __construct(private readonly ExpenseAccess $access, private readonly ExpenseContracts $contracts, private readonly ExpenseMoney $money)
    {
    }

    public function index(): View
    {
        $this->mustBeAbleTo(ability: ExpenseAbility::ReadAll);
        $countries = $this->access->countriesOf(admin: $this->admin());
        $contracts = ShopExpenseContract::query()->whereIn('country', $countries)->orderByDesc('is_active')->orderBy('name')->get();

        return view('admin-views.odoo.expenses.contracts', [
            'contracts' => $contracts,
            'next' => $contracts->mapWithKeys(fn (ShopExpenseContract $contract): array => [$contract->id => $contract->is_active ? ($this->contracts->nextOf(contract: $contract)[0] ?? null) : null]),
            'drafts' => ShopExpense::query()->whereIn('contract_id', $contracts->modelKeys())->selectRaw('contract_id, COUNT(*) AS many')->groupBy('contract_id')->pluck('many', 'contract_id'),
            'countries' => $countries,
            'currencies' => array_combine($countries, array_map($this->money->currencyOf(...), $countries)),
            'suppliers' => Supplier::query()->ownedBy(null)->where('status', Supplier::STATUS_ACTIVE)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(ExpenseContractRequest $request): RedirectResponse
    {
        $this->mustBeAbleTo(ability: ExpenseAbility::ReadAll);

        return $this->attempt(function () use ($request): void {
            $this->contracts->write(typed: $request->validated(), admin: $this->admin());
        }, done: 'expense_contract_was_kept');
    }

    public function turn(int $id): RedirectResponse
    {
        $this->mustBeAbleTo(ability: ExpenseAbility::ReadAll);
        $contract = ShopExpenseContract::query()->whereIn('country', $this->access->countriesOf(admin: $this->admin()))->findOrFail($id);
        $contract->forceFill(['is_active' => !$contract->is_active])->save();

        return back();
    }
}
