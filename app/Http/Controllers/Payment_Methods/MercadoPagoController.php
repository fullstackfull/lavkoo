<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Throwable;

class MercadoPagoController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores MercadoPago's settings and its payments under. */
    private const GATEWAY = 'mercadopago';

    private const PAYMENTS_URL = 'https://api.mercadopago.com/v1/payments';

    /** MercadoPago's words for money it did not take. Its others -- held, in review, disputed, given back -- neither settle nor fail anything. */
    private const NOT_TAKEN = ['rejected', 'cancelled'];

    /** The countries an operator can say the shop's account belongs to, and what a card is charged in there. */
    private const CURRENCY_OF_ACCOUNT = [
        'argentina' => 'ARS', 'brasil' => 'BRL', 'mexico' => 'MXN', 'uruguay' => 'UYU', 'colombia' => 'COP', 'chile' => 'CLP', 'peru' => 'PEN',
    ];

    private PaymentRequest $paymentRequest;
    private $config;
    private $user;

    public function __construct(PaymentRequest $paymentRequest, User $user)
    {
        $this->useTheSettingsOfTheShop();
        $this->paymentRequest = $paymentRequest;
        $this->user = $user;
    }

    private function useSettings(?object $values, string $mode): void
    {
        $this->config = $values;
    }


    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $data = $this->paymentRequest::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }
        if (!$this->takesTheAccountOf(payment: $data)) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        if (!$this->takesTheCurrencyOf(payment: $data)) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }
        $config = $this->config;
        $amount = CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code);
        return view('payment.payment-view-marcedo-pogo', compact('config', 'data', 'amount'));
    }

    /** The card form posts here, and is told in one word what became of the payment. */
    public function make_payment(Request $request): JsonResponse
    {
        $payment = $this->paymentRequest::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return response()->json(['status' => ConcludesAGatewayReturn::FAIL], 404);
        }

        if ($payment->is_paid) {
            // A form can be sent twice, and a settled payment is not charged again.
            return response()->json(['status' => ConcludesAGatewayReturn::SUCCESS]);
        }

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return response()->json(['status' => ConcludesAGatewayReturn::FAIL]);
        }

        if (!$this->takesTheCurrencyOf(payment: $payment)) {
            return response()->json(['status' => ConcludesAGatewayReturn::FAIL]);
        }

        $answer = $this->charge(payment: $payment, form: $request);
        $state = $this->stateOf(answer: $answer);
        GatewayReturnLog::leftOpen(
            gateway: self::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $answer->text('id'),
            status: $answer->text('status'),
        );

        return response()->json(['status' => app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state)]);
    }

    /** The page after the card form, which says what is true of the payment whatever the address says of it. */
    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->paymentRequest::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
    }

    /** MercadoPago is asked for the charges that name this payment, so nothing else is kept to ask it with. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        $charges = GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken((string) ($this->config->access_token ?? ''))
            ->get(self::PAYMENTS_URL . '/search', ['external_reference' => $payment->id, 'sort' => 'date_created', 'criteria' => 'desc']));

        foreach ($charges->entries('results') as $charge) {
            if ($charge->text('status') === 'approved') {
                return $this->stateOf(answer: $charge);
            }
        }

        return GatewayTransactionState::unknown();
    }

    /**
     * Whether MercadoPago would take this payment in its own currency.
     *
     * It is told a figure and no currency, and takes it in the one of the shop's account, which is that of the country saved with its keys. Money taken for
     * a payment in any other could not be settled, so such a payment is neither started nor charged. Where the settings name none of those countries, a
     * currency has to be one that MercadoPago takes somewhere, and its answer says which it took.
     */
    private function takesTheCurrencyOf(PaymentRequest $payment): bool
    {
        $currencyOfAccount = self::CURRENCY_OF_ACCOUNT[(string) ($this->config->supported_country ?? '')] ?? null;
        if ($currencyOfAccount !== null) {
            return strcasecmp($currencyOfAccount, (string) $payment->currency_code) === 0;
        }

        return app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: self::GATEWAY, currencyCode: (string) $payment->currency_code);
    }

    /** Charges the card of the form the amount of the payment, which the form has no say in. */
    private function charge(PaymentRequest $payment, Request $form): GatewayAnswer
    {
        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withToken((string) ($this->config->access_token ?? ''))
            // Under this key one card form is one charge, however often it is sent. So an answer that was lost on the way is asked for once more.
            ->withHeaders(['X-Idempotency-Key' => hash('sha256', json_encode([$payment->id, $form['token']]))])
            ->retry(times: 2, sleepMilliseconds: 500, when: $this->isNoAnswer(...), throw: false)
            ->post(self::PAYMENTS_URL, [
                'token' => $form['token'],
                'issuer_id' => $form['issuer_id'],
                'payment_method_id' => $form['payment_method_id'],
                'transaction_amount' => CurrencyMinorUnit::inWholeUnits(amount: $payment->payment_amount, currencyCode: $payment->currency_code),
                'installments' => (int) ($form['installments'] ?? 1),
                'external_reference' => $payment->id,
                'payer' => [
                    'email' => $form->input('payer.email'),
                    'identification' => [
                        'type' => $form->input('payer.identification.type'),
                        'number' => $form->input('payer.identification.number'),
                    ],
                ],
            ]));
    }

    /** Whether a call came to nothing: the connection was lost, or MercadoPago could not serve it. What it refuses it will refuse again. */
    private function isNoAnswer(Throwable $exception): bool
    {
        return !$exception instanceof RequestException || $exception->response->serverError();
    }

    private function stateOf(GatewayAnswer $answer): GatewayTransactionState
    {
        $status = $answer->text('status');
        $paymentId = $answer->text('external_reference');

        if ($status === 'approved') {
            return $answer->paidInWholeUnits(reference: 'id', amount: 'transaction_amount', currency: 'currency_id', merchantReference: $paymentId);
        }

        return in_array($status, self::NOT_TAKEN, true)
            ? GatewayTransactionState::refused(reference: $answer->text('id'), merchantReference: $paymentId)
            : GatewayTransactionState::unknown();
    }
}
