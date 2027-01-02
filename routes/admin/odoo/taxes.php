<?php

use App\Http\Controllers\Admin\Accounting\OdooTaxFileController;
use App\Http\Controllers\Admin\Accounting\OdooTaxReportController;
use App\Http\Controllers\Admin\Accounting\OdooTaxRuleController;
use App\Http\Controllers\Admin\Accounting\OdooTaxSourcesController;
use App\Http\Controllers\Admin\Accounting\OdooTaxWhoController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

// Odoo: the tax decision of every company, market and transaction. Loaded by App\Providers\Odoo\TaxesServiceProvider.
// What opens a decision (a switch of the company, the approval of a rule, turning it on) asks for the password again.
Route::group([
    'prefix' => 'admin/accounting/odoo/taxes',
    'as' => 'admin.accounting.odoo.taxes.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], function () {
    Route::controller(OdooTaxFileController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('switch', 'turn')->middleware('admin_step_up')->name('switch');
        Route::post('answers', 'answers')->name('answers');
        Route::post('registration', 'register')->name('registration');
        Route::post('goods', 'classGoods')->name('goods');
        Route::post('sending', 'sending')->name('sending');
        Route::post('sending/rehearse', 'rehearse')->middleware('throttle:10,1')->name('sending.rehearse');
    });

    Route::controller(OdooTaxWhoController::class)->group(function () {
        Route::get('who', 'index')->name('who');
        Route::post('who/company', 'company')->name('who.company');
        Route::post('who/choose', 'choose')->name('who.choose');
        Route::post('who/registration', 'register')->name('who.registration');
        Route::post('who/channel', 'channel')->name('who.channel');
        Route::post('who/sellers', 'sellers')->name('who.sellers');
        Route::post('who/side', 'side')->name('who.side');
        Route::post('who/seller/{seller}', 'seat')->whereNumber('seller')->name('who.seat');
    });

    Route::get('report', [OdooTaxReportController::class, 'index'])->name('report');
    Route::get('report/file', [OdooTaxReportController::class, 'download'])->middleware('throttle:10,1')->name('report.file');

    Route::get('sources', [OdooTaxSourcesController::class, 'index'])->name('sources');
    Route::post('sources', [OdooTaxSourcesController::class, 'bringIn'])->middleware('throttle:6,1')->name('sources.bring-in');

    Route::controller(OdooTaxRuleController::class)->group(function () {
        Route::post('sources/{proposal}/adopt', 'adopt')->whereNumber('proposal')->name('adopt');
        Route::get('rules/{rule}', 'show')->whereNumber('rule')->name('rule');
        Route::post('rules/{rule}', 'save')->whereNumber('rule')->name('rule.save');
        Route::post('rules/{rule}/approve', 'approve')->whereNumber('rule')->middleware('admin_step_up')->name('rule.approve');
        Route::post('rules/{rule}/switch', 'turn')->whereNumber('rule')->middleware('admin_step_up')->name('rule.switch');
        Route::post('rules/{rule}/end', 'end')->whereNumber('rule')->name('rule.end');
        Route::post('rules/{rule}/revise', 'revise')->whereNumber('rule')->name('rule.revise');
        Route::post('rules/{rule}/tie', 'tie')->whereNumber('rule')->middleware('throttle:10,1')->name('rule.tie');
        Route::post('rules/{rule}/no-line', 'noLine')->whereNumber('rule')->name('rule.no-line');
    });
});
