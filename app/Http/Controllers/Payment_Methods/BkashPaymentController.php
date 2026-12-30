<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentAttemptReference;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Traits\Processor;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class BkashPaymentController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    /** The key this shop stores bKash's settings and its payments under. */
    private const GATEWAY = 'bkash';

    /** bKash's words for a wallet it took nothing from: too little in it, or barred. No other word it has for an execute that failed says as much. */
    private const NOT_TAKEN = ['2023', '2037', '2038', '2081'];

    /** What bKash lets a merchant in with lasts an hour. */
    private const TOKEN_MINUTES = 50;

    private $config_values = null;
    private $base_url;
    private $app_key;
    private $app_secret;
    private $username;
    private $password;
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment,User $user)
    {
        $config = $this->payment_config(self::GATEWAY, 'payment_config');
        if (!is_null($config) && $config->mode == 'live') {
            $this->config_values = json_decode($config->live_values);
        } elseif (!is_null($config) && $config->mode == 'test') {
            $this->config_values = json_decode($config->test_values);
        }

        // A configuration row whose mode is neither "live" nor "test" leaves the credential blob
        // unread, and reading a property off it then throws — in the CONSTRUCTOR, which Laravel runs
        // whenever it gathers this route's middleware. So one malformed settings row took down
        // `route:list`, every page that enumerates routes, and this gateway's own endpoints. Guarded
        // rather than assumed: an unusable configuration is a gateway that cannot take a payment,
        // which is what the readiness check reports, not a fatal error.
        if ($config && $this->config_values) {
            $this->app_key = $this->config_values->app_key;
            $this->app_secret = $this->config_values->app_secret;
            $this->username = $this->config_values->username;
            $this->password = $this->config_values->password;
            $this->base_url = ($config->mode == 'live') ? 'https://tokenized.pay.bka.sh/v1.2.0-beta' : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';
        }

        $this->payment = $payment;
        $this->user = $user;
    }

    public function make_tokenize_payment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }
        if (!app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: self::GATEWAY, currencyCode: (string) $data->currency_code)) {
            // bKash takes taka, and money it took for a payment in another currency could not be settled.
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }
        $payer = json_decode($data['payer_information']);

        $started = $this->ask(token: $this->tokenFor(payment: $data), path: '/tokenized/checkout/create', fields: [
            'mode' => '0011',
            'amount' => CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code),
            'currency' => $data->currency_code,
            'intent' => 'sale',
            'payerReference' => !empty($payer->phone) ? $payer->phone : getWebConfig(name: 'company_phone'),
            'merchantInvoiceNumber' => PaymentAttemptReference::for(payment: $data),
            'callbackURL' => route('bkash.callback', ['payment_id' => $data->id]),
        ]);
        GatewayReferencesOfAPayment::keep(payment: $data, reference: $started->text('paymentID'));
        $page = $started->text('bkashURL');

        return $page === '' ? $this->payment_response($data, ConcludesAGatewayReturn::FAIL) : redirect()->away($page);
    }

    public function callback(Request $request)
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        if ($payment->is_paid) {
            // bKash takes the money when it is told to execute, and a settled payment is not executed again.
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        $state = $this->stateOf(payment: $payment, returned: GatewayAnswer::of(decoded: $request->query()));

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    /**
     * What bKash says of the payment a return names, once it has been told to take the money.
     *
     * An address that says the customer gave up leaves nothing to execute, and is not bKash saying so. bKash executes a payment of its own once, and the
     * answer to that one call can be lost, or can have gone to another copy of this page. It is asked what became of it then.
     */
    private function stateOf(PaymentRequest $payment, GatewayAnswer $returned): GatewayTransactionState
    {
        $bkashPayment = ['paymentID' => $returned->text('paymentID')];
        if ($bkashPayment['paymentID'] === '' || in_array($returned->text('status'), ['failure', 'cancel'], true)) {
            return GatewayTransactionState::unknown();
        }

        $token = $this->tokenFor(payment: $payment);
        $executed = $this->ask(token: $token, path: '/tokenized/checkout/execute', fields: $bkashPayment);
        $last = $this->isCompleted($executed)
            ? $executed
            : $this->ask(token: $token, path: '/tokenized/checkout/payment/status', fields: $bkashPayment);

        $state = $this->isCompleted($last) ? $this->paid($last) : $this->unpaid(executed: $executed, asked: $last);
        GatewayReturnLog::leftOpen(
            gateway: self::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $bkashPayment['paymentID'],
            status: $last->text('transactionStatus') ?: $executed->text('statusCode'),
        );

        return $state;
    }

    /** One the customer agreed to and never came back from is not executed here: bKash takes the money only when it is told to. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        return GatewayReferencesOfAPayment::theOneThatWasPaid(payment: $payment, ask: function (string $id) use ($payment): GatewayTransactionState {
            $answer = $this->ask(token: $this->tokenFor(payment: $payment), path: '/tokenized/checkout/payment/status', fields: ['paymentID' => $id]);

            return $this->isCompleted($answer) ? $this->paid($answer) : GatewayTransactionState::unknown();
        });
    }

    /** A refusal says why and not of which payment, and the answer to the question says of which. */
    private function unpaid(GatewayAnswer $executed, GatewayAnswer $asked): GatewayTransactionState
    {
        $paymentId = $this->paymentNamedBy($asked);

        return $paymentId !== '' && in_array($executed->text('statusCode'), self::NOT_TAKEN, true)
            ? GatewayTransactionState::refused(merchantReference: $paymentId)
            : GatewayTransactionState::unknown();
    }

    private function isCompleted(GatewayAnswer $answer): bool
    {
        return $answer->text('statusCode') === '0000' && $answer->text('transactionStatus') === 'Completed';
    }

    private function paid(GatewayAnswer $answer): GatewayTransactionState
    {
        return $answer->paidInWholeUnits(reference: 'trxID', amount: 'amount', currency: 'currency', merchantReference: $this->paymentNamedBy($answer));
    }

    /** The payment our invoice number names, which bKash writes in one field where it executes and in another where it is asked. */
    private function paymentNamedBy(GatewayAnswer $answer): string
    {
        return PaymentAttemptReference::paymentIdIn(reference: $answer->text('merchantInvoiceNumber') ?: $answer->text('merchantInvoice'));
    }

    /**
     * What bKash answers a merchant it has let in; it answers nobody else.
     *
     * @param array<string, mixed> $fields
     */
    private function ask(string $token, string $path, array $fields): GatewayAnswer
    {
        return $token === ''
            ? GatewayAnswer::of(decoded: null)
            : $this->send(path: $path, headers: ['Authorization' => $token, 'X-APP-Key' => $this->app_key], fields: $fields);
    }

    /** What bKash lets this shop in with. The one a payment was started with serves its return, so that a payment costs bKash one and not two. */
    private function tokenFor(PaymentRequest $payment): string
    {
        $key = self::GATEWAY . ':token:' . $payment->id;
        $token = (string) Cache::get($key);
        if ($token === '') {
            $token = $this->send(
                path: '/tokenized/checkout/token/grant',
                headers: ['username' => $this->username, 'password' => $this->password],
                fields: ['app_key' => $this->app_key, 'app_secret' => $this->app_secret],
            )->text('id_token');
            Cache::put($key, $token, now()->addMinutes(self::TOKEN_MINUTES));
        }

        return $token;
    }

    /**
     * @param array<string, mixed> $headers
     * @param array<string, mixed> $fields
     */
    private function send(string $path, array $headers, array $fields): GatewayAnswer
    {
        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            // bKash was always reached over IPv4 from here.
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders($headers)
            ->post($this->base_url . $path, $fields));
    }
}
