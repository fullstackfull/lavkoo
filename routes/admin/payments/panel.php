<?php

use App\Http\Controllers\Admin\Payments\CollectionPaperController;
use App\Http\Controllers\Admin\Payments\ContractController;
use App\Http\Controllers\Admin\Payments\GatewayController;
use App\Http\Controllers\Admin\Payments\GatewayListController;
use App\Http\Controllers\Admin\Payments\GatewayMoveController;
use App\Http\Controllers\Admin\Payments\GatewayPlacesController;
use App\Http\Controllers\Admin\Payments\MerchantAccountController;
use App\Http\Controllers\Admin\Payments\MoneyPutAsideController;
use App\Http\Controllers\Admin\Payments\PaymentPreviewController;
use App\Http\Controllers\Admin\Payments\ProvedCountryController;
use App\Http\Controllers\Admin\Payments\RefundForAPersonController;
use App\Http\Controllers\Admin\Payments\SettingsDraftController;
use App\Http\Controllers\Admin\Payments\SettingsHistoryController;
use App\Http\Controllers\Admin\Payments\UnansweredPaymentController;
use App\Http\Middleware\ThePaymentPanelIsReady;
use App\Http\Requests\Admin\Payments\GatewaySectionRequest;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use Illuminate\Support\Facades\Route;

