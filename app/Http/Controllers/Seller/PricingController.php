<?php

namespace App\Http\Controllers\Seller;

use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Services\Marketplace\PriceChangesOfAShop;
use App\Services\Marketplace\PricingPolicyService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The least a shop lets its goods be sold for, and who changed which price. */
class PricingController extends SellerCenterController
{
    public function index(Request $request, PricingPolicyService $pricing, SellerMarketScope $markets): View
    {
        $sellerId = $this->sellerId($request);

        return view('seller-views.pricing.index', $this->held($request, static function () use ($pricing, $markets, $sellerId): array {
            $products = static fn (): Builder => $markets->narrowQuery(Product::withoutGlobalScope('translate')->ofSeller(sellerId: $sellerId));

            return [
                'policy' => $pricing->forSeller($sellerId),
                'withACost' => $products()->where('purchase_price', '>', 0)->count(),
                'inAll' => $products()->count(),
            ];
        }) + ['mayWork' => $this->principal($request)->can('products.manage')]);
    }

    public function save(Request $request, PricingPolicyService $pricing): RedirectResponse
    {
        $told = $request->validate([
            'min_margin_percent' => 'nullable|numeric|min:0|max:1000',
            'min_price' => 'nullable|numeric|min:0',
            'enforce' => 'nullable|boolean',
        ]);
        $this->held($request, static fn (SellerPrincipal $principal) => $pricing->save($principal, $told), needs: 'products.manage');

        return back()->with('success', translate('pricing_policy_saved'));
    }

    public function history(Request $request, PriceChangesOfAShop $changes): View
    {
        $source = in_array($request->query('source'), ProductPriceChange::SOURCES, true) ? $request->query('source') : null;
        $productId = (int) $request->query('product_id') ?: null;
        $page = !$changes->isRecorded() ? null : $this->held($request, fn () => $changes->page(
            sellerId: $this->sellerId($request), productId: $productId, source: $source, perPage: $this->rowsOfAPage($request),
        ));

        return view('seller-views.pricing.history', [
            'changes' => $page?->withQueryString(),
            'goods' => $this->productsById(collect($page?->items())->pluck('product_id')),
            'source' => $source,
            'productId' => $productId,
            'state' => $this->listState(count: (int) $page?->total(), filtered: $source !== null || $productId !== null),
        ]);
    }
}
