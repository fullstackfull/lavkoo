<?php

use App\Http\Controllers\Admin\Storefront\MarketRegisterController;
use App\Http\Controllers\Admin\Storefront\MarketSetupController;
use App\Http\Controllers\Admin\Storefront\MultiCountryModeController;
use App\Http\Controllers\Admin\Storefront\StorefrontDefaultController;
use App\Http\Controllers\Admin\Storefront\StorefrontLegalTextController;
use App\Http\Controllers\Admin\Storefront\StorefrontLifecycleController;
use App\Http\Middleware\EnsureStorefrontPermission;
use App\Services\Markets\MarketConfirmations;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\Route;

/*
| The storefronts of the platform in the admin panel (I2-03, I2-11): where a storefront is marked ready, activated, paused and resumed, and where its legal texts are written,
| approved, published and revoked.
|
| The list of storefronts is open to an admin whose role holds any one of the three storefront permissions (StorefrontPermissionService), the legal texts of a storefront to one who
| writes or approves them, and every step needs its own: the lifecycle, writing a text, and approving or publishing it. The master admin holds all of them and no other role holds any until it is granted in the role form. The screens work while
| GCC_STOREFRONTS_ENABLED is off, as the console commands do, because a storefront is prepared before it is switched on. Every POST has a throttle bucket of its own.
*/
Route::group([
    'prefix' => 'admin/storefronts',
    'as' => 'admin.storefronts.',
    'middleware' => ['admin', 'actch:admin_panel'],
], function () {
    Route::get('/', [StorefrontLifecycleController::class, 'index'])->middleware(EnsureStorefrontPermission::for(...array_keys(StorefrontPermissionService::all())))->name('index');

    Route::get('{country}/legal-texts', [StorefrontLegalTextController::class, 'index'])
        ->where('country', '[A-Za-z]{2}')
        ->middleware(EnsureStorefrontPermission::for(StorefrontPermissionService::LEGAL_WRITE, StorefrontPermissionService::LEGAL_APPROVE))
        ->name('legal-texts.index');

    /*
     * The register of markets and the setup of one (F-042, F-043): read by whoever reads the storefronts; described, retired and taken back by whoever holds the
     * lifecycle, because a market that is not described cannot be opened; its company and its tax by whoever writes its legal side, and their approval by
     * whoever approves it. What takes a market away, brings it back, opens a way to pay there or gives it a warehouse and wallets of its own asks for the password and for a second person where the shop's
     * policy does, as opening the market itself does.
     */
    Route::prefix('{country}/market')->where(['country' => '[A-Za-z]{2}', 'kind' => implode('|', MarketConfirmations::KINDS)])->as('markets.')->group(function () {
        Route::get('{step?}', [MarketRegisterController::class, 'show'])->where('step', '[a-z_]+')->middleware(EnsureStorefrontPermission::for(...array_keys(StorefrontPermissionService::all())))->name('setup');

        Route::middleware([EnsureStorefrontPermission::for(StorefrontPermissionService::LIFECYCLE), 'throttle:30,1,storefront-market'])->group(function () {
            Route::post('/', [MarketRegisterController::class, 'update'])->name('update');

            Route::middleware(['admin_step_up', 'second_approver:store_switch'])->group(function () {
                Route::post('retire', [MarketRegisterController::class, 'retire'])->name('retire');
                Route::post('restore', [MarketRegisterController::class, 'restore'])->name('restore');
                Route::post('delete', [MarketRegisterController::class, 'delete'])->name('delete');
                Route::post('warehouse', [MarketSetupController::class, 'makeShelf'])->name('warehouse');
                Route::post('balances', [MarketSetupController::class, 'openBalances'])->name('balances');
                Route::post('confirmations/{kind}', [MarketSetupController::class, 'confirm'])->name('confirm');
                Route::post('confirmations/{kind}/withdraw', [MarketSetupController::class, 'withdrawConfirmation'])->name('confirm.withdraw');
            });
        });

        Route::middleware([EnsureStorefrontPermission::for(StorefrontPermissionService::LEGAL_WRITE), 'throttle:60,1,storefront-legal-write'])->group(function () {
            Route::post('company', [MarketSetupController::class, 'writeCompany'])->name('company');
            Route::post('tax', [MarketSetupController::class, 'writeTax'])->name('tax');
        });

        Route::middleware([EnsureStorefrontPermission::for(StorefrontPermissionService::LEGAL_APPROVE), 'throttle:30,1,storefront-legal-approve', 'admin_step_up'])->group(function () {
            Route::post('tax/approve', [MarketSetupController::class, 'approveTax'])->name('tax.approve');
            Route::post('legal-review', [MarketSetupController::class, 'recordLegalReview'])->name('legal-review');
        });
    });
    Route::get('markets', [MarketRegisterController::class, 'index'])->middleware(EnsureStorefrontPermission::for(...array_keys(StorefrontPermissionService::all())))->name('markets.index');
    Route::middleware(EnsureStorefrontPermission::for(StorefrontPermissionService::LIFECYCLE))->group(function () {
        Route::get('markets/new', [MarketRegisterController::class, 'create'])->name('markets.create');
        Route::post('markets', [MarketRegisterController::class, 'store'])->middleware('throttle:30,1,storefront-market')->name('markets.store');
    });

    // Each step asks for its reason in words, and, where the shop's policy says so, waits for a second person who holds the lifecycle of that
    // country (G-14). `second_approver` reads one setting and lets the step through while that policy is off, which is how it ships.
    Route::middleware([
        EnsureStorefrontPermission::for(StorefrontPermissionService::LIFECYCLE),
        'throttle:30,1,storefront-lifecycle',
        'second_approver:store_switch',
    ])->where(['country' => '[A-Za-z]{2}'])->group(function () {
        Route::post('{country}/ready', [StorefrontLifecycleController::class, 'markReady'])->name('ready');
        Route::post('{country}/activate', [StorefrontLifecycleController::class, 'activate'])->name('activate');
        Route::post('{country}/pause', [StorefrontLifecycleController::class, 'pause'])->name('pause');
        Route::post('{country}/resume', [StorefrontLifecycleController::class, 'resume'])->name('resume');
    });

    /*
     * I2-17: moving the platform's DEFAULT storefront. Its own permission, because the act is of a different size from stopping one
     * market -- it changes which market every visitor who names none is served -- and it also asks the employee to prove who they are
     * again, for the reason the legal publish and revoke do: a panel session may be hours old, and this is the platform's front door.
     * Inert while `gcc.staff.step_up.enabled` is off, which is how it ships; the forms carry the field.
     */
    Route::middleware([
        EnsureStorefrontPermission::for(StorefrontPermissionService::DEFAULT_STOREFRONT),
        'throttle:10,1,storefront-default',
        'admin_step_up',
        'second_approver:store_switch',
    ])->group(function () {
        Route::post('{country}/default', [StorefrontDefaultController::class, 'change'])->where('country', '[A-Za-z]{2}')->name('default.change');
        Route::post('default/withdraw', [StorefrontDefaultController::class, 'withdraw'])->name('default.withdraw');

        // Whether there is more than one country at all is of the same size as which of them comes first, so it asks for the same.
        Route::post('several-countries/on', [MultiCountryModeController::class, 'turnOn'])->name('several-countries.on');
        Route::post('several-countries/off', [MultiCountryModeController::class, 'turnOff'])->name('several-countries.off');
    });

    Route::middleware([EnsureStorefrontPermission::for(StorefrontPermissionService::LEGAL_WRITE), 'throttle:60,1,storefront-legal-write'])->group(function () {
        Route::post('{country}/legal-texts', [StorefrontLegalTextController::class, 'draft'])->where('country', '[A-Za-z]{2}')->name('legal-texts.draft');
        Route::post('legal-texts/{text}/new-version', [StorefrontLegalTextController::class, 'newVersion'])->whereNumber('text')->name('legal-texts.new-version');
        Route::post('legal-texts/{text}/edit', [StorefrontLegalTextController::class, 'edit'])->whereNumber('text')->name('legal-texts.edit');
        Route::post('legal-texts/{text}/discard', [StorefrontLegalTextController::class, 'discard'])->whereNumber('text')->name('legal-texts.discard');
    });

    Route::middleware([EnsureStorefrontPermission::for(StorefrontPermissionService::LEGAL_APPROVE), 'throttle:30,1,storefront-legal-approve'])->whereNumber('text')->group(function () {
        Route::post('legal-texts/{text}/approve', [StorefrontLegalTextController::class, 'approve'])->name('legal-texts.approve');

        // PUBLISHING and REVOKING also ask the employee to prove who they are again (I2-03, GCC-20 level 3). Those two are the steps that
        // change what every customer of a market is bound by -- one puts a text into force, the other takes the text in force away and
        // can leave a market with none, which stops it selling -- and they are carried out on the strength of a panel session that may be
        // hours old. APPROVING is deliberately not among them: it is already the second person's act (a text may not be approved by its
        // own author), so the dual control this criterion also names is what guards it, and asking twice for the same step buys nothing.
        //
        // Inert while `gcc.staff.step_up.enabled` is off, which is how it ships. This screen's publish and revoke forms carry the field
        // (`<x-k.step-up />`), as every form that posts to an address with this middleware does.
        Route::middleware('admin_step_up')->group(function () {
            Route::post('legal-texts/{text}/publish', [StorefrontLegalTextController::class, 'publish'])->name('legal-texts.publish');
            Route::post('legal-texts/{text}/revoke', [StorefrontLegalTextController::class, 'revoke'])->name('legal-texts.revoke');
        });
    });
});
