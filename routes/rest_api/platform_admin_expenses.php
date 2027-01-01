<?php

use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ExpenseController;
use App\Http\Middleware\ExpensesAreSwitchedOn;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Illuminate\Support\Facades\Route;

/*
 * The expenses for the management app, under the rules of every other part of its API (docs/gcc/GCC-20-PLATFORM-ADMIN-API.md, sections 5a to 5d). Who asks is settled first, as
 * everywhere in it; then they are not there while the switch of the phone is off.
 */
$whileOn = ExpensesAreSwitchedOn::class . ':' . ExpenseSettings::PHONE;

Route::prefix('platform-admin/v1')->middleware(['platform_admin', 'platform_admin_auth', 'platform_admin_level:2'])->name('platform_admin.expenses.')->group(function () use ($whileOn) {
    Route::middleware(['platform_admin_can:expenses', $whileOn, 'platform_admin_language'])->controller(ExpenseController::class)->group(function () {
        Route::get('expenses-desk', 'desk')->name('desk');
        Route::get('expenses', 'index')->name('view');
        Route::get('expenses/{id}', 'show')->whereNumber('id')->name('one');
        Route::get('expenses/{id}/papers/{paper}', 'paper')->whereNumber(['id', 'paper'])->name('paper');
    });
    Route::controller(ExpenseController::class)->group(function () use ($whileOn) {
        Route::post('expenses', 'store')->middleware(['platform_admin_can:expense_entry', $whileOn, 'platform_admin_step_up', 'platform_admin_act_limit'])->name('write');
        Route::post('expenses/{id}/papers', 'addPapers')->whereNumber('id')->middleware(['platform_admin_can:expense_entry', $whileOn, 'platform_admin_step_up', 'platform_admin_act_limit'])->name('papers');
        Route::post('expenses/{id}/submit', 'submit')->whereNumber('id')->middleware(['platform_admin_can:expense_entry', $whileOn, 'platform_admin_step_up', 'platform_admin_act_limit'])->name('submit');
        Route::post('expenses/{id}/decision', 'decide')->whereNumber('id')->middleware(['platform_admin_can:expense_approval', $whileOn, 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('decide');
        Route::post('expenses/{id}/payments', 'pay')->whereNumber('id')->middleware(['platform_admin_can:expense_payments', $whileOn, 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('pay');
    });
});
