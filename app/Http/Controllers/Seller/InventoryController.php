<?php

namespace App\Http\Controllers\Seller;

use App\Exports\SellerCenterSheet;
use App\Models\Shop;
use App\Models\StockMovement;
use App\Services\Documents\SheetFacts;
use App\Services\Marketplace\Buying\BuyingDesk;
use App\Services\Marketplace\Buying\BuyingRule;
use App\Services\Marketplace\Buying\SheetOfWhatToOrder;
use App\Services\SellerCenter\Lists\InventoryList;
use App\Services\SellerCenter\TableFilters;
use Generator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Stock risk before it becomes a stockout, and the log that explains every change.
 *
 * The movement ledger is auditable and replay-free: every row carries the balance it left behind,
 * and the screen renders that figure rather than recomputing one (handoff 07.9).
 */
class InventoryController extends SellerCenterController
{
    private const MOVEMENTS_READ_AT_ONCE = 500;

    public function __construct(private readonly InventoryList $inventory, private readonly BuyingRule $buyingRule, private readonly BuyingDesk $buying)
    {
    }

    public function index(Request $request): View
    {
        $sellerId = $this->sellerId($request);
        $filters = new TableFilters($request, $this->inventory->filterFields(), route('seller.inventory.index'));

        $products = $this->inventory->paginate($sellerId, $request);
        $productIds = $products->pluck('id')->all();

        return view('seller-views.inventory.index', [
            'products' => $products,
            'summary' => $this->inventory->summary($sellerId),
            'reserved' => $this->inventory->reservedFor($sellerId, $productIds),
            'velocity' => $this->inventory->velocityFor($sellerId, $productIds),
            'filters' => $filters,
            'list' => $this->inventory,
            'currentView' => $this->inventory->view($request),
            'state' => $this->listState($products->total(), $filters->isFiltered() || $request->query('view')),
        ]);
    }

    /** What runs out of the seller's own goods and how much of it to order, where the administration lets sellers see it. */
    public function toOrder(Request $request): View
    {
        abort_unless($this->buyingRule->isOnForSellers(), 404);

        return view('seller-views.inventory.to-order', $this->buying->page(
            asked: $this->buying->askedByASeller(),
            page: max(1, $request->integer('page')),
            address: route('seller.inventory.to-order'),
            sellerId: $this->sellerId($request),
        ));
    }

    public function exportToOrder(Request $request, SheetOfWhatToOrder $sheet): BinaryFileResponse
    {
        abort_unless($this->buyingRule->isOnForSellers(), 404);
        $sellerId = $this->sellerId($request);

        return Excel::download($sheet->of(
            title: translate('what_to_order'),
            facts: [translate('store') => Shop::query()->where('seller_id', $sellerId)->value('name'), translate('days_to_cover') => (string) $this->buyingRule->coverDays()],
            lines: $this->buying->lines(asked: $this->buying->askedByASeller(), sellerId: $sellerId),
            withSuppliers: false,
        ), 'what-to-order.xlsx');
    }

    public function movements(Request $request): View
    {
        $sellerId = $this->sellerId($request);
        $movements = $this->inventory->movements($sellerId, $request);

        return view('seller-views.inventory.movements', [
            'movements' => $movements,
            'types' => $this->inventory->movementTypes(),
            'state' => $this->listState($movements->total(), $request->query('type') || $request->query('product_id')),
        ]);
    }

    public function exportMovements(Request $request): BinaryFileResponse
    {
        $headings = [
            translate('timestamp'),
            translate('SKU'),
            translate('product'),
            translate('type'),
            translate('change'),
            translate('before'),
            translate('after'),
            translate('reference'),
            translate('note'),
            translate('by'),
        ];
        $sellerId = $this->sellerId($request);
        $movements = $this->inventory->allMovements($sellerId, $request)->with(['product' => static fn (Relation $products) => $products->withoutGlobalScope('translate')]);

        return Excel::download(new SellerCenterSheet(
            title: translate('nav_movements'),
            facts: [
                translate('store') => Shop::query()->where('seller_id', $sellerId)->value('name'),
                translate('type') => SheetFacts::chosen(choice: requestString('type')),
                translate('product') => $request->query('product_id') ? (clone $movements)->first()?->product?->getRawOriginal('name') : translate('all'),
                translate('all_the_movements') => (string) (clone $movements)->count(),
            ],
            headings: $headings,
            rows: $this->rowsOfTheSheet($movements),
        ), 'stock-movements.xlsx');
    }

    /**
     * @param Builder<StockMovement> $movements
     * @return Generator<int, list<string|int|float|null>>
     */
    private function rowsOfTheSheet(Builder $movements): Generator
    {
        foreach ($movements->reorder()->lazyByIdDesc(self::MOVEMENTS_READ_AT_ONCE) as $movement) {
            $change = (int) $movement->qty_change;
            $balance = $movement->balance_after === null ? null : (int) $movement->balance_after;
            yield [
                $movement->created_at?->format('Y-m-d H:i'),
                $movement->product?->code,
                $movement->product?->getRawOriginal('name') ?: '#' . $movement->product_id,
                translate($movement->type),
                $change,
                $balance === null ? null : $balance - $change,
                $balance,
                $movement->reason ? translate($movement->reason) : ($movement->reference_type ? translate($movement->reference_type) . ' ' . $movement->reference_id : null),
                $movement->note,
                translate($movement->created_by_type ?: 'system'),
            ];
        }
    }
}
