<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Http\Controllers\Controller;
use App\Models\SupplierClaim;
use App\Models\SupplierMoney;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What stands between us and each supplier: what we owe, what they hold of ours, and what they owe back. The page records what was paid; it never pays. */
class SupplierAccountController extends Controller
{
    use SaysWhyNot;

    private const ROWS = 100;

    public function __construct(
        private readonly SupplierAccounts $accounts,
        private readonly SupplierClaims $claims,
        private readonly DirectSupplyRepository $supply,
    ) {
    }

    public function index(): View
    {
        $withAnAccount = $this->supply->suppliersWithAnAccount();

        return view('admin-views.odoo.purchases.accounts', [
            'accounts' => $this->supply->suppliers()->whereIn('id', $withAnAccount)->map(fn ($supplier): array => ['supplier' => $supplier, 'balances' => $this->accounts->balances(supplierId: $supplier->id)])->values(),
            'suppliers' => $this->supply->suppliers(),
            'companies' => $this->supply->companies(),
        ]);
    }

    public function show(int $supplier): View
    {
        $held = $this->supply->supplier(supplierId: $supplier);
        $money = $this->supply->moneyOf(supplierId: $held->id, limit: self::ROWS);
        $bills = $this->supply->approvedBillsOf(supplierId: $held->id, limit: self::ROWS);
        $claims = $this->supply->openClaimsOf(supplierId: $held->id);

        return view('admin-views.odoo.purchases.account', [
            'supplier' => $held,
            'balances' => $this->accounts->balances(supplierId: $held->id),
            'companies' => $this->supply->companies(),
            'money' => $money,
            'leftOf' => $money->mapWithKeys(fn (SupplierMoney $given): array => [$given->id => $this->accounts->leftOf(money: $given)]),
            'unpaid' => $bills->mapWithKeys(fn ($bill): array => [$bill->invoice_id => ['bill' => $bill, 'amount' => $this->accounts->unpaid(invoice: $bill->invoice)]])->reject(static fn (array $row): bool => !$row['amount']->isPositive()),
            'claims' => $claims,
            'leftOfClaim' => $claims->mapWithKeys(fn (SupplierClaim $claim): array => [$claim->id => $this->claims->left(claim: $claim)]),
            'kinds' => SupplierAccounts::KINDS,
        ]);
    }

    public function money(Request $request, int $supplier): RedirectResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(SupplierAccounts::KINDS)], 'amount' => DecimalRules::positiveAmount(), 'currency' => ['required', 'regex:/^[A-Za-z]{3}\z/'], 'happened_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'max:120'], 'legal_entity_id' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')], 'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->done(fn () => $this->accounts->moneyGiven(supplier: $this->supply->supplier(supplierId: $supplier), companyId: isset($asked['legal_entity_id']) ? (int) $asked['legal_entity_id'] : null, kind: $asked['kind'], amount: $asked['amount'], currency: strtoupper($asked['currency']), happenedOn: $asked['happened_on'], reference: $asked['reference'], adminId: $this->adminId(), note: $asked['note'] ?? null), translate('money_was_recorded'));
    }

    public function use(Request $request, int $supplier, int $money): RedirectResponse
    {
        $asked = $request->validate(['invoice_id' => ['required', 'integer'], 'amount' => DecimalRules::positiveAmount(), 'used_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:120']]);

        return $this->done(fn () => $this->accounts->use(money: SupplierMoney::query()->where('supplier_id', $supplier)->findOrFail($money), invoice: $this->supply->bill(invoiceId: (int) $asked['invoice_id'])->invoice, amount: $asked['amount'], usedOn: $asked['used_on'], reference: $asked['reference'], adminId: $this->adminId()), translate('money_was_used'));
    }

    public function giveUp(Request $request, int $supplier, int $claim): RedirectResponse
    {
        $why = $request->validate(['why' => ['required', 'string', 'max:500']])['why'];

        return $this->done(fn () => $this->claims->giveUp(claim: SupplierClaim::query()->where('supplier_id', $supplier)->findOrFail($claim), why: $why, adminId: $this->adminId()), translate('claim_was_given_up'));
    }
}
