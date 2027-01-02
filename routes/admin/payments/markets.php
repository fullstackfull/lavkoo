<?php

use App\Http\Controllers\Admin\Storefront\MarketDraftController;
use App\Http\Middleware\EnsureStorefrontPermission;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\Route;

// Payments, the part "markets". Loaded by its provider in app/Providers/Payments.
Route::group([
    'prefix' => 'admin/storefronts',
    'as' => 'admin.storefronts.markets.',
    'middleware' => ['admin', 'actch:admin_panel', EnsureStorefrontPermission::for(StorefrontPermissionService::LIFECYCLE)],
], function () {
    Route::get('markets/drafts', [MarketDraftController::class, 'index'])->name('drafts');

    Route::middleware('throttle:30,1,storefront-market')->group(function () {
        Route::post('markets/drafts', [MarketDraftController::class, 'lay'])->name('drafts.lay');
        Route::post('{country}/market/amounts', [MarketDraftController::class, 'giveAmounts'])->where('country', '[A-Za-z]{2}')->name('amounts');
        Route::post('{country}/market/customer-email', [MarketDraftController::class, 'decideTheCustomersEmail'])->where('country', '[A-Za-z]{2}')->name('customer-email');
        Route::post('{country}/market/units-of-the-currency', [MarketDraftController::class, 'decideTheUnits'])->where('country', '[A-Za-z]{2}')->name('units');
    });
});
