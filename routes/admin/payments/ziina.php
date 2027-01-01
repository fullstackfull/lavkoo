<?php

// Payments, the part "ziina". Loaded by its provider in app/Providers/Payments.

use App\Http\Controllers\Payment_Methods\ZiinaPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('payment/ziina/pay', [ZiinaPaymentController::class, 'pay'])->name('ziina.pay');
