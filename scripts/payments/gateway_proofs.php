<?php

/**
 * Where each ability of a gateway is proved: ability => gateway => [file, an expression its text has to hold]. Whoever adds an ability to a description adds
 * its proof here, and tests/Feature/PaymentEngine/Gateways/EveryGatewayIsDescribedByWhatItsCodeDoesTest.php compares the two. The names of the abilities
 * are the values of App\Enums\Payments\PaymentCapability.
 */
$controllers = [
    'stripe' => ['stripe', 'StripePaymentController'],
    'paypal' => ['paypal', 'PaypalPaymentController'],
    'paystack' => ['paystack', 'PaystackController'],
    'flutterwave' => ['flutterwave-v3', 'FlutterwaveV3Controller'],
    'razor_pay' => ['razor-pay', 'RazorPayController'],
    'paytabs' => ['paytabs', 'PaytabsController'],
    'ssl_commerz' => ['sslcommerz', 'SslCommerzPaymentController'],
    'bkash' => ['bkash', 'BkashPaymentController'],
    'paytm' => ['paytm', 'PaytmController'],
    'liqpay' => ['liqpay', 'LiqPayController'],
    'mercadopago' => ['mercadopago', 'MercadoPagoController'],
    'senang_pay' => ['senang-pay', 'SenangPayController'],
    'paymob_accept' => ['paymob', 'PaymobController'],
    'paymera' => ['paymera', 'PaymeraController'],
    'mtn_cash' => ['mtn-cash', 'MtnCashPaymentController'],
    'fatoorah' => ['myfatoorah', 'MyFatoorahController'],
];
$controller = static fn (string $gateway): string => "app/Http/Controllers/Payment_Methods/{$controllers[$gateway][1]}.php";
$payLater = ['tabby' => 'TabbyProvider', 'tamara' => 'TamaraProvider'];
$provider = static fn (string $gateway): string => "app/Services/Payments/Bnpl/Providers/{$payLater[$gateway]}.php";

$proofs = ['start' => [], 'read_state' => [], 'several_accounts' => []];
foreach ($controllers as $gateway => [$prefix, $class]) {
    $proofs['start'][$gateway] = ['routes/web/routes.php', "~'prefix' => '{$prefix}'.{0,500}?Route::\w+\('(?:pay|make-payment)',\s*\[[^\]]*{$class}::class~s"];
    if (!in_array($gateway, ['senang_pay', 'fatoorah'], true)) {
        $proofs['read_state'][$gateway] = ['app/Services/Payments/GatewaysThatCanBeAsked.php', "~'{$gateway}' => {$class}::class~"];
    }
    if (!in_array($gateway, ['paymera', 'mtn_cash', 'fatoorah', 'paymob_accept'], true)) {
        $proofs['several_accounts'][$gateway] = [$controller($gateway), '~\$this->takesTheAccountOf\(payment: ~'];
    }
}
$proofs['several_accounts'] += [
    'paymob_accept' => [$controller('paymob_accept'), '~PaymentAccountBinding~'],
    'fatoorah' => ['app/Services/MyFatoorah/AccountThatTookThePayment.php', '~function connectionFor\(~'],
];
foreach (array_keys($payLater) as $gateway) {
    $proofs['start'][$gateway] = [$provider($gateway), '~function start\(BnplPaymentIntent~'];
    $proofs['read_state'][$gateway] = [$provider($gateway), '~function read\(string~'];
    $proofs['several_accounts'][$gateway] = [$provider($gateway), '~function through\(PaymentGatewayAccount~'];
    $proofs['find_by_our_reference'][$gateway] = [$provider($gateway), '~function find\(string~'];
    $proofs['notification'][$gateway] = [$provider($gateway), '~function vouchesFor\(Request~'];
    $proofs['capture'][$gateway] = [$provider($gateway), '~function capture\(string~'];
    $proofs['cancel'][$gateway] = [$provider($gateway), '~function cancel\(string~'];
    $proofs['refund'][$gateway] = [$provider($gateway), '~function refund\(string~'];
    $proofs['partial_refund'][$gateway] = [$provider($gateway), '~function refund\(string \$providerReference, string \$amount~'];
    $proofs['read_refund'][$gateway] = [$provider($gateway), '~function readOperation\(string~'];
}
$proofs['read_state']['fatoorah'] = ['app/Services/MyFatoorah/PaymentVerificationService.php', '~function verify\(MyFatoorahPaymentAttempt~'];
$proofs['notification'] += [
    'fatoorah' => ['app/Http/Controllers/Api/PaymentAccountWebhookController.php', '~\$this->verifier->verify\(\$payload, \$signature, \$secret\)~'],
    'paytabs' => [$controller('paytabs'), '~"callback" => \$returnAddress.*function isSigned\(~s'],
    'liqpay' => [$controller('liqpay'), "~function signed\(.*'server_url' => route\('liqpay.callback'~s"],
    'senang_pay' => ['routes/web/routes.php', "~senangPay's own server posts.{0,200}SenangPayController::class, 'return_senang_pay'~s"],
];
// Kept before the provider is called, so the keeping stands above the first call in the file; or the payment's own number is what is asked for.
$keptFirst = '~GatewayReferencesOfAPayment::keep\(payment: \$data, reference: (?:\$reference|\$post_data\[.tran_id.\]|\$ORDER_ID)\)~';
$proofs['find_by_our_reference'] += [
    'paystack' => [$controller('paystack'), $keptFirst],
    'flutterwave' => [$controller('flutterwave'), $keptFirst],
    'ssl_commerz' => [$controller('ssl_commerz'), $keptFirst],
    'paytm' => [$controller('paytm'), $keptFirst],
    'liqpay' => [$controller('liqpay'), "~'order_id'\s*=>\s*\\\$(?:data|payment)->id~"],
    'mercadopago' => [$controller('mercadopago'), "~'external_reference' => \\\$payment->id~"],
    'paymob_accept' => [$controller('paymob_accept'), '~transactionOfOurReference\(~'],
];
$proofs['refund']['fatoorah'] = ['app/Services/MyFatoorah/RefundService.php', '~public function request\(~'];
$proofs['partial_refund']['fatoorah'] = ['app/Services/MyFatoorah/RefundService.php', '~float\|int\|string \$amount~'];
$proofs['check_without_writing']['fatoorah'] = ['app/Services/MyFatoorah/ConnectionTester.php', '~function testAccount\(~'];

return $proofs;
