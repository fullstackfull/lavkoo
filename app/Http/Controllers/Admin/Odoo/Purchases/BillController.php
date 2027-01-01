<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Http\Controllers\Admin\OperationalCosts\RefusalInWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Odoo\Purchases\SupplierBillRequest;
use App\Models\OperationalCostInvoice;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\PaperOfABill;
use App\Services\DirectSupply\SheetOfABill;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\SupplyWords;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\OperationalCosts\Exceptions\InvalidContractChange;
use App\Services\OperationalCosts\Invoices\InvoiceResult;
use App\Services\OperationalCosts\Invoices\InvoiceService;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The bills and credit notes of the suppliers who send goods to our customers: received, divided over the lines they are for, and approved. */
class BillController extends Controller
{
    use SaysWhyNot;

    private const PAGE_SIZE = 25;

    private const BLANK_LINES = 3;

    private const LINES_TO_CHOOSE_FROM = 200;

    private const STATUSES = [OperationalCostInvoice::STATUS_DRAFT, OperationalCostInvoice::STATUS_UNDER_REVIEW, OperationalCostInvoice::STATUS_APPROVED, OperationalCostInvoice::STATUS_VOID];

    public function __construct(
        private readonly SupplierBills $bills,
        private readonly SupplierAccounts $accounts,
        private readonly SheetOfABill $sheet,
        private readonly PaperOfABill $paper,
        private readonly InvoiceService $invoices,
        private readonly DirectSupplyRepository $supply,
    ) {
    }

    public function index(Request $request): View
    {
        $status = in_array($request->input('status'), self::STATUSES, true) ? $request->input('status') : null;
        $supplierId = $request->integer('supplier_id') ?: null;

        return view('admin-views.odoo.purchases.bills', [
            'bills' => $this->supply->bills(status: $status, supplierId: $supplierId, perPage: self::PAGE_SIZE),
            'status' => $status,
            'statuses' => self::STATUSES,
            'supplierId' => $supplierId,
            'suppliers' => $this->supply->suppliers(),
        ]);
    }

    public function create(): View
    {
        return view('admin-views.odoo.purchases.bill-create', [
            'suppliers' => $this->supply->suppliers(),
            'companies' => $this->supply->companies(),
            'taxStates' => SupplierBills::TAX_STATES,
            'blankLines' => self::BLANK_LINES,
        ]);
    }

    public function store(SupplierBillRequest $request): RedirectResponse
    {
        $items = [...$request->typedLines(), ...$this->linesOf($request->sheetText())];
        if ($items === []) {
            throw ValidationException::withMessages(['items' => translate('supply_refused_bill_has_no_line')]);
        }
        $kept = $request->hasFile('paper') ? $this->paper->keep(file: $request->file('paper')) : [];
        try {
            $result = $this->bills->receive(data: $kept + $request->validated(), items: $items, adminId: $this->adminId(), source: $request->sheetText() === '' ? 'manual' : 'file');
        } catch (SupplyRefusal | InvalidContractChange $refusal) {
            $this->paper->throwAway(path: $kept['file_path'] ?? null);

            return back()->withInput()->withErrors(['refused' => $refusal instanceof SupplyRefusal ? $refusal->said() : RefusalInWords::of($refusal)]);
        }
        if ($result->result === InvoiceResult::DUPLICATE) {
            $this->paper->throwAway(path: $kept['file_path'] ?? null);
            SafeToast::warning(translate('invoice_already_exists_nothing_was_saved'));

            return redirect()->route('admin.odoo.purchases.bills.show', $result->invoice->id);
        }
        $divided = $this->bills->divideByReference(invoice: $result->invoice, adminId: $this->adminId());
        SafeToast::success(translate('bill_was_kept'), $divided === 0 ? null : translate('lines_tied_by_their_number') . ' ' . $divided);

        return redirect()->route('admin.odoo.purchases.bills.show', $result->invoice->id);
    }

    public function show(int $bill): View
    {
        $held = $this->supply->bill(invoiceId: $bill);
        $invoice = $held->invoice;

        return view('admin-views.odoo.purchases.bill', [
            'bill' => $held,
            'invoice' => $invoice,
            'shares' => $this->supply->sharesOf(bill: $held),
            'lines' => $this->supply->linesABillMayBeFor(bill: $held, limit: self::LINES_TO_CHOOSE_FROM),
            'left' => $invoice->items->mapWithKeys(fn ($item): array => [$item->id => $this->bills->notDivided(item: $item)]),
            'unpaid' => $held->kind === SupplierBills::BILL && $invoice->status === OperationalCostInvoice::STATUS_APPROVED ? $this->accounts->unpaid(invoice: $invoice) : null,
            'taxStates' => SupplierBills::TAX_STATES,
            'hasTax' => $invoice->tax_total !== null && !Money::of($invoice->tax_total)->isZero(),
            'mayChange' => in_array($invoice->status, [OperationalCostInvoice::STATUS_DRAFT, OperationalCostInvoice::STATUS_UNDER_REVIEW], true),
            'company' => $this->supply->companies()[$held->legal_entity_id] ?? null,
        ]);
    }

    public function paper(int $bill): StreamedResponse
    {
        $held = $this->supply->bill(invoiceId: $bill);

        return $this->paper->handOut(invoice: $held->invoice, name: $held->file_name);
    }

    public function divide(Request $request, int $bill, int $item): RedirectResponse
    {
        $asked = $request->validate(['line_id' => ['required', 'integer'], 'quantity' => DecimalRules::amount(), 'amount' => DecimalRules::amount(), 'tax_amount' => DecimalRules::amount()]);

        return $this->done(fn () => $this->bills->divide(item: $this->supply->bill(invoiceId: $bill)->invoice->items->findOrFail($item), parts: [$asked], adminId: $this->adminId()), translate('bill_line_was_divided'));
    }

    public function divideByCost(Request $request, int $bill, int $item): RedirectResponse
    {
        $lines = $request->validate(['line_ids' => ['required', 'array', 'min:1', 'max:200'], 'line_ids.*' => ['integer', 'distinct']])['line_ids'];

        return $this->done(fn () => $this->bills->divideByCost(item: $this->supply->bill(invoiceId: $bill)->invoice->items->findOrFail($item), lineIds: $lines, adminId: $this->adminId()), translate('bill_line_was_divided'));
    }

    public function tax(Request $request, int $bill): RedirectResponse
    {
        $state = $request->validate(['tax_state' => ['required', Rule::in(SupplierBills::TAX_STATES)]])['tax_state'];

        return $this->done(fn () => $this->bills->decideTax(bill: $this->supply->bill(invoiceId: $bill), taxState: $state, adminId: $this->adminId()), translate('tax_was_decided'));
    }

    public function approve(int $bill): RedirectResponse
    {
        return $this->done(fn () => $this->bills->approve(invoice: $this->supply->bill(invoiceId: $bill)->invoice, adminId: $this->adminId()), translate('bill_was_approved'));
    }

    public function void(Request $request, int $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        return $this->done(fn () => $this->invoices->void(invoice: $this->supply->bill(invoiceId: $bill)->invoice, adminId: $this->adminId(), reason: $reason), translate('invoice_voided'));
    }

    /** @return list<array<string, string|null>> */
    private function linesOf(string $text): array
    {
        $read = $this->sheet->read(text: $text);
        if ($read['errors'] !== []) {
            throw ValidationException::withMessages(['paper' => array_map(static fn (array $error): string => translate('line') . ' ' . $error['line'] . ': ' . SupplyWords::of('bill_sheet_' . $error['code']), array_slice($read['errors'], 0, 20))]);
        }

        return $read['items'];
    }
}