/*
| The gateways of paying: their accounts, markets, order and history. Any of the permissions of paying opens the pages; what a form writes is asked about once
| more in every market it is felt in (App\Services\Payments\Panel\SettingsGuard).
*/
Route::prefix('admin/payments/gateways')->name('admin.payments.gateways.')
    ->middleware(['admin', 'actch:admin_panel', 'module:' . implode(',', array_keys(May::all()))])
    ->group(function () {
        Route::get('/', [GatewayListController::class, 'index'])->name('index');
        Route::post('switch', [GatewayListController::class, 'turn'])->middleware(['module:' . May::ORDER_AND_SWITCH, 'admin_step_up', 'second_approver:integration_switch'])->name('switch');

        Route::middleware(ThePaymentPanelIsReady::class)->group(function () {
            Route::get('places', [GatewayPlacesController::class, 'index'])->name('places');
            Route::post('places', [GatewayPlacesController::class, 'save'])->middleware('module:' . May::ORDER_AND_SWITCH)->name('places.save');
            Route::get('copy', [GatewayPlacesController::class, 'copying'])->name('copying');
            Route::post('copy', [GatewayPlacesController::class, 'copy'])->middleware('module:' . May::ORDER_AND_SWITCH)->name('copy');
            Route::get('preview', PaymentPreviewController::class)->name('preview');

            Route::get('draft', [SettingsDraftController::class, 'show'])->name('draft');
            Route::middleware('module:' . May::ORDER_AND_SWITCH . ',' . May::APPROVE_LINKS)->group(function () {
                Route::post('draft/publish', [SettingsDraftController::class, 'publish'])->middleware(['admin_step_up', 'second_approver:integration_switch'])->name('draft.publish');
                Route::post('draft/bring-over', [SettingsDraftController::class, 'bringOver'])->name('draft.bring-over');
                Route::post('draft/discard', [SettingsDraftController::class, 'discard'])->name('draft.discard');
                Route::post('history/{version}/back', [SettingsHistoryController::class, 'back'])->whereNumber('version')->name('history.back');
            });
            Route::get('history/{version?}', [SettingsHistoryController::class, 'index'])->whereNumber('version')->name('history');

            Route::prefix('accounts')->name('accounts.')->controller(MerchantAccountController::class)->group(function () {
                Route::middleware(['module:' . May::CHANGE_KEYS, 'admin_step_up', 'second_approver:credential_change'])->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::post('{account}', 'update')->whereNumber('account')->name('update');
                });
                Route::post('{account}/confirm', 'confirm')->whereNumber('account')->middleware(['module:' . May::APPROVE_LINKS, 'admin_step_up'])->name('confirm');
                Route::post('{account}/check', 'check')->whereNumber('account')->middleware(['module:' . May::CHANGE_KEYS, 'throttle:12,1,payment-account-check'])->name('check');
                Route::post('{account}/paper', [CollectionPaperController::class, 'store'])->whereNumber('account')->middleware('module:' . May::APPROVE_LINKS)->name('paper');
                Route::get('{account}/stop', 'stopping')->whereNumber('account')->name('stopping');
                // A stop is never kept waiting for a password: it only takes away.
                Route::post('{account}/stop', 'stop')->whereNumber('account')->middleware('module:' . May::ORDER_AND_SWITCH)->name('stop');
            });

            Route::controller(ContractController::class)->group(function () {
                Route::get('{gateway}/contract', 'create')->where('gateway', '[a-z0-9_-]+')->middleware('module:' . May::CHANGE_KEYS)->name('contract.new');
                Route::get('accounts/{account}/contract', 'show')->whereNumber('account')->name('accounts.contract');
                Route::post('accounts/{account}/contract', 'update')->whereNumber('account')->middleware(['module:' . May::CHANGE_KEYS, 'admin_step_up', 'second_approver:credential_change'])->name('accounts.contract.write');
            });

            Route::controller(ProvedCountryController::class)->group(function () {
                Route::get('{gateway}/countries', 'index')->where('gateway', '[a-z0-9_-]+')->name('countries');
                Route::middleware('module:' . May::APPROVE_LINKS)->group(function () {
                    Route::post('{gateway}/countries', 'propose')->where('gateway', '[a-z0-9_-]+')->name('countries.propose');
                    Route::post('{gateway}/countries/close', 'takeBack')->where('gateway', '[a-z0-9_-]+')->name('countries.close');
                    Route::post('countries/{proposal}/approve', 'approve')->whereNumber('proposal')->middleware('admin_step_up')->name('countries.approve');
                    Route::post('countries/{proposal}/drop', 'drop')->whereNumber('proposal')->name('countries.drop');
                });
            });

            Route::prefix('papers')->name('papers.')->controller(CollectionPaperController::class)->middleware('module:' . May::APPROVE_LINKS)->group(function () {
                Route::post('{paper}/approve', 'approve')->whereNumber('paper')->middleware('admin_step_up')->name('approve');
                Route::post('{paper}/revoke', 'revoke')->whereNumber('paper')->name('revoke');
            });

            Route::controller(UnansweredPaymentController::class)->middleware('module:' . May::END_ATTEMPTS)->group(function () {
                Route::get('unanswered', 'index')->name('unanswered');
                Route::post('unanswered/{attempt}/end', 'end')->whereUuid('attempt')->middleware('admin_step_up')->name('unanswered.end');
            });

            Route::controller(MoneyPutAsideController::class)->middleware('module:' . May::END_ATTEMPTS)->group(function () {
                Route::get('put-aside', 'index')->name('put-aside');
                Route::post('put-aside/{attempt}', 'write')->whereUuid('attempt')->name('put-aside.write');
                Route::post('put-aside/decisions/{decision}/agree', 'agree')->whereNumber('decision')->middleware('admin_step_up')->name('put-aside.agree');
                Route::post('put-aside/decisions/{decision}/drop', 'drop')->whereNumber('decision')->name('put-aside.drop');
            });

            Route::controller(RefundForAPersonController::class)->middleware('module:' . May::REFUND)->group(function () {
                Route::get('refunds', 'index')->name('refunds');
                Route::post('refunds/{refund}/close', 'close')->whereUuid('refund')->middleware('admin_step_up')->name('refunds.close');
            });

            Route::prefix('{gateway}/move')->where(['gateway' => '[a-z0-9_-]+'])->controller(GatewayMoveController::class)->group(function () {
                Route::get('/', 'show')->name('move');
                Route::middleware(['module:' . May::APPROVE_LINKS, 'admin_step_up', 'second_approver:integration_switch'])->group(function () {
                    Route::post('/', 'move')->name('move.do');
                    Route::post('back', 'takeBack')->name('move.back');
                });
            });

            Route::get('{gateway}', [GatewayController::class, 'show'])->where('gateway', '[a-z0-9_-]+')->name('show');
            Route::post('{gateway}/{section}', [GatewayController::class, 'save'])
                ->where('gateway', '[a-z0-9_-]+')->whereIn('section', GatewaySectionRequest::SECTIONS)
                ->middleware('module:' . May::ORDER_AND_SWITCH . ',' . May::APPROVE_LINKS)->name('save');
        });
    });
