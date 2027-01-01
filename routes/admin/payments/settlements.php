<?php

use App\Http\Controllers\Admin\Payments\Settlements\SettlementAccountController;
use App\Http\Controllers\Admin\Payments\Settlements\SettlementController;
use App\Http\Controllers\Admin\Payments\Settlements\SettlementDifferenceController;
use Illuminate\Support\Facades\Route;

// Payments, the part "settlements". Loaded by its provider in app/Providers/Payments. Every address is a 404 while the shop does not keep settlements.
Route::prefix('admin/payment-settlements')->as('admin.payment-settlements.')
    ->middleware(['admin', 'actch:admin_panel', 'module:payments_approve_settlements,payments_see_accounts,payments_export'])->group(function (): void {
        Route::controller(SettlementController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('payments/{payment}', 'show')->whereNumber('payment')->name('show');
        });
        Route::controller(SettlementDifferenceController::class)->prefix('differences')->as('differences.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('{difference}/explain', 'explain')->whereNumber('difference')->name('explain');
            Route::post('{difference}/agree', 'agree')->whereNumber('difference')->name('agree');
            Route::post('{difference}/doubt', 'doubt')->whereNumber('difference')->name('doubt');
        });
        Route::controller(SettlementAccountController::class)->group(function (): void {
            Route::get('accounts', 'index')->name('accounts.index');
            Route::get('accounts/{account}', 'show')->whereNumber('account')->name('accounts.show');
            Route::get('accounts/{account}/rules', 'create')->whereNumber('account')->name('profiles.create');
            Route::post('accounts/{account}/rules', 'store')->whereNumber('account')->name('profiles.store');
            Route::prefix('rules/{profile}')->whereNumber('profile')->as('profiles.')->group(function (): void {
                Route::get('/', 'edit')->name('edit');
                Route::post('/', 'update')->name('update');
                Route::post('again', 'startFrom')->name('again');
                Route::post('propose', 'propose')->name('propose');
                Route::post('approve', 'approve')->middleware('admin_step_up')->name('approve');
                Route::post('send-back', 'sendBack')->name('send-back');
                Route::post('end', 'end')->name('end');
                Route::post('close', 'closeUntil')->middleware('admin_step_up')->name('close');
            });
        });
    });
