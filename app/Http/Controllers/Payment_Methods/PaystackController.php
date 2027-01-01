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
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\WhatAGatewayTook;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Closure;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PaystackController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores Paystack's settings and its payments under. */
    private const GATEWAY = 'paystack';

    private const HOST = 'https://api.paystack.co';

    private string $secretKey = '';
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $this->useTheSettingsOfTheShop();


        $this->payment = $payment;
        $this->user = $user;
    }

    /** The key in the environment of the server is the shop's own, and stands for no company's account. */
    private function useSettings(?object $values, string $mode): void
    {
        $own = (string) ($values->secret_key ?? '');
        $this->secretKey = $values !== null && $this->accountInUse === self::THE_SHOPS ? (string) env('PAYSTACK_SECRET_KEY', $own) : $own;
    }

    public function index(Request $request): JsonResponse|Redirector|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        // A payment that names no currency is not asked for at all: any currency put in its place would be a guess about somebody's money.
        if (blank($data?->currency_code)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        if (!$this->takesTheAccountOf(payment: $data)) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($data['payer_information'], true);
        $reference = PaymentAttemptReference::for(payment: $data);
        GatewayReferencesOfAPayment::keep(payment: $data, reference: $reference);

        $page = $this->ask(call: fn (PendingRequest $http): Response => $http->asForm()->post(self::HOST . '/transaction/initialize', [
            'email' => $payer['email'] ?? "customer@email.com",
            'amount' => (int) CurrencyMinorUnit::of(amount: $data['payment_amount'], currencyCode: $data['currency_code']),
            'currency' => $data['currency_code'],
            'reference' => $reference,
            'callback_url' => route('paystack.callback', ['payment_id' => $data['id']]),
            'metadata' => [
                'payment_id' => $data['id'],
            ]
        ]))->text('data.authorization_url');

        return $page === '' ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200) : redirect()->away($page);
    }

    /** Where Paystack sends the customer. The address names a transaction, and what became of it is what Paystack answers when the server asks. */
    public function handleGatewayCallback(Request $request): Application|JsonResponse|Redirector|RedirectResponse
    {
        $payment = $this->payment::where(['id' => $request->input('payment_id')])->first();
        if ($payment === null) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $reference = $this->referenceNamedIn(request: $request);
        $state = $this->stateOf(transaction: $this->transaction(reference: $reference), asked: $reference);

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $reference): GatewayTransactionState => $this->stateOf(transaction: $this->transaction(reference: $reference), asked: $reference),
        );
    }

    /** Where a customer who turned back lands. That is the customer's word and not Paystack's, so it fails no payment. */
    public function cancel(Request $request): Application|JsonResponse|Redirector|RedirectResponse
    {
        $payment = Str::isUuid($request['payments_id'])
            ? $this->payment::where(['id' => $request['payments_id'], 'payment_method' => self::GATEWAY])->first()
            : null;

        return $payment === null
            ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200)
            : $this->payment_response($payment, ConcludesAGatewayReturn::FAIL);
    }

    /** The reference the customer is sent back with, empty for anything that is none. */
    private function referenceNamedIn(Request $request): string
    {
        $reference = $request->query('reference');

        // Letters, digits and these three signs are all a reference may hold at Paystack.
        return is_string($reference) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9.=-]{0,99}\z/', $reference) === 1 ? $reference : '';
    }

    /** What Paystack says of the transaction that was started under this reference. */
    private function transaction(string $reference): GatewayAnswer
    {
        if ($reference === '') {
            return GatewayAnswer::of(decoded: null);
        }

        return $this->ask(call: fn (PendingRequest $http): Response => $http->get(self::HOST . '/transaction/verify/' . rawurlencode($reference)));
    }

    /**
     * PAID and REFUSED on Paystack's own word for the transaction, which is the status among its data. The one beside the data says only that the call
     * was carried out.
     */
    private function stateOf(GatewayAnswer $transaction, string $asked): GatewayTransactionState
    {
        $status = $transaction->text('data.status');
        $reference = $transaction->text('data.reference');
        $named = PaymentAttemptReference::paymentIdIn(reference: $reference);
        $payment = $named !== '' ? $named : $transaction->text('data.metadata.payment_id');

        // A payment started before its reference named it was settled under that reference, and that is what its transaction goes on being known by.
        $known = $named !== '' ? $transaction->text('data.id') : $reference;

        $isOfThisShop = Str::isUuid($payment) && $known !== '';

        return match (true) {
            $isOfThisShop && $status === 'success' => GatewayTransactionState::paid(
                reference: $known,
                minorUnits: $transaction->text(WhatAGatewayTook::fieldOf(answer: $transaction, asked: 'data.requested_amount', taken: 'data.amount')),
                currency: $transaction->text('data.currency'),
                merchantReference: $payment,
            ),
            $isOfThisShop && $status === 'failed' => GatewayTransactionState::refused(reference: $known, merchantReference: $payment),
            default => GatewayTransactionState::unknown(reference: $asked, said: $status, saysTaken: $status === 'success'),
        };
    }

    /** @param Closure(PendingRequest): Response $call */
    private function ask(Closure $call): GatewayAnswer
    {
        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $call(
            $http->withToken($this->secretKey)->withHeaders(['Cache-Control' => 'no-cache']),
        ));
    }
}
