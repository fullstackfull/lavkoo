<?php

namespace App\Http\Controllers\Payment_Methods;


use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentAttemptReference;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\WhatAGatewayTook;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;

class FlutterwaveV3Controller extends Controller
{
    use Processor;

    /** The key this shop stores Flutterwave's settings and its payments under. */
    private const GATEWAY = 'flutterwave';

    private const HOST = 'https://api.flutterwave.com';

    private $config_values = null;

    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->payment_config(self::GATEWAY, 'payment_config');
        if (!is_null($config) && $config->mode == 'live') {
            $this->config_values = json_decode($config->live_values);
        } elseif (!is_null($config) && $config->mode == 'test') {
            $this->config_values = json_decode($config->test_values);
        }
        $this->payment = $payment;
        $this->user = $user;
    }

    public function initialize(Request $request)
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
            // An amount of one currency is never asked for in another: 49.95 riyals are not 49.95 naira.
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        if ($data['additional_data'] != null) {
            $business = json_decode($data['additional_data']);
            $business_name = $business->business_name ?? "my_business";
        } else {
            $business_name = "my_business";
        }
        $payer = json_decode($data['payer_information']);
        $amount = CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code);

        $page = GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken($this->config_values->secret_key ?? '')
            ->post(self::HOST . '/v3/payments', [
                'tx_ref' => PaymentAttemptReference::for(payment: $data),
                'amount' => $amount,
                'currency' => $data->currency_code,
                'payment_options' => 'card',
                'redirect_url' => route('flutterwave-v3.callback', ['payment_id' => $data->id]),
                'customer' => [
                    'email' => $payer?->email ?? 'customer@example.com',
                    'name' => $payer?->name ?? 'Jhon Doe'
                ],
                'meta' => [
                    'price' => $amount
                ],
                'customizations' => [
                    'title' => $business_name,
                    'description' => $data->id
                ]
            ]))->text('data.link');

        return $page === '' ? 'We can not process your payment' : redirect()->away($page);
    }

    /**
     * Where Flutterwave sends the customer, whatever became of the payment.
     *
     * The address names a transaction and carries a word for its outcome, and only the first of the two is read: what became of the transaction is what
     * Flutterwave answers when the server asks.
     */
    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request->input('payment_id')])->first();
        if ($payment === null) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        $state = $this->stateOf(transaction: $this->transaction(id: $request->input('transaction_id')));

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    /** What Flutterwave says of the transaction it calls by this number. A customer who turned back brings none. */
    private function transaction(mixed $id): GatewayAnswer
    {
        if (!is_string($id) || preg_match('/\A[0-9]{1,20}\z/', $id) !== 1) {
            return GatewayAnswer::of(decoded: null);
        }

        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken($this->config_values->secret_key ?? '')
            ->get(self::HOST . '/v3/transactions/' . rawurlencode($id) . '/verify'));
    }

    /** PAID and REFUSED on Flutterwave's own word for the transaction, which is the status among its data and not the one beside them. */
    private function stateOf(GatewayAnswer $transaction): GatewayTransactionState
    {
        $reference = $transaction->text('data.tx_ref');
        $payment = PaymentAttemptReference::paymentIdIn(reference: $reference);

        // A payment started before its reference named it was started under the second it was started in. Anything else was not started by this shop.
        if ($payment === '' && preg_match('/\A[0-9]{10}\z/', $reference) !== 1) {
            return GatewayTransactionState::unknown();
        }

        return match ($transaction->text('data.status')) {
            'successful' => $transaction->paidInWholeUnits(
                reference: 'data.id',
                amount: WhatAGatewayTook::fieldOf(answer: $transaction, asked: 'data.amount', taken: 'data.charged_amount'),
                currency: 'data.currency',
                merchantReference: $payment,
            ),
            'failed' => GatewayTransactionState::refused(reference: $transaction->text('data.id'), merchantReference: $payment),
            default => GatewayTransactionState::unknown(),
        };
    }
}
