<?php

namespace App\Services\Payments;

use App\Http\Controllers\Payment_Methods\BkashPaymentController;
use App\Http\Controllers\Payment_Methods\FlutterwaveV3Controller;
use App\Http\Controllers\Payment_Methods\LiqPayController;
use App\Http\Controllers\Payment_Methods\MercadoPagoController;
use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use App\Http\Controllers\Payment_Methods\PaymeraController;
use App\Http\Controllers\Payment_Methods\PaymobController;
use App\Http\Controllers\Payment_Methods\PaypalPaymentController;
use App\Http\Controllers\Payment_Methods\PaystackController;
use App\Http\Controllers\Payment_Methods\PaytabsController;
use App\Http\Controllers\Payment_Methods\PaytmController;
use App\Http\Controllers\Payment_Methods\RazorPayController;
use App\Http\Controllers\Payment_Methods\SslCommerzPaymentController;
use App\Http\Controllers\Payment_Methods\StripePaymentController;

/**
 * Who answers for each gateway when the server asks what became of a payment.
 *
 * Not in it: SenangPay, which has no question that a server can trust the answer of; and MyFatoorah and the pay-later providers, each with a register
 * and a scheduled run of its own (`myfatoorah:reconcile`, `payments:reconcile-bnpl`).
 */
final class GatewaysThatCanBeAsked
{
    /** @var array<string, class-string<SaysWhatBecameOfAPayment>> the key a gateway's payments are stored under => who knows how to ask it */
    public const ALL = [
        'stripe' => StripePaymentController::class,
        'paypal' => PaypalPaymentController::class,
        'paystack' => PaystackController::class,
        'flutterwave' => FlutterwaveV3Controller::class,
        'razor_pay' => RazorPayController::class,
        'paytabs' => PaytabsController::class,
        'paymob_accept' => PaymobController::class,
        'ssl_commerz' => SslCommerzPaymentController::class,
        'bkash' => BkashPaymentController::class,
        'paytm' => PaytmController::class,
        'liqpay' => LiqPayController::class,
        'mercadopago' => MercadoPagoController::class,
        'paymera' => PaymeraController::class,
        'mtn_cash' => MtnCashPaymentController::class,
    ];

    public static function named(string $gateway): ?SaysWhatBecameOfAPayment
    {
        return isset(self::ALL[$gateway]) ? app(self::ALL[$gateway]) : null;
    }
}
