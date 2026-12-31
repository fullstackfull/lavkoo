<?php

namespace App\Http\Controllers\Seller;

use App\Models\Product;
use App\Models\ReturnShipment;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\ReturnsOfAShop;
use App\Services\Marketplace\SellerLedgerStatementService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Marketplace\WhatAReceiptSays;
use App\Services\SellerCenter\TableFilters;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The goods on their way back to the shop: what the seller's app shows of them and does with them, on the web. */
class ReturnController extends SellerCenterController
{
    /** The parts of the list and the states each of them holds. */
    public const VIEWS = [
        'open' => [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT],
        'all' => [],
        ReturnShipment::STATUS_AUTHORIZED => [ReturnShipment::STATUS_AUTHORIZED],
        ReturnShipment::STATUS_IN_TRANSIT => [ReturnShipment::STATUS_IN_TRANSIT],
        ReturnShipment::STATUS_RESTOCKED => [ReturnShipment::STATUS_RESTOCKED],
        ReturnShipment::STATUS_RECEIVED => [ReturnShipment::STATUS_RECEIVED],
        ReturnShipment::STATUS_REJECTED => [ReturnShipment::STATUS_REJECTED],
    ];

    public function __construct(private readonly ReturnsOfAShop $ofTheShop, private readonly ReturnLogisticsService $returns)
    {
    }

    public function index(Request $request): View
    {
        $ids = TableFilters::idsOf($request->query('ids'));
        $asked = $request->query('view');
        $view = is_string($asked) && isset(self::VIEWS[$asked]) ? $asked : ($ids === [] ? 'open' : 'all');

        $returns = $this->held($request, fn () => $this->ofTheShop->page(
            sellerId: $this->sellerId($request), statuses: self::VIEWS[$view], ids: $ids, perPage: $this->rowsOfAPage($request),
        ));

        return view('seller-views.returns.index', [
            'returns' => $returns,
            'goods' => $this->productsById(collect($returns->items())->pluck('product_id')),
            'view' => $view,
            'state' => $this->listState(count: $returns->total(), filtered: $view !== 'all' || $ids !== []),
        ]);
    }

    public function show(Request $request, int $id, SellerLedgerStatementService $statements): View
    {
        [$return, $lines] = $this->held($request, function () use ($request, $id, $statements): array {
            $return = $this->find($request, $id);

            return [$return, $statements->linesOfTheRefundBehind($return)];
        });

        return view('seller-views.returns.show', [
            'return' => $return,
            'product' => $return->product_id ? Product::find($return->product_id) : null,
            'lines' => $lines,
            'mayWork' => $this->principal($request)->can('orders.manage'),
        ]);
    }

    public function markInTransit(Request $request, int $id): RedirectResponse
    {
        $told = $request->validate(['carrier' => 'nullable|string|max:120', 'tracking_number' => 'nullable|string|max:120']);

        return $this->change($request, $id, fn (ReturnShipment $return): array => $this->returns->markInTransit(
            rma: $return, carrier: $told['carrier'] ?? null, tracking: $told['tracking_number'] ?? null,
        ));
    }

    public function receive(Request $request, int $id): RedirectResponse
    {
        $result = $this->held($request, function (SellerPrincipal $principal) use ($request, $id): array {
            $return = $this->find($request, $id);
            // Whoever opened the parcel says so, one way or the other: nothing reaches the shelf because nobody answered.
            $told = $request->validate(['is_fit_for_sale' => $return->product_id ? 'required|boolean' : 'nullable|boolean', 'note' => 'nullable|string|max:500']);

            return $this->returns->receive(
                rma: $return, by: $principal->actorId(), byType: $principal->actorType(), isFitForSale: (bool) ($told['is_fit_for_sale'] ?? false), note: $told['note'] ?? null,
            );
        }, needs: 'orders.manage');

        $said = collect(WhatAReceiptSays::sentences(result: $result))->groupBy(0)->map(static fn ($sentences): string => $sentences->pluck(1)->implode(' '));

        return back()->with($said->all());
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        return $this->change($request, $id, fn (ReturnShipment $return): array => $this->returns->reject(rma: $return, reason: $reason));
    }

    /** @param Closure(ReturnShipment): array{ok: bool, reason?: string} $change */
    private function change(Request $request, int $id, Closure $change): RedirectResponse
    {
        $result = $this->held($request, fn (): array => $change($this->find($request, $id)), needs: 'orders.manage');

        return $result['ok'] ? back()->with('success', translate('return_updated')) : back()->with('error', translate($result['reason']));
    }

    private function find(Request $request, int $id): ReturnShipment
    {
        $return = $this->ofTheShop->find(sellerId: $this->sellerId($request), id: $id);
        abort_if($return === null, 404);

        return $return;
    }
}
