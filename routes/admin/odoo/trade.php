<?php

// Odoo: catalogue, prices, customers and suppliers. Loaded by App\Providers\Odoo\TradeServiceProvider.

use App\Http\Controllers\Admin\Accounting\OdooTradeController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

// An employee of some countries works with the scopes of their companies: the rule of each action is in StaffIntegrationRoutes.
Route::group([
    'prefix' => 'admin/accounting/odoo/trade',
    'as' => 'admin.accounting.odoo.trade.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], static function (): void {
    Route::get('/', [OdooTradeController::class, 'index'])->name('index');
    Route::get('units', [OdooTradeController::class, 'units'])->name('units');
    // These ask Odoo while the person waits.
    Route::middleware('throttle:20,1')->group(static function (): void {
        Route::post('units/read', [OdooTradeController::class, 'readUnits'])->name('units.read');
        Route::post('questions/{question}/tie', [OdooTradeController::class, 'tie'])->whereNumber('question')->name('tie');
        Route::post('questions/sure', [OdooTradeController::class, 'tieSure'])->name('sure');
    });
    Route::post('units', [OdooTradeController::class, 'tieUnit'])->name('units.tie');
    Route::post('questions/{question}/decide', [OdooTradeController::class, 'decide'])->whereNumber('question')->name('decide');
    Route::post('questions/{question}/choose', [OdooTradeController::class, 'choose'])->whereNumber('question')->name('choose');
    Route::post('questions/{question}/again', [OdooTradeController::class, 'lookAgain'])->whereNumber('question')->name('again');
});
