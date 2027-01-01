<?php

// Odoo: running costs of a shop. Loaded by App\Providers\Odoo\ExpensesServiceProvider.

use App\Http\Controllers\Admin\Odoo\Expenses\ExpenseActController;
use App\Http\Controllers\Admin\Odoo\Expenses\ExpenseContractController;
use App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController;
use App\Http\Controllers\Admin\Odoo\Expenses\ExpenseReportController;
use App\Http\Controllers\Admin\Odoo\Expenses\ExpenseSettingsController;
use App\Http\Middleware\ExpensesAreSwitchedOn;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'admin/odoo/expenses', 'as' => 'admin.odoo.expenses.', 'middleware' => ['admin', 'actch:admin_panel', 'module:operational_costs']], static function (): void {
    // The one page that answers while everything is off, for whoever may settle it.
    Route::controller(ExpenseSettingsController::class)->prefix('settings')->name('settings.')->group(static function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::post('rules', 'addRule')->name('rules.add');
        Route::delete('rules/{id}', 'dropRule')->whereNumber('id')->name('rules.drop');
        Route::post('budgets', 'budget')->name('budgets.save');
        Route::post('choices', 'choose')->name('choices.save');
    });

    Route::middleware(ExpensesAreSwitchedOn::class)->group(static function (): void {
        Route::controller(ExpenseController::class)->group(static function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('new', 'create')->name('create');
            Route::get('quick', 'create')->name('quick');
            Route::post('/', 'store')->name('store');
            Route::get('export', 'export')->name('export');
            Route::get('import/file', 'template')->name('import.template');
            Route::post('import', 'import')->name('import');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::get('{id}/edit', 'edit')->whereNumber('id')->name('edit');
            Route::get('{id}/statement', 'statement')->whereNumber('id')->name('statement');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
        });

        Route::controller(ExpenseActController::class)->prefix('{id}')->whereNumber('id')->group(static function (): void {
            Route::post('submit', 'submit')->name('submit');
            Route::post('decide', 'decide')->name('decide');
            Route::post('cancel', 'cancel')->name('cancel');
            Route::post('likeness', 'likeness')->name('likeness');
            Route::post('payments', 'pay')->name('pay');
            Route::post('papers', 'addPapers')->name('papers.add');
            Route::get('papers/{paper}', 'paper')->whereNumber('paper')->name('papers.read');
            Route::post('send', 'send')->name('send');
            Route::post('post', 'post')->name('post');
            Route::post('tie', 'tie')->name('tie');
            Route::post('shares/{share}/paper', 'betweenCompanies')->whereNumber('share')->name('shares.paper');
            Route::post('shares/{share}/reckon', 'reckonPaper')->whereNumber('share')->name('shares.reckon');
            Route::post('goods', 'intoGoods')->name('goods.divide');
            Route::delete('goods', 'outOfGoods')->name('goods.take_back');
        });

        Route::get('report', [ExpenseReportController::class, 'index'])->name('report');

        Route::controller(ExpenseContractController::class)->prefix('contracts')->name('contracts.')->middleware(ExpensesAreSwitchedOn::class . ':' . ExpenseSettings::CONTRACTS)->group(static function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('{id}/turn', 'turn')->whereNumber('id')->name('turn');
        });
    });
});
