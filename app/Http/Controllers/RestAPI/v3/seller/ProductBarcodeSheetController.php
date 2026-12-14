<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\ProductBarcodeSheetService;
use App\Traits\SellerOwnedRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

class ProductBarcodeSheetController extends Controller
{
    use SellerOwnedRecords;

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /**
     * The product is looked up again for the seller the signed link names, so a product that has been deleted or is no longer theirs gives no sheet.
     *
     * And no longer in a market the shop is granted (K-09). This route carries `signed:relative` alone -- the link is opened in the phone's
     * browser, which holds no token -- so neither `seller_api_auth` nor `seller_market` ran and there is no principal to read a grant off.
     * {@see SellerMarketScope::narrowQueryToTheShopGrant()} reads the shop's own grant by the id the signature names instead, which closes the
     * window between minting a link and narrowing a grant, and binds the sheet the legacy app mints as well: `api/v2/seller` hands out a link
     * for any product of the shop, and that surface may name no market of its own.
     */
    public function show(Request $request, ProductBarcodeSheetService $barcodeSheetService): Response|JsonResponse
    {
        App::setLocale($request->string('lang', App::getLocale())->toString());

        $sellerId = $request->integer('seller');
        $product = $this->markets->narrowQueryToTheShopGrant(
            query: Product::ofSeller(sellerId: $sellerId),
            sellerId: $sellerId,
        )->find($request->integer('product'));

        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        return $barcodeSheetService->streamSheet(product: $product, quantity: $request->integer('quantity'));
    }
}
