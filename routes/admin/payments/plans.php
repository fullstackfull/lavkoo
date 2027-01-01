<?php

use App\Http\Controllers\Admin\Payments\PayPlanDeskController;
use App\Http\Controllers\Admin\Payments\PayPlanGatewayController;
use App\Http\Controllers\Admin\Payments\PayPlanPreviewController;
use App\Http\Middleware\ThePaymentPanelIsReady;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use Illuminate\Support\Facades\Route;

/*
| Payments, the part "plans": what may be paid later under a price. Loaded by its provider in app/Providers/Payments. What a form writes is asked about once more
| in the market it is written for.
*/
Route::middleware(['admin', 'actch:admin_panel', 'module:' . implode(',', array_keys(May::all())), ThePaymentPanelIsReady::class])->group(function () {
    Route::prefix('admin/payments/plans')->name('admin.payments.plans.')->group(function () {
        Route::controller(PayPlanPreviewController::class)->group(function () {
            Route::get('preview', 'show')->name('preview');
            Route::get('preview/frame', 'frame')->name('preview.frame');
            Route::get('preview/answer', 'answer')->middleware('throttle:60,1,pay-plans-preview')->name('preview.answer');
        });
        Route::controller(PayPlanDeskController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('versions/{number}', 'version')->whereNumber('number')->name('version');
            Route::middleware('module:' . May::ORDER_AND_SWITCH)->group(function () {
                Route::post('order', 'order')->name('order');
                Route::post('draft/publish', 'publish')->middleware(['admin_step_up', 'second_approver:integration_switch'])->name('draft.publish');
                Route::post('draft/discard', 'discard')->name('draft.discard');
                Route::post('draft/bring-over', 'bringOver')->name('draft.bring-over');
                Route::post('versions/{number}/back', 'backTo')->whereNumber('number')->name('version.back');
            });
        });
    });

    Route::prefix('admin/payments/gateways/{gateway}/plans')->where(['gateway' => '[a-z0-9_:-]+'])->name('admin.payments.gateways.plans.')
        ->controller(PayPlanGatewayController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('module:' . May::ORDER_AND_SWITCH)->group(function () {
                Route::post('/', 'save')->name('save');
                Route::post('propose', 'propose')->name('propose');
                Route::post('mark', 'mark')->name('mark');
            });
            Route::middleware('module:' . May::APPROVE_LINKS)->group(function () {
                Route::post('papers', 'write')->name('papers.store');
                Route::post('papers/{paper}/approve', 'approve')->whereNumber('paper')->middleware('admin_step_up')->name('papers.approve');
                Route::post('papers/{paper}/revoke', 'revoke')->whereNumber('paper')->name('papers.revoke');
            });
        });
});
