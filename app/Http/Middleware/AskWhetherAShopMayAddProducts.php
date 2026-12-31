<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\WhatATierBrings;
use App\Traits\KnowsWhichSellerAsks;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Stands before every address by which a seller adds a product, where the owner takes none from a seller of their standing. */
class AskWhetherAShopMayAddProducts
{
    use KnowsWhichSellerAsks;

    public function __construct(private readonly WhatATierBrings $brings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->brings->newProductsOf($this->sellerWhoAsks($request)) !== WhatATierBrings::NONE) {
            return $next($request);
        }

        $said = translate('the_platform_takes_no_new_products_of_your_shop_until_its_marks_are_better');
        if ($request->is('api/*')) {
            return response()->json(['message' => $said, 'errors' => [['code' => 'new-products', 'message' => $said]]], 403);
        }
        if ($request->expectsJson()) {
            return response()->json(['errors' => [['code' => 'new-products', 'message' => $said]]]);
        }
        ToastMagic::error($said);

        return redirect()->route('vendor.business-settings.seller-scorecard.index');
    }
}
