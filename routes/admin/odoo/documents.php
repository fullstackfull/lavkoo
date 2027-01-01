<?php

use App\Http\Controllers\Admin\Odoo\Documents\DocumentChoiceController;
use App\Http\Controllers\Admin\Odoo\Documents\OdooDocumentController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

// Odoo: customer invoices, credit notes, payments, refunds, commissions, balances and the register of financial events. Loaded by App\Providers\Odoo\DocumentsServiceProvider.
Route::group([
    'prefix' => 'admin/accounting/odoo/documents',
    'as' => 'admin.accounting.odoo.documents.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], function () {
    Route::controller(OdooDocumentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{document}/ask-again', 'askAgain')->whereNumber('document')->middleware('throttle:30,1,odoo-documents-ask')->name('ask-again');
        Route::post('{document}/copy', 'copy')->whereNumber('document')->middleware('throttle:30,1,odoo-documents-copy')->name('copy');
    });
    Route::controller(DocumentChoiceController::class)->prefix('choices')->as('choices.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::post('{scope}/names', 'names')->whereNumber('scope')->middleware('throttle:10,1,odoo-documents-names')->name('names');
    });
});
