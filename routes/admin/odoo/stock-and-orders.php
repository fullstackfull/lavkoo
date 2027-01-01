<?php

// Odoo: stock, reservations, sales orders, fulfilment and physical returns. Loaded by App\Providers\Odoo\StockAndOrdersServiceProvider.

use App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController;
use App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController;
use App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'admin/odoo/stock-and-orders',
    'as' => 'admin.odoo.stock-and-orders.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], static function (): void {
    Route::get('/', [ShelfController::class, 'index'])->name('shelves');
    Route::get('shelves/{location}', [ShelfController::class, 'show'])->whereNumber('location')->name('shelf');
    Route::post('shelves/{location}', [ShelfController::class, 'save'])->whereNumber('location')->name('shelf.save');
    Route::post('shelves/{location}/open', [ShelfController::class, 'open'])->whereNumber('location')->name('shelf.open');
    Route::post('shelves/{location}/close', [ShelfController::class, 'close'])->whereNumber('location')->name('shelf.close');
    // Several calls to somebody else's server, so a person presses it and nobody can press it all day.
    Route::post('names/{scope}', [ShelfController::class, 'names'])->whereNumber('scope')->middleware('throttle:6,1')->name('names');

    Route::get('sales', [SaleSettingsController::class, 'index'])->name('sales');
    Route::post('sales', [SaleSettingsController::class, 'save'])->middleware('throttle:20,1')->name('sales.save');

    Route::get('deliveries', [SetAsideController::class, 'deliveries'])->name('deliveries');
    Route::get('set-aside', [SetAsideController::class, 'index'])->name('aside');
    Route::post('set-aside/{aside}/leave', [SetAsideController::class, 'leave'])->whereNumber('aside')->name('aside.leave');
    Route::post('set-aside/{aside}/order', [SetAsideController::class, 'makeOrder'])->whereNumber('aside')->middleware('throttle:20,1')->name('aside.order');
});
