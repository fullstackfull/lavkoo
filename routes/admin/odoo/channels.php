<?php

// Odoo: settlements of marketplaces, gateways and carriers, and the bank. Loaded by App\Providers\Odoo\ChannelsServiceProvider.

use App\Http\Controllers\Admin\Accounting\BankLineController;
use App\Http\Controllers\Admin\Accounting\SettlementController;
use Illuminate\Support\Facades\Route;

// Every page is behind its switch and answers 404 while that is off. Nothing here calls a channel, a bank or Odoo.
Route::group([
    'prefix' => 'admin/accounting/odoo/settlements',
    'as' => 'admin.accounting.odoo.settlements.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs'],
], function () {
    Route::controller(SettlementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('sources', 'open')->name('open');
        Route::get('sources/{source}', 'source')->whereNumber('source')->name('source');
        Route::get('sources/{source}/needs', 'needs')->whereNumber('source')->name('needs');
        Route::get('sources/{source}/example', 'example')->whereNumber('source')->name('example');
        Route::post('sources/{source}', 'change')->whereNumber('source')->name('change');
        Route::post('sources/{source}/file', 'preview')->whereNumber('source')->middleware('throttle:20,1')->name('preview');
        Route::get('sources/{source}/file/{token}', 'look')->whereNumber('source')->whereAlphaNumeric('token')->name('look');
        Route::post('sources/{source}/file/{token}/again', 'again')->whereNumber('source')->whereAlphaNumeric('token')->middleware('throttle:20,1')->name('again');
        Route::post('sources/{source}/file/{token}/take', 'take')->whereNumber('source')->whereAlphaNumeric('token')->name('take');
        Route::post('sources/{source}/interface', 'takeFromTheInterface')->whereNumber('source')->name('from-interface');
        Route::get('statements/{statement}', 'statement')->whereNumber('statement')->name('statement');
        Route::post('statements/{statement}/kind', 'decideKind')->whereNumber('statement')->name('kind');
        Route::post('lines/{line}/repeat', 'decideRepeat')->whereNumber('line')->name('repeat');
        Route::post('statements/{statement}/approve', 'approve')->whereNumber('statement')->name('approve');
        Route::post('statements/{statement}/take-back', 'takeBack')->whereNumber('statement')->name('take-back');
        Route::post('statements/{statement}/payouts', 'announce')->whereNumber('statement')->name('announce');
        Route::post('statements/{statement}/share', 'share')->whereNumber('statement')->name('share');
        Route::post('payouts/{payout}/end', 'endPayout')->whereNumber('payout')->name('end-payout');
    });

    Route::controller(BankLineController::class)->prefix('bank')->as('bank.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'open')->name('open');
        Route::get('{account}', 'account')->whereNumber('account')->name('account');
        Route::post('{account}/file', 'take')->whereNumber('account')->middleware('throttle:20,1')->name('take');
        Route::post('lines/{line}/payout', 'payout')->whereNumber('line')->name('payout');
        Route::post('lines/{line}/fee', 'fee')->whereNumber('line')->name('fee');
        Route::post('lines/{line}/reverse', 'reverse')->whereNumber('line')->name('reverse');
        Route::post('lines/{line}/repeat', 'decideRepeat')->whereNumber('line')->name('repeat');
        Route::post('uses/{use}/take-back', 'takeBack')->whereNumber('use')->name('take-back');
    });
});
