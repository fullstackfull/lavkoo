<?php

// Payments, the part "local-gateways". Loaded by its provider in app/Providers/Payments.

use App\Http\Controllers\Payment_Methods\MtnCashCodeController;
use App\Http\Middleware\EnsureGatewayTakesThisPayment;
use Illuminate\Support\Facades\Route;

// The page of the code for a payment the engine started through MTN Cash. It is a family of its own, because /payment/mtn-cash answers only while the
// platform's one MTN terminal is switched on, and this page belongs to the account of its attempt. Each code costs a message, so few are sent in a minute.
Route::group([
    'prefix' => 'payment/mtn-cash-code/{payment}',
    'as' => 'mtn-cash.code',
    'controller' => MtnCashCodeController::class,
    'middleware' => ['storefront', 'storefront.session', 'throttle:public-payment-endpoints', EnsureGatewayTakesThisPayment::class],
], function () {
    Route::get('/', 'show')->whereUuid('payment');
    Route::post('send', 'send')->name('.send')->whereUuid('payment')->middleware('throttle:5,1');
    Route::post('confirm', 'confirm')->name('.confirm')->whereUuid('payment')->middleware('throttle:10,1');
});
