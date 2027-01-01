<?php

// Odoo: purchase orders, supplier bills and goods sent straight from the supplier. Loaded by App\Providers\Odoo\PurchasesServiceProvider.

use App\Http\Controllers\Admin\Odoo\Purchases\AgreementController;
use App\Http\Controllers\Admin\Odoo\Purchases\BillController;
use App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController;
use App\Http\Controllers\Admin\Odoo\Purchases\SaleController;
use App\Http\Controllers\Admin\Odoo\Purchases\SupplierAccountController;
use App\Http\Controllers\Admin\Odoo\Purchases\SwitchController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Http\Middleware\SuppliersSendGoods;
use App\Services\DirectSupply\Support\SupplySwitches;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'admin/odoo/purchases',
    'as' => 'admin.odoo.purchases.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], static function (): void {
    Route::get('switches', [SwitchController::class, 'index'])->name('switches.index');
    Route::post('switches', [SwitchController::class, 'save'])->name('switches.save');

    Route::middleware(SuppliersSendGoods::class)->group(static function (): void {
        Route::post('closed-books', [SwitchController::class, 'close'])->name('switches.close');

        Route::get('/', [DirectOrderController::class, 'index'])->name('orders.index');
        Route::get('requests/{order}', [DirectOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('requests/{order}/sent', [DirectOrderController::class, 'sent'])->whereNumber('order')->name('orders.sent');
        Route::post('requests/{order}/accepted', [DirectOrderController::class, 'accepted'])->whereNumber('order')->name('orders.accepted');
        Route::post('requests/{order}/call-off', [DirectOrderController::class, 'callOff'])->whereNumber('order')->name('orders.call-off');
        Route::post('requests/{order}/collections', [DirectOrderController::class, 'collection'])->whereNumber('order')->name('orders.collection');
        Route::post('requests/{order}/lines/{line}/cost', [DirectOrderController::class, 'cost'])->whereNumber(['order', 'line'])->name('orders.cost');
        Route::post('requests/{order}/lines/{line}/deliveries', [DirectOrderController::class, 'delivery'])->whereNumber(['order', 'line'])->name('orders.delivery');
        Route::post('requests/{order}/lines/{line}/claims', [DirectOrderController::class, 'claim'])->whereNumber(['order', 'line'])->name('orders.claim');

        Route::get('sales', [SaleController::class, 'find'])->name('sales.find');
        Route::get('sales/{type}/{sale}', [SaleController::class, 'show'])->whereIn('type', SaleController::TYPES)->whereNumber('sale')->name('sales.show');
        Route::post('sales/{type}/{sale}/source', [SaleController::class, 'say'])->whereIn('type', SaleController::TYPES)->whereNumber('sale')->name('sales.source');
        Route::post('sales/{type}/{sale}/requests', [SaleController::class, 'prepare'])->whereIn('type', SaleController::TYPES)->whereNumber('sale')->name('sales.prepare');

        Route::get('agreements', [AgreementController::class, 'index'])->name('agreements.index');
        Route::post('agreements', [AgreementController::class, 'store'])->name('agreements.store');
        Route::post('agreements/{agreement}/approve', [AgreementController::class, 'approve'])->whereNumber('agreement')->name('agreements.approve');
        Route::post('agreements/{agreement}/withdraw', [AgreementController::class, 'withdraw'])->whereNumber('agreement')->name('agreements.withdraw');
    });

    Route::middleware(SuppliersSendGoods::class . ':' . SupplySwitches::BILLS)->group(static function (): void {
        Route::get('bills', [BillController::class, 'index'])->name('bills.index');
        Route::get('bills/new', [BillController::class, 'create'])->name('bills.create');
        Route::post('bills', [BillController::class, 'store'])->name('bills.store');
        Route::get('bills/{bill}', [BillController::class, 'show'])->whereNumber('bill')->name('bills.show');
        Route::get('bills/{bill}/paper', [BillController::class, 'paper'])->whereNumber('bill')->name('bills.paper');
        Route::post('bills/{bill}/lines/{item}', [BillController::class, 'divide'])->whereNumber(['bill', 'item'])->name('bills.divide');
        Route::post('bills/{bill}/lines/{item}/by-cost', [BillController::class, 'divideByCost'])->whereNumber(['bill', 'item'])->name('bills.divide-by-cost');
        Route::post('bills/{bill}/tax', [BillController::class, 'tax'])->whereNumber('bill')->name('bills.tax');
        Route::post('bills/{bill}/approve', [BillController::class, 'approve'])->whereNumber('bill')->name('bills.approve');
        Route::post('bills/{bill}/void', [BillController::class, 'void'])->whereNumber('bill')->name('bills.void');
    });

    Route::middleware(SuppliersSendGoods::class . ':' . SupplySwitches::ACCOUNTS)->group(static function (): void {
        Route::get('accounts', [SupplierAccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{supplier}', [SupplierAccountController::class, 'show'])->whereNumber('supplier')->name('accounts.show');
        Route::post('accounts/{supplier}/money', [SupplierAccountController::class, 'money'])->whereNumber('supplier')->name('accounts.money');
        Route::post('accounts/{supplier}/money/{money}/use', [SupplierAccountController::class, 'use'])->whereNumber(['supplier', 'money'])->name('accounts.use');
        Route::post('accounts/{supplier}/claims/{claim}/give-up', [SupplierAccountController::class, 'giveUp'])->whereNumber(['supplier', 'claim'])->name('accounts.give-up');
    });
});
