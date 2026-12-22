<?php

use App\Http\Controllers\Admin\Accounting\OdooConnectionController;
use App\Http\Controllers\Admin\Accounting\OdooMappingController;
use App\Http\Controllers\Admin\Accounting\OdooOutboxController;
use App\Http\Controllers\Admin\Accounting\OdooReconciliationController;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use Illuminate\Support\Facades\Route;

/*
| Odoo accounting: the connection, the chart-of-accounts mapping, and the posting outbox.
|
| **Odoo is not a sales channel.** It is where the cost ledger's settled figures go, so these screens sit behind the
| `operational_costs` module rather than `sales_channels`, and `odoo` is deliberately absent from the `SalesChannel` enum: it can
| never appear as a source of sales or orders.
|
| Everything that touches Odoo is a POST — a link on another site cannot trigger one — and is rate limited. The connection test
| and the mapping screens READ only; the one write in the whole integration is creating a draft journal entry, which is behind
| its own switch and a recorded approval and is reached from the outbox.
|
| The Odoo tables are their own migration and are NOT required by the sales-channel module, so each screen checks for them and
| explains rather than failing on a missing table.
*/
Route::group([
    'prefix' => 'admin/accounting/odoo',
    'as' => 'admin.accounting.odoo.',
    // ScopeIntegrationsToStaffCountries (G1-12): there is ONE Odoo instance, one connection, one chart of accounts and one outbox, and
    // none of it can be told apart by market -- so an employee restricted to a market is refused these screens instead of being shown the
    // platform's own integration. Every action is registered `unavailable` in StaffIntegrationRoutes, and an UNRESTRICTED employee reaches
    // all of them exactly as before: the middleware returns before it reads a rule when nothing narrows the request.
    'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs', EnsureSalesChannelsMigrated::class, ScopeIntegrationsToStaffCountries::class],
], function () {
    Route::get('/', [OdooConnectionController::class, 'index'])->name('index');
    // Where the instance is and who signs in to it, and the key they sign in with. Both ask again (G-14): the stored key is sent to the
    // address the first one names, so changing the address is as much a change of the credential as changing the key.
    Route::post('settings', [OdooConnectionController::class, 'settings'])->middleware(['admin_step_up', 'second_approver:credential_change'])->name('settings');
    Route::post('key', [OdooConnectionController::class, 'key'])->middleware(['admin_step_up', 'second_approver:credential_change'])->name('key');
    // Reads the instance: its version, its models, its journal-entry fields, its company. Rate limited because it is several
    // calls to somebody else's server.
    Route::post('test', [OdooConnectionController::class, 'test'])->middleware('throttle:10,1')->name('test');

    // ---- the chart of accounts, and what each of our facts means in it -------------------------------------------
    Route::get('mapping', [OdooMappingController::class, 'index'])->name('mapping.index');
    // Reads the chart. A POST a person presses, because it is several calls to somebody else's server.
    Route::post('mapping/read', [OdooMappingController::class, 'read'])->middleware('throttle:6,1')->name('mapping.read');
    Route::post('mapping', [OdooMappingController::class, 'store'])->name('mapping.store');
    // Saving is not approving: until a mapping is approved the builder refuses the component by name.
    Route::post('mapping/{mapping}/approve', [OdooMappingController::class, 'approve'])->whereNumber('mapping')->name('mapping.approve');
    Route::post('mapping/{mapping}/unapprove', [OdooMappingController::class, 'unapprove'])->whereNumber('mapping')->name('mapping.unapprove');
    Route::delete('mapping/{mapping}', [OdooMappingController::class, 'destroy'])->whereNumber('mapping')->name('mapping.destroy');

    // ---- the outbox, and the rows waiting for a person -----------------------------------------------------------
    Route::get('outbox', [OdooOutboxController::class, 'index'])->name('outbox.index');
    Route::post('outbox/drain', [OdooOutboxController::class, 'drain'])->middleware('throttle:4,1')->name('outbox.drain');
    // The two ways a person may end a `needs_review` row, and the only two: Odoo has it (with its id), or it is not there.
    Route::post('outbox/{row}/found', [OdooOutboxController::class, 'found'])->whereNumber('row')->name('outbox.found');
    Route::post('outbox/{row}/closed', [OdooOutboxController::class, 'closed'])->whereNumber('row')->name('outbox.closed');

    // ---- three books for one period, and the differences left showing --------------------------------------------
    Route::get('reconciliation', [OdooReconciliationController::class, 'index'])->name('reconciliation.index');
    // Reads all three and writes only its own report rows. No difference is ever closed from here, and there is no button that
    // would: a row that agreed with one figure would be agreeing with whichever this code happened to trust.
    Route::post('reconciliation', [OdooReconciliationController::class, 'build'])->middleware('throttle:4,1')->name('reconciliation.build');
});
