<?php

use App\Http\Controllers\Api\EntrustedNoticeController;
use App\Http\Controllers\Api\FulfillmentWebhookController;
use App\Http\Controllers\Api\OtoNotificationController;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use Illuminate\Support\Facades\Route;

/*
| Provider fulfillment webhooks (Torod Point / LogesTechs).
|
|   POST /api/fulfillment-webhooks/torod-point/{secret}/lastmile      delivery lifecycle
|   POST /api/fulfillment-webhooks/torod-point/{secret}/fulfillment   warehouse picked / packed
|
|   POST /api/fulfillment-webhooks/oto/{account}/{type}              OTO, signed; the account in it is public
|   POST /api/fulfillment-webhooks/entrusted/{account}                  a company spoken to directly, unsigned: it only makes the shop ask that company
|
| Deliberately NOT in the `api` middleware group: that group records a per-request telemetry row, and the
| URL of this route carries a secret. Only a rate limit applies; authentication is in the controller.
*/

Route::post('fulfillment-webhooks/oto/{account}/{type}', [OtoNotificationController::class, 'receive'])
    ->where('account', '[A-Za-z0-9]{20,40}')
    ->whereIn('type', OtoNotifications::KINDS)
    ->middleware('throttle:fulfillment-webhooks')
    ->name('fulfillment.webhooks.oto');

Route::post('fulfillment-webhooks/entrusted/{account}', [EntrustedNoticeController::class, 'receive'])
    ->where('account', '[A-Za-z0-9]{20,40}')
    ->middleware('throttle:fulfillment-webhooks')
    ->name('fulfillment.webhooks.entrusted');

Route::post('fulfillment-webhooks/{provider}/{secret}/{type}', [FulfillmentWebhookController::class, 'receive'])
    ->whereIn('type', ['lastmile', 'fulfillment'])
    ->middleware('throttle:fulfillment-webhooks')
    ->name('fulfillment.webhooks.receive');
