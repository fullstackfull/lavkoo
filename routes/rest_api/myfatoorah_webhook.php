<?php

use App\Http\Controllers\Api\BnplNotificationController;
use App\Http\Controllers\Api\MyFatoorahWebhookController;
use App\Http\Controllers\Api\PaymentAccountWebhookController;
use Illuminate\Support\Facades\Route;

/*
| MyFatoorah webhook (V2).
|
|   POST /api/myfatoorah/webhook
|
| This is the URL to register in the MyFatoorah portal (Integration Settings → Webhook), and it is also
| sent per invoice as IntegrationUrls.Webhook so a freshly configured account notifies us even before
| anyone pastes it into the dashboard.
|
| Deliberately NOT in the `api` middleware group: that group records a per-request telemetry row, and
| these bodies carry a cardholder name and a masked card number. Authentication is the
| `MyFatoorah-Signature` header, checked in the controller. Only a rate limit applies here.
*/
Route::post('myfatoorah/webhook', [MyFatoorahWebhookController::class, 'receive'])
    ->middleware('throttle:myfatoorah-webhooks')
    ->name('myfatoorah.webhook');

/*
| A company's own notification address (D2-09).
|
|   POST /api/payments/account/{account}/webhook
|
| The token in the path names ONE gateway account of ONE company, and the delivery is authenticated with that account's own secret. Nothing is answered
| here until a company has an account with a token (payment_gateway_accounts), so while per-company accounts are off this address resolves no account
| and refuses every request; the platform-wide address above keeps taking every notification exactly as it does today.
|
| Outside the `api` middleware group for the same reason as the address above: that group records a telemetry row per request and these bodies carry a
| cardholder name and a masked card number.
|
| Its own rate limiter, not the platform address': a named limiter's bucket carries its own name, so a storm here no longer spends the allowance of the
| address above, and each company's address has an allowance of its own inside the ceiling for the source address (App\Providers\RouteServiceProvider).
*/
Route::post('payments/account/{account}/webhook', [PaymentAccountWebhookController::class, 'receive'])
    ->middleware('throttle:payment-account-webhooks')
    ->where('account', '[A-Za-z0-9_-]{1,64}')
    ->name('payments.account.webhook');

/*
| A buy-now-pay-later provider's notification address (D2-09).
|
|   POST /api/payments/bnpl/{provider}/notification
|
| **It believes nothing the body says.** The body names which attempt it is about -- `external_identifier`, this
| platform's own key, handed to the provider at the start -- and everything that decides anything is then read back
| from the provider server-to-server. A platform that released orders on the strength of a posted body would release
| one for whatever amount the caller typed.
|
| It is REFUSED, with a flat 404 and no lookup, while `gcc.payments.bnpl.mode` is `off`, which is how it ships, and
| again when no adapter is registered for the named provider -- which is the case for every provider on a shipped
| installation, deliberately: which provider is the owner's Q-09. A signature verifier is written with the adapter,
| against that provider's own documented scheme; the read-back above is what keeps this address from being a way to
| move money before there is one.
|
| Outside the `api` middleware group for the same reason as the two addresses above: that group records a telemetry
| row per request. Its own rate limiter, bucketed per provider and per source address.
*/
Route::post('payments/bnpl/{provider}/notification', [BnplNotificationController::class, 'receive'])
    ->middleware('throttle:bnpl-notifications')
    ->where('provider', '[a-z0-9_-]{1,32}')
    ->name('payments.bnpl.notification');
