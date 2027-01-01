<?php

namespace App\Traits;

use App\Exceptions\PaymentNamesNoCurrencyException;
use App\Services\Checkout\WaysToPay;
use App\Services\Payments\ConfirmedGatewayPolicy;
use App\Services\Payments\Engine\DoorOfAPayment;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Storefront\GatewayCurrencyPolicy;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontPaymentMethods;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Foundation\Application;
use InvalidArgumentException;
use App\Models\PaymentRequest;
use App\Services\Payments\PaymentGatewayCatalog;

trait Payment
{
    public static function generate_link(object $payer, object $payment_info, object $receiver): Application|bool|string|UrlGenerator|\Illuminate\Contracts\Foundation\Application
    {
        if ($payment_info->getPaymentAmount() <= 0) {
            throw new InvalidArgumentException(translate('Payment amount can not be 0'));
        }

        if (!is_array($payment_info->getAdditionalData())) {
            throw new InvalidArgumentException(translate('Additional data should be in a valid array'));
        }

        // Written the one way every reader of it expects, once and before anything judges it, so that what is judged is what is stored and what the
        // gateway is told. An amount in no currency is refused here, where no payment has been written yet (axis-d:811).
        $currencyCode = strtoupper(trim((string) $payment_info->getCurrencyCode()));
        if ($currencyCode === '') {
            throw new PaymentNamesNoCurrencyException();
        }

        app(StorefrontPaymentMethods::class)->assertNotSwitchedOff(method: StorefrontPaymentMethods::DIGITAL_PAYMENT);

        // Where assignments govern this gateway in this market the one choice answers for it, account, currency and limits together, and the settings
        // of before are not asked (docs/payments/PROGRAM.md, rule 11). Everywhere else nothing is different.
        $door = app(DoorOfAPayment::class);
        $isGoverned = $door->governs(gateway: (string) $payment_info->getPaymentMethod(), additionalData: $payment_info->getAdditionalData());
        $door->assertNotStopped(gateway: (string) $payment_info->getPaymentMethod(), additionalData: $payment_info->getAdditionalData());
        app(WaysToPay::class)->assertIsOpen(method: $isGoverned ? StorefrontPaymentMethods::DIGITAL_PAYMENT : (string) $payment_info->getPaymentMethod());

        if (!$isGoverned) {
            $door->assertNotHidden(gateway: (string) $payment_info->getPaymentMethod(), currency: $currencyCode, additionalData: $payment_info->getAdditionalData());
            app(GatewayCurrencyPolicy::class)->assertAcceptable(gateway: (string) $payment_info->getPaymentMethod(), currencyCode: $currencyCode);
            app(ConfirmedGatewayPolicy::class)->assertConfirmed(gateway: (string) $payment_info->getPaymentMethod(), currencyCode: $currencyCode);
        }

        $payment = new PaymentRequest();
        $payment->payment_amount = $payment_info->getPaymentAmount();
        $payment->success_hook = $payment_info->getSuccessHook();
        $payment->failure_hook = $payment_info->getFailureHook();
        $payment->payer_id = $payment_info->getPayerId();
        $payment->receiver_id = $payment_info->getReceiverId();
        $payment->currency_code = $currencyCode;
        $payment->payment_method = $payment_info->getPaymentMethod();
        $additionalData = PaymentStorefront::record(additionalData: $payment_info->getAdditionalData());
        $payment->additional_data = json_encode($isGoverned ? $additionalData : app(PaymentAccountBinding::class)->record(
            additionalData: $additionalData,
            gateway: (string) $payment_info->getPaymentMethod(),
            currencyCode: $currencyCode,
        ));
        $payment->payer_information = json_encode($payer->information());
        $payment->receiver_information = json_encode($receiver->information());
        $payment->external_redirect_link = $payment_info->getExternalRedirectLink();
        $payment->attribute = $payment_info->getAttribute();
        $payment->attribute_id = $payment_info->getAttributeId();
        $payment->payment_platform = $payment_info->getPaymentPlatForm();

        if ($isGoverned) {
            return app(StartsAPayment::class)->begin(payment: $payment);
        }

        $payment->save();

        $routes = PaymentGatewayCatalog::startRoutes();
        if (array_key_exists($payment->payment_method, $routes)) {
            return url("{$routes[$payment->payment_method]}/?payment_id={$payment->id}");
        } else {
            return false;
        }
    }
}