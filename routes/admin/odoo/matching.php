<?php

// Odoo: the matching and closing centre. Loaded by App\Providers\Odoo\MatchingServiceProvider.

use App\Http\Controllers\Admin\Odoo\MatchingClosingController;
use App\Http\Controllers\Admin\Odoo\MatchingController;
use App\Http\Controllers\Admin\Odoo\MatchingEventController;
use App\Http\Controllers\Admin\Odoo\MatchingRulesController;
use App\Http\Middleware\NarrowOdooMatchingToStaff;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/accounting/odoo/matching')->name('admin.accounting.odoo.matching.')
    ->middleware(['admin', 'actch:admin_panel', 'module:operational_costs', NarrowOdooMatchingToStaff::class])
    ->group(static function (): void {
        Route::get('/', [MatchingController::class, 'index'])->name('index');
        Route::post('file', [MatchingController::class, 'file'])->middleware('throttle:20,1,odoo_matching_file')->name('file');
        Route::get('record', [MatchingController::class, 'record'])->name('record');
        // A comparison reads every side of every kind. Each limit counts for itself: without a name of its own it would count what the others let through.
        Route::post('{scope}/compare', [MatchingController::class, 'compare'])->whereNumber('scope')->middleware('throttle:4,1,odoo_matching_compare')->name('compare');

        Route::get('events/{event}', [MatchingEventController::class, 'show'])->whereNumber('event')->name('event');
        Route::middleware('throttle:60,1,odoo_matching_say')->group(static function (): void {
            Route::post('events/{event}/again', [MatchingEventController::class, 'again'])->whereNumber('event')->middleware('throttle:12,1,odoo_matching_again')->name('again');
            Route::post('events/{event}/describe', [MatchingEventController::class, 'describe'])->whereNumber('event')->name('describe');
            Route::post('events/{event}/ask', [MatchingEventController::class, 'ask'])->whereNumber('event')->name('ask');
            Route::post('events/{event}/tie', [MatchingEventController::class, 'tie'])->whereNumber('event')->name('tie');
            Route::post('proposals/{proposal}/answer', [MatchingRulesController::class, 'answer'])->whereNumber('proposal')->name('answer');
            Route::post('{scope}/switches', [MatchingRulesController::class, 'switches'])->whereNumber('scope')->name('switches');
            Route::post('{scope}/limits', [MatchingRulesController::class, 'limit'])->whereNumber('scope')->name('limit');
            Route::post('months/{closing}/ask', [MatchingClosingController::class, 'ask'])->whereNumber('closing')->name('months.ask');
        });
        Route::get('rules', [MatchingRulesController::class, 'index'])->name('rules');

        Route::get('months', [MatchingClosingController::class, 'index'])->name('months');
        Route::get('months/{closing}', [MatchingClosingController::class, 'show'])->whereNumber('closing')->name('months.show');
        Route::post('months/{closing}/file', [MatchingClosingController::class, 'file'])->whereNumber('closing')->middleware('throttle:20,1,odoo_matching_file')->name('months.file');
        Route::post('{scope}/months', [MatchingClosingController::class, 'freeze'])->whereNumber('scope')->middleware('throttle:4,1,odoo_matching_freeze')->name('months.freeze');
    });
