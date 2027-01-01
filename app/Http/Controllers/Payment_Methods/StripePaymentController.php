<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Stripe\Checkout\Session;
use Stripe\Exception\ExceptionInterface;
use Stripe\Stripe;

class StripePaymentController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key the shop stores Stripe's settings and its payments under. */
    private const GATEWAY = 'stripe';

    private $config_values = null;
    private PaymentRequest $payment;

    public function __construct(PaymentRequest $payment)
    {
        $this->useTheSettingsOfTheShop();
        $this->payment = $payment;
    }

    private function useSettings(?object $values, string $mode): void
    {
        $this->config_values = $values;
    }

    public function index(Request $request): View|Factory|JsonResponse|Application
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

        $config = $this->config_values;

        return view('payment.stripe', compact('data', 'config'));
    }

    public function payment_process_3d(Request $request): JsonResponse
    {
        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        // A payment that names no currency is not asked for at all: any currency put in its place would be a guess about somebody's money.
        if (blank($data?->currency_code)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        if (!$this->takesTheAccountOf(payment: $data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        Stripe::setApiKey($this->config_values->api_key);
        header('Content-Type: application/json');

        if ($data['additional_data'] != null) {
            $business = json_decode($data['additional_data']);
            $business_name = $business->business_name ?? "my_business";
            $business_logo = $business->business_logo ??  url('/');
        } else {
            $business_name = "my_business";
            $business_logo = url('/');
        }

        $checkout_session = Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => $data->currency_code,
                    'unit_amount' => (int) CurrencyMinorUnit::of(amount: $data->payment_amount, currencyCode: $data->currency_code),
                    'product_data' => [
                        'name' => $business_name,
                        'images' => [$business_logo],
                    ],
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            // The session says which payment it was made for, and success() hands that on, so it settles that payment and no other.
            'metadata' => [
                'payment_id' => (string) $data->id,
            ],
            'success_url' => url('/') . '/payment/stripe/success?payment_session_id={CHECKOUT_SESSION_ID}&payment_id=' . $data->id,
            'cancel_url' => url()->previous(),
        ]);

        GatewayReferencesOfAPayment::keep(payment: $data, reference: (string) $checkout_session->id);

        return response()->json(['id' => $checkout_session->id]);
    }

    /**
     * Where Stripe sends the customer back. The address names the session and the payment, and settles nothing by naming them: Stripe is asked for the
     * session, and what follows from its answer is decided where every asked gateway's return is decided.
     */
    public function success(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }
        if ($payment->is_paid) {
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $state = $this->stateOf(session: $this->sessionNamed(id: $request['payment_session_id']));
        $page = app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state);

        return $this->payment_response($payment, $page);
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $session): GatewayTransactionState => $this->stateOf(session: $this->sessionNamed(id: $session)),
        );
    }

    /** The session as Stripe has it, or null when Stripe did not answer about one. */
    private function sessionNamed(mixed $id): ?Session
    {
        if (!is_string($id) || $id === '') {
            return null;
        }

        Stripe::setApiKey($this->config_values->api_key);
        try {
            return Session::retrieve($id);
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /**
     * What the session says became of the money.
     *
     * The amount, the currency and the payment it was made for are handed on as Stripe states them, and one that Stripe does not state is handed on as
     * nothing, which is no payment's. A session made before its payment was written into it names none, and is held by its amount, its currency and by
     * one transaction settling one payment.
     */
    private function stateOf(?Session $session): GatewayTransactionState
    {
        if ($session === null) {
            return GatewayTransactionState::unknown();
        }

        // The field is this shop's own and holds a payment's id or is not there. What holds anything else is no payment's, and nothing is settled by it.
        $madeFor = $session->metadata->payment_id ?? null;
        if ($madeFor !== null && !Str::isUuid($madeFor)) {
            return GatewayTransactionState::unknown(reference: $session->payment_intent ?? null, said: (string) ($session->payment_status ?? ''));
        }

        if (($session->payment_status ?? '') !== 'paid' || ($session->status ?? '') !== 'complete') {
            return GatewayTransactionState::refused(reference: $session->payment_intent ?? null, merchantReference: $madeFor);
        }

        return GatewayTransactionState::paid(
            reference: (string) ($session->payment_intent ?? ''),
            minorUnits: $session->amount_total ?? null,
            currency: (string) ($session->currency ?? ''),
            merchantReference: $madeFor,
        );
    }
}
