<?php

namespace App\Http\Controllers\Payment_Methods;


use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentAttemptReference;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\WhatAGatewayTook;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class FlutterwaveV3Controller extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores Flutterwave's settings and its payments under. */
    private const GATEWAY = 'flutterwave';

    private const HOST = 'https://api.flutterwave.com';

    /** What a customer reads who cannot be sent to pay. */
    private const NO_PAGE = 'We can not process your payment';

    private $config_values = null;

    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $this->useTheSettingsOfTheShop();
        $this->payment = $payment;
        $this->user = $user;
    }

    private function useSettings(?object $values, string $mode): void
    {
        $this->config_values = $values;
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
            Log::warning('gateway.currency_not_taken', ['gateway' => self::GATEWAY, 'payment' => $data->id, 'currency' => $data->currency_code]);

            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        if ($data['additional_data'] != null) {
            $business = json_decode($data['additional_data']);
            $business_name = $business->business_name ?? "my_business";
        } else {
            $business_name = "my_business";
        }
        if (!$this->takesTheAccountOf(payment: $data)) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($data['payer_information']);
        $currencyCode = strtoupper(trim((string) $data->currency_code));
        $amount = CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $currencyCode);

        $reference = PaymentAttemptReference::for(payment: $data);
        GatewayReferencesOfAPayment::keep(payment: $data, reference: $reference);

        $page = GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken($this->config_values->secret_key ?? '')
            ->post(self::HOST . '/v3/payments', [
                'tx_ref' => $reference,
                'amount' => $amount,
                'currency' => $currencyCode,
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

        return $page === '' ? self::NO_PAGE : redirect()->away($page);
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

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $id = $this->transactionNamedIn(request: $request);
        $state = $this->stateOf(transaction: $this->transaction(id: $id), id: $id);

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $reference): GatewayTransactionState => $this->stateOf(transaction: $this->transactionStartedAs(reference: $reference), id: $reference),
        );
    }

    /** The number the customer is sent back with, empty for one who turned back and for anything that is no number of Flutterwave's. */
    private function transactionNamedIn(Request $request): string
    {
        $id = $request->input('transaction_id');

        return is_string($id) && preg_match('/\A[0-9]{1,20}\z/', $id) === 1 ? $id : '';
    }

    /** What Flutterwave says of the transaction it calls by this number. */
    private function transaction(string $id): GatewayAnswer
    {
        if ($id === '') {
            return GatewayAnswer::of(decoded: null);
        }

        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken($this->config_values->secret_key ?? '')
            ->get(self::HOST . '/v3/transactions/' . rawurlencode($id) . '/verify'));
    }

    /** What Flutterwave says of the transaction this shop started under this reference. */
    private function transactionStartedAs(string $reference): GatewayAnswer
    {
        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken($this->config_values->secret_key ?? '')
            ->get(self::HOST . '/v3/transactions/verify_by_reference', ['tx_ref' => $reference]));
    }

    /** PAID and REFUSED on Flutterwave's own word for the transaction, which is the status among its data and not the one beside them. */
    private function stateOf(GatewayAnswer $transaction, string $id): GatewayTransactionState
    {
        $status = $transaction->text('data.status');
        $reference = $transaction->text('data.tx_ref');
        $payment = PaymentAttemptReference::paymentIdIn(reference: $reference);

        // A payment started before its reference named it was started under the second it was started in. Anything else was not started by this shop.
        $isOfThisShop = $payment !== '' || preg_match('/\A[0-9]{10}\z/', $reference) === 1;

        return match (true) {
            $isOfThisShop && $status === 'successful' => $transaction->paidInWholeUnits(
                reference: 'data.id',
                amount: WhatAGatewayTook::fieldOf(answer: $transaction, asked: 'data.amount', taken: 'data.charged_amount'),
                currency: 'data.currency',
                merchantReference: $payment,
            ),
            $isOfThisShop && $status === 'failed' => GatewayTransactionState::refused(
                reference: $transaction->text('data.id'),
                merchantReference: $payment,
            ),
            default => GatewayTransactionState::unknown(reference: $id, said: $status, saysTaken: $status === 'successful'),
        };
    }
}
