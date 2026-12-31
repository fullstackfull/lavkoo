<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\Currency;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Scopes\StaffCountryProductRowScope;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Catalog\LeastMargin;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Marketplace\GoodsOnTheirWay;
use App\Services\Marketplace\PurchaseOrderService;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Admin purchase orders and receiving (Phase 3, Stage C). The controller carries requests in;
 * PurchaseOrderService owns the state machine, the stock-in and the audit lines.
 */
class PurchaseOrderController extends BaseController
{
    public function __construct(private readonly PurchaseOrderService $service, private readonly GoodsOnTheirWay $onTheirWay, private readonly StaffCountryScope $staffScope)
    {
        // Slice 5 of the staff country scopes (GCC-14c): these four screens MOVE stock, so a restricted employee reaches only the
        // products of their own countries on them -- the lists and the balances, and every write that names a product, a batch or a
        // purchase order. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $orders = collect();
        $paginator = null;

        if (Schema::hasTable('purchase_orders')) {
            $query = PurchaseOrder::ownedBy(null)->with(['supplier', 'items'])->orderByDesc('id');
            if ($this->staffScope->restricts()) {
                $this->onlyThoseTheEmployeeMayOpen($query);
            }
            if ($status = $request?->input('status')) {
                $query->where('status', $status);
            }
            $paginator = $query->paginate(20)->withQueryString();
            $orders = collect($paginator->items());
        }

        $arrivals = $this->onTheirWay->arrivals();

        return view('admin-views.marketplace.purchase-orders', [
            'arrivals' => $arrivals,
            'goods' => GoodsByNumber::of(productIds: $arrivals->pluck('products')->flatten()),
            'orders' => $orders,
            'paginator' => $paginator,
            'status' => $request?->input('status'),
        ]);
    }

    /** The orders `show()` opens for an employee of some countries: at least one line, and every line about a product of theirs. */
    private function onlyThoseTheEmployeeMayOpen(Builder $orders): void
    {
        $orders->whereHas('items')->whereDoesntHave('items', static fn (Builder $lines) => $lines
            ->withoutGlobalScope(StaffCountryProductRowScope::class)
            ->whereNotIn('purchase_order_items.id', PurchaseOrderItem::query()->select('purchase_order_items.id')));
    }

    public function create(Request|null $request, ?string $type = null): View
    {
        $suppliers = Schema::hasTable('suppliers')
            ? Supplier::ownedBy(null)->where('status', 'active')->orderBy('name')->get()
            : collect();

        $asked = $this->linesSentBack();

        return view('admin-views.marketplace.purchase-order-create', [
            'suppliers' => $suppliers,
            'currencies' => Schema::hasTable('currencies') ? Currency::where('status', 1)->orderBy('code')->get(['code', 'name']) : collect(),
            'lines' => $asked,
            'goods' => GoodsByNumber::of(productIds: array_filter(array_column($asked, 'product_id'), 'is_numeric')),
        ]);
    }

    /** @return list<array<string, mixed>> the lines of an order that came back with a mistake, or one empty line */
    private function linesSentBack(): array
    {
        $lines = array_values(array_filter((array) old('items'), 'is_array'));

        return $lines === [] ? [[]] : $lines;
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => 'required|integer|exists:suppliers,id',
            'currency' => 'nullable|string|max:10',
            'expected_at' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.sku' => 'nullable|string|max:120',
            'items.*.qty_ordered' => 'required|integer|min:1',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        // A line needs to point at something — a catalogue product or at least a description.
        $items = array_values(array_filter($validated['items'], fn ($i) => !empty($i['product_id']) || !empty($i['description'])));
        if ($items === []) {
            ToastMagic::error(translate('add_at_least_one_line_with_a_product_or_description'));
            return back()->withInput();
        }

        $po = $this->service->create(
            supplierId: $validated['supplier_id'],
            sellerId: null,
            attributes: ['currency' => $validated['currency'] ?? null, 'expected_at' => $validated['expected_at'] ?? null, 'notes' => $validated['notes'] ?? null],
            items: $items,
            createdBy: auth('admin')->id(),
        );

        ToastMagic::success(translate('purchase_order_created'));

        return redirect()->route('admin.marketplace.purchase-orders.show', $po->id);
    }

    public function show(int $id): View
    {
        $order = PurchaseOrder::ownedBy(null)->with(['supplier', 'items'])->findOrFail($id);

        $follows = app(BatchesFollowTheStock::class)->isOn();

        return view('admin-views.marketplace.purchase-order-show', [
            'order' => $order,
            'goods' => GoodsByNumber::of(productIds: $order->items->pluck('product_id')),
            'follows' => $follows,
            'warehouses' => $follows ? Warehouse::ownedBy(null)->where('status', Warehouse::STATUS_ACTIVE)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function place(int $id): RedirectResponse
    {
        $order = PurchaseOrder::ownedBy(null)->findOrFail($id);
        $result = $this->service->place($order);

        $result['ok'] ? ToastMagic::success(translate('purchase_order_placed')) : ToastMagic::error(translate($result['reason']));

        return back();
    }

    public function receive(Request $request, int $id): RedirectResponse
    {
        $order = PurchaseOrder::ownedBy(null)->findOrFail($id);

        if ($request->boolean('receive_all')) {
            $result = $this->service->receiveAll($order, auth('admin')->id());
            match (true) {
                !$result['ok'] => ToastMagic::error(translate($result['reason'])),
                $result['waiting'] > 0 => ToastMagic::warning(translate('some_lines_wait_until_you_say_which_kind_came')),
                default => ToastMagic::success(translate('all_items_received')),
            };
            $this->warnOfThinMargins(productIds: $order->items->pluck('product_id')->filter()->all());

            return back();
        }

        $validated = $request->validate([
            'item_id' => 'required|integer',
            'qty' => 'required|integer|min:1',
            'variant' => 'nullable|string|max:191',
            'batch_number' => 'nullable|string|max:120',
            'expiry_date' => 'nullable|date',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
        ]);

        $item = PurchaseOrderItem::where(['id' => $validated['item_id'], 'purchase_order_id' => $order->id])->first();
        if (!$item) {
            ToastMagic::error(translate('line_not_found'));
            return back();
        }

        $result = $this->service->receiveItem($item, $validated['qty'], auth('admin')->id(), $validated['variant'] ?? null, [
            'number' => $validated['batch_number'] ?? null, 'expiry' => $validated['expiry_date'] ?? null, 'warehouse' => $validated['warehouse_id'] ?? null,
        ]);
        $result['ok'] ? ToastMagic::success(translate('items_received')) : ToastMagic::error(translate($result['reason']));
        $this->warnOfThinMargins(productIds: array_filter([$item->product_id]));

        return back();
    }

    /** @param array<int, int> $productIds goods whose cost a delivery may have moved */
    private function warnOfThinMargins(array $productIds): void
    {
        $warning = app(LeastMargin::class)->warningAbout(productIds: array_values($productIds));
        if ($warning !== null) {
            ToastMagic::warning($warning);
        }
    }

    public function cancel(int $id): RedirectResponse
    {
        $order = PurchaseOrder::ownedBy(null)->findOrFail($id);
        $result = $this->service->cancel($order);

        $result['ok'] ? ToastMagic::success(translate('purchase_order_canceled')) : ToastMagic::error(translate($result['reason']));

        return back();
    }
}
