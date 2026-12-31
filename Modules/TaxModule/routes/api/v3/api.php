<?php

use Illuminate\Support\Facades\Route;
use Modules\TaxModule\app\Http\Controllers\Api\v3\VendorTaxReportController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::group(['prefix' => 'v3/seller'], function () {
    /*
     * `seller_market` belongs here for the same reason it is on the two groups of routes/rest_api/v3/seller.php: this route reads money
     * -- the tax of the shop's delivered orders -- and a token granted one market was answered every market's figures, because
     * `vendorWiseTaxes` narrowed by `shop_id` and by nothing else (K-09.2). The gate is dormant while the market switch is off, so on a
     * platform that has not turned markets on the report answers exactly what it answered before.
     *
     * The census that keeps the two halves in step is
     * tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest: it fails if this route leaves the gate again.
     */
    Route::group(['middleware' => ['api_lang', 'seller_api_auth', 'outside_sellers', 'seller_market']], function () {
        Route::get('get-vat-tax-report-list', [VendorTaxReportController::class, 'vendorWiseTaxes'])->middleware('seller_can:finance.view');
    });
});
