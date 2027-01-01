<?php

use App\Http\Controllers\Admin\Payments\Settlements\SettlementAccountController;
use App\Http\Controllers\Admin\Payments\Settlements\SettlementController;
use App\Http\Controllers\Admin\Payments\Settlements\SettlementDifferenceController;
use App\Http\Controllers\Admin\Payments\Settlements\SettlementReportController;
use Illuminate\Support\Facades\Route;

// Payments, the part "settlements". Loaded by its provider in app/Providers/Payments. Every address is a 404 while the shop does not keep settlements.
Route::prefix('admin/payment-settlements')->as('admin.payment-settlements.')
    ->middleware(['admin', 'actch:admin_panel', 'module:payments_approve_settlements,payments_see_accounts,payments_export'])->group(function (): void {
        Route::get('/', [SettlementController::class, 'index'])->name('index');
        Route::get('report', SettlementReportController::class)->name('report');
        Route::get('payments/{payment}', [SettlementController::class, 'show'])->whereNumber('payment')->name('show');
        Route::post('payments/{payment}/claim', [SettlementDifferenceController::class, 'claim'])->whereNumber('payment')->name('claim');

        Route::get('differences', [SettlementDifferenceController::class, 'index'])->name('differences.index');
        Route::post('differences/{difference}/explain', [SettlementDifferenceController::class, 'explain'])->whereNumber('difference')->name('differences.explain');
        Route::post('differences/{difference}/follow', [SettlementDifferenceController::class, 'follow'])->whereNumber('difference')->name('differences.follow');
        Route::post('differences/{difference}/agree', [SettlementDifferenceController::class, 'agree'])->whereNumber('difference')->name('differences.agree');
        Route::post('differences/{difference}/doubt', [SettlementDifferenceController::class, 'doubt'])->whereNumber('difference')->name('differences.doubt');

        Route::get('accounts', [SettlementAccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{account}', [SettlementAccountController::class, 'show'])->whereNumber('account')->name('accounts.show');
        Route::get('accounts/{account}/rules', [SettlementAccountController::class, 'create'])->whereNumber('account')->name('profiles.create');
        Route::post('accounts/{account}/rules', [SettlementAccountController::class, 'store'])->whereNumber('account')->name('profiles.store');

        Route::get('rules/{profile}', [SettlementAccountController::class, 'edit'])->whereNumber('profile')->name('profiles.edit');
        Route::post('rules/{profile}', [SettlementAccountController::class, 'update'])->whereNumber('profile')->name('profiles.update');
        Route::post('rules/{profile}/again', [SettlementAccountController::class, 'startFrom'])->whereNumber('profile')->name('profiles.again');
        Route::post('rules/{profile}/propose', [SettlementAccountController::class, 'propose'])->whereNumber('profile')->name('profiles.propose');
        Route::post('rules/{profile}/approve', [SettlementAccountController::class, 'approve'])->whereNumber('profile')->middleware('admin_step_up')->name('profiles.approve');
        Route::post('rules/{profile}/send-back', [SettlementAccountController::class, 'sendBack'])->whereNumber('profile')->name('profiles.send-back');
        Route::post('rules/{profile}/end', [SettlementAccountController::class, 'end'])->whereNumber('profile')->name('profiles.end');
        Route::post('rules/{profile}/close', [SettlementAccountController::class, 'closeUntil'])->whereNumber('profile')->middleware('admin_step_up')->name('profiles.close');
    });
