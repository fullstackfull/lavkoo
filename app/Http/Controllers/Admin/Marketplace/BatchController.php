<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Services\Marketplace\BatchService;
use App\Services\Marketplace\BatchShelves;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\OrdersOfABatch;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\OperationsPolicy;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Admin batch & expiry management (Phase 3, Stage C). Record batches, see what is expiring, and write
 * off expired stock — the write-off going through the inventory adjustment path in BatchService.
 */
class BatchController extends BaseController
{
    public function __construct(
        private readonly BatchService $batches,
        private readonly OperationsPolicy $policy,
        private readonly BatchesFollowTheStock $follow,
    ) {
        // Slice 5 of the staff country scopes (GCC-14c): these four screens MOVE stock, so a restricted employee reaches only the
        // products of their own countries on them -- the lists and the balances, and every write that names a product, a batch or a
        // purchase order. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $filter = $request?->input('filter', 'all');
        $productId = $request?->input('product_id') ? (int) $request->input('product_id') : null;

        // One horizon for the counter, the filter and the shelf: the filter kept its own thirty days when the marketplace had chosen another number.
        $horizon = $this->policy->batchExpiryDays();
        $batches = collect();
        $paginator = null;
        $expiringCount = 0;
        $expiredCount = 0;

        if (Schema::hasTable('product_batches')) {
            $expiringCount = $this->batches->expiringSoon()->count();
            $expiredCount = $this->batches->expired()->count();

            $query = ProductBatch::query()->orderByRaw('quantity > 0 desc')->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderByDesc('id');
            if ($productId) {
                $query->where('product_id', $productId);
            }
            if ($filter === 'expiring') {
                $query->active()->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays($horizon)->toDateString());
            } elseif ($filter === 'expired') {
                $query->active()->whereNotNull('expiry_date')->whereDate('expiry_date', '<', now()->toDateString());
            } elseif ($filter === 'active') {
                $query->active();
            } elseif ($filter === 'recalled') {
                $query->where('status', ProductBatch::STATUS_RECALLED);
            }

            $paginator = $query->paginate(20)->withQueryString();
            $batches = collect($paginator->items());
        }

        return view('admin-views.marketplace.batches', [
            'batches' => $batches,
            'paginator' => $paginator,
            'filter' => $filter,
            'productId' => $productId,
            'expiringCount' => $expiringCount,
            'expiredCount' => $expiredCount,
            'horizon' => $horizon,
            'shelves' => BatchShelves::of(batches: $batches, horizon: $horizon),
            'goods' => GoodsByNumber::of(productIds: $batches->pluck('product_id')->push($productId, old('product_id'))),
            'follows' => $this->follow->isOn(),
            'warehouses' => $this->follow->isOn() ? Warehouse::where('status', Warehouse::STATUS_ACTIVE)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    /** Where the units of one batch went, for whoever has to call its customers. */
    public function show(int $id): View
    {
        $batch = ProductBatch::findOrFail($id);

        return view('admin-views.marketplace.batch-orders', [
            'batch' => $batch,
            'one' => GoodsByNumber::of(productIds: [$batch->product_id])[$batch->product_id] ?? null,
            'orders' => OrdersOfABatch::of(batch: $batch),
            'follows' => $this->follow->isOn(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|integer',
            'batch_number' => 'nullable|string|max:120',
            'expiry_date' => 'nullable|date',
            'quantity' => 'required|integer|min:0',
            'note' => 'nullable|string|max:512',
            'variant' => 'nullable|string|max:191',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
        ]);
        if ($this->follow->isOn()) {
            return $this->nameUnits(said: $validated);
        }

        $this->batches->addBatch(
            productId: $validated['product_id'],
            batchNumber: $validated['batch_number'] ?? null,
            expiryDate: $validated['expiry_date'] ?? null,
            qty: $validated['quantity'],
            by: auth('admin')->id(),
            note: $validated['note'] ?? null,
        );
        ToastMagic::success(translate('batch_recorded'));

        return back();
    }

    /** @param array<string, mixed> $said */
    private function nameUnits(array $said): RedirectResponse
    {
        $goods = GoodsByNumber::of(productIds: [$said['product_id']])[$said['product_id']] ?? null;
        if (count($goods['kinds'] ?? []) > 1 && blank($said['variant'] ?? null)) {
            return redirect()->route('admin.marketplace.batches.index', ['product_id' => $said['product_id']])->withInput()->withErrors(['variant' => translate(InventoryService::WHICH_KIND)]);
        }

        $variant = $said['variant'] ?? $goods['kinds'][0] ?? null;
        $result = $this->batches->nameUnits(
            productId: $said['product_id'],
            units: $said['quantity'],
            said: StockCause::receipt(batch: ['number' => $said['batch_number'] ?? null, 'expiry' => $said['expiry_date'] ?? null, 'warehouse' => $said['warehouse_id'] ?? null], variant: $variant),
            note: $said['note'] ?? null,
        );
        if (!$result['ok']) {
            return back()->withInput()->withErrors(['quantity' => translate($result['reason'])]);
        }
        ToastMagic::success(translate('batch_recorded'));

        return back();
    }

    public function callBack(Request $request, int $id): RedirectResponse
    {
        $isCalledBack = $request->boolean('is_called_back');
        $result = $this->batches->callBack(batch: ProductBatch::findOrFail($id), isCalledBack: $isCalledBack, by: auth('admin')->id());
        $result['ok'] ? ToastMagic::success(translate($isCalledBack ? 'the_batch_left_the_stock' : 'the_batch_is_sold_again')) : ToastMagic::error(translate($result['reason']));

        return $isCalledBack && $result['ok'] ? redirect()->route('admin.marketplace.batches.show', $id) : back();
    }

    public function writeOff(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['variant' => 'nullable|string|max:191']);
        $batch = ProductBatch::findOrFail($id);
        $result = $this->batches->writeOff($batch, auth('admin')->id(), $validated['variant'] ?? null);

        if ($result['ok']) {
            ToastMagic::success(translate('batch_written_off') . ' — ' . translate('new_balance') . ': ' . ($result['balance_after'] ?? '—'));
        } else {
            ToastMagic::error(translate($result['reason']));
        }

        return back();
    }
}
