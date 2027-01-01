<?php

namespace App\Providers\Payments;

use App\Http\Controllers\Payment_Methods\ShownPaymentController;
use App\Services\Payments\Doors\Shown\ShowsWhatToPayWith;
use App\Services\Payments\Doors\Shown\WhatTheAttemptKeeps;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: the checkout of the website and the answers the two apps read. */
class DoorsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(ShowsWhatToPayWith::class, WhatTheAttemptKeeps::class);
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/doors.php'));
        Route::middleware('web')->prefix('pay/attempt/{attempt}')->whereUuid('attempt')->controller(ShownPaymentController::class)->group(static function (): void {
            Route::get('state', 'state')->middleware('throttle:60,1,payment-shown')->name('payments.attempt.state');
            Route::post('instead', 'giveInstead')->middleware('throttle:6,1,payment-instead')->name('payments.attempt.instead');
            Route::get('leave', 'leave')->middleware('throttle:60,1,payment-shown')->name('payments.attempt.leave');
        });
    }
}
