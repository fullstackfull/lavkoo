<?php

use App\Http\Controllers\Api\PaymentNotificationController;
use App\Services\Payments\Engine\NotificationAddress;
use Illuminate\Support\Facades\Route;

/*
| The notification address of one account of one company, for every gateway with a connector (docs/payments/gateways.md).
|
| Outside the `api` middleware group, as the older addresses of notifications are: that group records a telemetry row for every request. Each account has an
| allowance of its own inside the ceiling for the source address.
*/
Route::post('payments/notifications/{gateway}/{account}', [PaymentNotificationController::class, 'receive'])
    ->middleware('throttle:payment-account-webhooks')
    ->where(['gateway' => '[a-z0-9_]{1,64}', 'account' => '[A-Za-z0-9_-]{1,64}'])
    ->name(NotificationAddress::ROUTE);
