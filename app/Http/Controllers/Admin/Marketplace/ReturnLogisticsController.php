<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\ReturnShipment;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\ShopsByName;
use App\Services\Marketplace\TheWayBack;
use App\Services\Marketplace\WhatAReturnWithNoLineRestocks;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Admin returns logistics (Phase 3, Stage C). The RMA queue and its state transitions; receiving a
 * restockable return puts stock back through ReturnLogisticsService.
 */
class ReturnLogisticsController extends BaseController
{
    public function __construct(private readonly ReturnLogisticsService $returns)
    {
        // Slice 5 of the staff country scopes (GCC-14c): a return is a return OF an order, so a restricted employee sees the queue of
        // their own countries' orders and authorises, advances, receives or rejects only what names a product or an order of theirs.
        // Receiving one puts stock back on a shelf another market sells against. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $returns = collect();
        $paginator = null;

        if (Schema::hasTable('return_shipments')) {
            $query = ReturnShipment::query()->orderByDesc('id');
            if ($status = $request?->input('status')) {
                $query->where('status', $status);
            }
            $paginator = $query->paginate(20)->withQueryString();
            $returns = collect($paginator->items());
        }

        return view('admin-views.marketplace.returns', [
            'standing' => TheWayBack::standing(),
            'goods' => GoodsByNumber::of(productIds: $returns->pluck('product_id')->filter()),
            'shops' => ShopsByName::of($returns->pluck('seller_id')->filter()->unique()->values()->all()),
            'returns' => $returns,
            'paginator' => $paginator,
            'status' => $request?->input('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => 'nullable|integer|exists:orders,id',
            'order_details_id' => 'nullable|integer',
            'refund_request_id' => 'nullable|integer',
            'product_id' => 'nullable|integer',
            'seller_id' => 'nullable|integer',
            'qty' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:120',
            'restock' => 'nullable|boolean',
            'note' => 'nullable|string|max:512',
        ]);

        // A return needs to point at something to be actionable.
        if (empty($validated['product_id']) && empty($validated['order_id']) && empty($validated['order_details_id'])) {
            ToastMagic::error(translate('a_return_needs_an_order_or_a_product'));
            return back()->withInput();
        }

        $rma = $this->returns->authorize($validated, auth('admin')->id(), 'admin');
        ToastMagic::success(translate('return_authorized') . ' — ' . $rma->reference);

        return back();
    }

    public function transit(Request $request, int $id): RedirectResponse
    {
        $rma = ReturnShipment::findOrFail($id);
        $validated = $request->validate([
            'carrier' => 'nullable|string|max:120',
            'tracking_number' => 'nullable|string|max:120',
        ]);

        $result = $this->returns->markInTransit($rma, $validated['carrier'] ?? null, $validated['tracking_number'] ?? null);
        $result['ok'] ? ToastMagic::success(translate('marked_in_transit')) : ToastMagic::error(translate($result['reason']));

        return back();
    }

    public function receive(Request $request, int $id): RedirectResponse
    {
        $rma = ReturnShipment::findOrFail($id);

        // Nobody else sees the goods: whoever receives them says whether they may be sold again, and nothing is assumed.
        if ($rma->product_id && !in_array((string) $request['is_fit_for_sale'], ['0', '1'], true)) {
            ToastMagic::error(translate('say_first_whether_the_goods_are_fit_for_sale'));

            return back();
        }

        $result = $this->returns->receive(
            rma: $rma,
            by: auth('admin')->id(),
            isFitForSale: $request->boolean('is_fit_for_sale'),
            note: Str::limit((string) $request['note'], 500, ''),
        );

        if ($result['ok']) {
            $msg = $result['restocked']
                ? translate('return_received_and_restocked') . ' — ' . translate('new_balance') . ': ' . $result['balance_after']
                : translate('return_received');
            ToastMagic::success($msg);

            // The line could not give back as many units as the return asked for, so fewer went on the
            // shelf. Said out loud: a clamp nobody is told about hides the mistake that caused it, and the
            // operator is the only one who can correct the return. The sentence has to name the bound that
            // actually applied -- "more was asked for than the line held" of a return for 2 against a line
            // of 3, whose units two earlier returns had already put back, says the opposite of the truth.
            if ($clamped = $result['clamped'] ?? null) {
                SafeToast::warning(
                    translate($clamped['already_back'] > 0
                        ? 'some_of_the_lines_units_were_already_back_so_only_the_rest_were_restocked'
                        : 'more_units_were_asked_for_than_the_line_held_only_the_lines_units_were_restocked'),
                    $clamped['asked'] . ' → ' . $clamped['restocked'],
                );
            }

            // No shelf took the goods at all: no order line says how many may go back, or they belong to another market. "Return received"
            // alone reads as though the units were in the stock, and the person at the desk is the one who has to put them somewhere.
            if ($refused = $result['refused'] ?? null) {
                SafeToast::warning(translate($refused === WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS
                    ? 'no_order_line_names_the_units_this_return_would_put_back'
                    : 'shelf_belongs_to_another_market'));
            }
        } else {
            ToastMagic::error(translate($result['reason']));
        }

        return back();
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $rma = ReturnShipment::findOrFail($id);
        $validated = $request->validate(['reason' => 'nullable|string|max:512']);

        $result = $this->returns->reject($rma, $validated['reason'] ?? null);
        $result['ok'] ? ToastMagic::success(translate('return_rejected')) : ToastMagic::error(translate($result['reason']));

        return back();
    }
}
