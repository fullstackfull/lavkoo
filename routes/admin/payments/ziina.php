<?php

// Payments, the part "ziina". Loaded by its provider in app/Providers/Payments.

use App\Http\Controllers\Payment_Methods\ZiinaPaymentController;
use App\Http\Middleware\EnsureGatewayTakesThisPayment;
use Illuminate\Support\Facades\Route;

Route::get('payment/ziina/pay', [ZiinaPaymentController::class, 'pay'])
    ->middleware(['storefront', 'storefront.session', 'throttle:public-payment-endpoints', EnsureGatewayTakesThisPayment::class])
    ->name('ziina.pay');
