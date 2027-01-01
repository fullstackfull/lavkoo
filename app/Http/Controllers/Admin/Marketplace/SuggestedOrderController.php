<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Marketplace\Buying\BuyingDesk;
use App\Services\Marketplace\Buying\BuyingRule;
use App\Services\Marketplace\Buying\CountsThePaces;
use App\Services\Marketplace\Buying\DraftsForSuppliers;
use App\Services\Marketplace\Buying\PurchaseTerms;
use App\Services\Marketplace\Buying\SheetOfWhatToOrder;
use App\Services\Documents\SheetFacts;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** What to order from the suppliers: the shop says how much and why, a person changes it and writes the drafts. Nothing leaves the house from here. */
class SuggestedOrderController extends BaseController
{
    public function __construct(private readonly BuyingRule $rule, private readonly BuyingDesk $desk)
    {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $this->onlyWhileItIsOn();

        return view('admin-views.marketplace.suggested-orders', [
            ...$this->desk->page(asked: $this->desk->asked(), page: max(1, $request->integer('page')), address: route('admin.marketplace.purchase-orders.suggested')),
            'countries' => $this->desk->countries(),
            'warehouses' => $this->desk->warehouses(),
        ]);
    }

    public function export(Request $request, SheetOfWhatToOrder $sheet): BinaryFileResponse
    {
        $this->onlyWhileItIsOn();
        $asked = $this->desk->asked();

        return Excel::download($sheet->of(
            title: translate('what_to_order'),
            facts: [
                translate('supplier') => SheetFacts::chosen(choice: $asked['supplier'] === null ? null : Supplier::ownedBy(null)->find($asked['supplier'])),
                translate('country') => SheetFacts::chosen(choice: $this->desk->countries()[$asked['country']] ?? null),
                translate('warehouse') => SheetFacts::chosen(choice: $this->desk->warehouses()[$asked['warehouse']] ?? null),
                translate('days_to_cover') => (string) $this->rule->coverDays(),
            ],
            lines: $this->desk->lines(asked: $asked),
            withSuppliers: true,
        ), 'what-to-order.xlsx');
    }

    public function count(CountsThePaces $paces): RedirectResponse
    {
        $this->onlyWhileItIsOn();
        $paces->count();
        $this->desk->forgetHowMany();
        ToastMagic::success(translate('it_is_counted'));

        return back();
    }

    public function draft(Request $request, DraftsForSuppliers $drafts): RedirectResponse
    {
        $this->onlyWhileItIsOn();
        $chosen = array_values(array_filter((array) $request->input('lines'), static fn (mixed $line): bool => is_array($line) && !empty($line['take'])));
        if ($chosen === []) {
            ToastMagic::error(translate('tick_what_you_want_to_order_first'));

            return back()->withInput();
        }

        $validated = Validator::make(['lines' => $chosen], [
            'lines.*.product_id' => 'required|integer',
            'lines.*.variant' => 'nullable|string|max:191',
            'lines.*.quantity' => 'required|integer|min:1|max:1000000',
            'lines.*.supplier_id' => 'required|integer',
            'lines.*.cost' => 'nullable|numeric|min:0',
            'lines.*.money' => 'nullable|string|max:10',
            'lines.*.held' => 'required|integer|min:0',
        ], [
            'lines.*.supplier_id.required' => translate('choose_a_supplier_for_each_line_you_ticked'),
            'lines.*.quantity.*' => translate('write_how_many_pieces_in_each_line_you_ticked'),
        ])->validate();

        $written = $drafts->write(lines: array_map(static fn (array $line): array => [
            'product_id' => (int) $line['product_id'],
            'variant' => (string) ($line['variant'] ?? ''),
            'quantity' => (int) $line['quantity'],
            'supplier_id' => (int) $line['supplier_id'],
            'cost' => isset($line['cost']) ? (float) $line['cost'] : null,
            'money' => $line['money'] ?? null,
            'held' => (int) $line['held'],
        ], $validated['lines']), by: auth('admin')->id());
        $this->desk->forgetHowMany();

        if ($written['left_out'] > 0) {
            ToastMagic::warning(translate('some_lines_were_left_out_because_somebody_ordered_them_meanwhile') . ': ' . $written['left_out']);
        }
        if ($written['orders']->isEmpty()) {
            return back();
        }
        ToastMagic::success(translate('drafts_written') . ': ' . $written['orders']->map(static fn (PurchaseOrder $order): string => $order->reference)->implode('، '));

        return $written['orders']->count() === 1
            ? redirect()->route('admin.marketplace.purchase-orders.show', $written['orders']->first()->id)
            : redirect()->route('admin.marketplace.purchase-orders.index', ['status' => PurchaseOrder::STATUS_DRAFT]);
    }

    public function saveTerms(Request $request, PurchaseTerms $terms): RedirectResponse
    {
        $this->onlyWhileItIsOn();
        $said = $request->validate([
            'product_id' => 'required|integer',
            'supplier_id' => 'required|integer',
            'smallest_order' => 'nullable|integer|min:1|max:1000000',
            'carton_of' => 'nullable|integer|min:1|max:100000',
        ]);

        $isKept = $terms->save(
            productId: (int) $said['product_id'],
            supplierId: (int) $said['supplier_id'],
            smallestOrder: isset($said['smallest_order']) ? (int) $said['smallest_order'] : null,
            cartonOf: isset($said['carton_of']) ? (int) $said['carton_of'] : null,
            isUsual: $request->boolean('is_usual'),
        );
        $isKept ? ToastMagic::success(translate('saved')) : ToastMagic::error(translate('product_not_found'));

        return back();
    }

    private function onlyWhileItIsOn(): void
    {
        abort_unless($this->rule->isOn(), 404);
    }
}
