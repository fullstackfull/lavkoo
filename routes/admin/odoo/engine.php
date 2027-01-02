<?php

use App\Http\Controllers\Admin\Odoo\CentreController;
use App\Http\Controllers\Admin\Odoo\ConnectionController;
use App\Http\Controllers\Admin\Odoo\StreamController;
use App\Http\Controllers\Admin\Odoo\TieController;
use App\Http\Controllers\Admin\Odoo\WaitingController;
use App\Http\Middleware\EnsureOdooEngineMigrated;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

// Odoo: connections, scopes, policies, links, outbox and inbox, cursors, the centre itself. Loaded by App\Providers\Odoo\EngineServiceProvider.
// The pages of the books beside them stay where they were, in routes/admin/odoo-accounting.php. Every answer that calls Odoo is a press and has a limit.
Route::group([
    'prefix' => 'admin/accounting/odoo/shops',
    'as' => 'admin.accounting.odoo.shops.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, EnsureOdooEngineMigrated::class, ScopeIntegrationsToStaffCountries::class],
], static function (): void {
    Route::get('/', [CentreController::class, 'index'])->name('index');
    Route::post('turn', [CentreController::class, 'turn'])->middleware(['admin_step_up', 'second_approver:integration_switch'])->name('turn');
    Route::post('settle', [CentreController::class, 'settle'])->middleware('admin_step_up')->name('settle');
    // Stopping asks for nothing but a reason: whoever sees the fault must be able to press it.
    Route::post('stop', [CentreController::class, 'stop'])->name('stop');
    Route::post('stop/{stop}/lift', [CentreController::class, 'lift'])->whereNumber('stop')->middleware('admin_step_up')->name('lift');
    Route::get('trail', [CentreController::class, 'trail'])->name('trail');

    Route::get('connections/new', [ConnectionController::class, 'create'])->name('connections.create');
    Route::post('connections', [ConnectionController::class, 'store'])->middleware(['admin_step_up', 'second_approver:credential_change'])->name('connections.store');
    Route::get('connections/{account}', [ConnectionController::class, 'show'])->whereNumber('account')->name('connections.show');
    Route::post('connections/{account}', [ConnectionController::class, 'update'])->whereNumber('account')->middleware(['admin_step_up', 'second_approver:credential_change'])->name('connections.update');
    Route::delete('connections/{account}', [ConnectionController::class, 'destroy'])->whereNumber('account')->middleware('admin_step_up')->name('connections.destroy');
    Route::post('connections/{account}/look', [ConnectionController::class, 'look'])->whereNumber('account')->middleware('throttle:10,1')->name('connections.look');
    Route::post('connections/{account}/another', [ConnectionController::class, 'acceptAnother'])->whereNumber('account')->middleware(['throttle:10,1', 'admin_step_up'])->name('connections.another');
    Route::post('connections/{account}/writes', [ConnectionController::class, 'letWrite'])->whereNumber('account')->middleware(['admin_step_up', 'second_approver:integration_switch'])->name('connections.writes');
    Route::post('connections/{account}/notices', [ConnectionController::class, 'openNotices'])->whereNumber('account')->middleware('admin_step_up')->name('connections.notices');
    Route::delete('connections/{account}/notices/close', [ConnectionController::class, 'closeNotices'])->whereNumber('account')->name('connections.notices.close');
    Route::post('connections/{account}/streams', [ConnectionController::class, 'addStream'])->whereNumber('account')->name('connections.streams');

    Route::get('streams/{stream}', [StreamController::class, 'show'])->whereNumber('stream')->name('streams.show');
    Route::post('streams/{stream}/open', [StreamController::class, 'open'])->whereNumber('stream')->middleware(['admin_step_up', 'second_approver:integration_switch'])->name('streams.open');
    Route::post('streams/{stream}/company', [StreamController::class, 'nameCompany'])->whereNumber('stream')->middleware('admin_step_up')->name('streams.company');
    Route::post('streams/{stream}/{domain}', [StreamController::class, 'decide'])->whereNumber('stream')->middleware('admin_step_up')->name('streams.decide');
    Route::post('streams/{stream}/{domain}/preview', [StreamController::class, 'preview'])->whereNumber('stream')->middleware('throttle:6,1')->name('streams.preview');
    Route::post('streams/{stream}/{domain}/accept', [StreamController::class, 'accept'])->whereNumber('stream')->middleware('admin_step_up')->name('streams.accept');

    Route::get('ties', [TieController::class, 'index'])->name('ties.index');
    Route::post('ties', [TieController::class, 'store'])->middleware('throttle:20,1')->name('ties.store');
    Route::delete('ties/{tie}', [TieController::class, 'destroy'])->whereNumber('tie')->name('ties.destroy');

    Route::get('waiting', [WaitingController::class, 'index'])->name('waiting.index');
    Route::post('waiting/approvals/{row}', [WaitingController::class, 'approval'])->whereNumber('row')->middleware('admin_step_up')->name('waiting.approval');
    Route::post('waiting/conflicts/{row}', [WaitingController::class, 'conflict'])->whereNumber('row')->name('waiting.conflict');
    Route::post('waiting/unknown/{row}', [WaitingController::class, 'unknown'])->whereNumber('row')->middleware('throttle:20,1')->name('waiting.unknown');
    Route::post('waiting/events/{row}', [WaitingController::class, 'event'])->whereNumber('row')->name('waiting.event');
    Route::post('waiting/heard/{row}', [WaitingController::class, 'heard'])->whereNumber('row')->name('waiting.heard');
});
