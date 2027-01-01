<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayReturnVerification;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Razorpay\Api\Api;
use Razorpay\Api\Entity;
use Razorpay\Api\Order;
use Razorpay\Api\Payment;
use Throwable;

class RazorPayController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores RazorPay's settings and its payments under. */
    private const GATEWAY = 'razor_pay';

    /** The shape of the name RazorPay gives a payment of its own. It becomes a part of the address RazorPay is asked at. */
    private const TRANSACTION_ID = '/^pay_[A-Za-z0-9]{1,32}$/';

    private ?string $apiKey = null;
    private ?string $apiSecret = null;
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
        $this->apiKey = $values->api_key ?? null;
        $this->apiSecret = $values->api_secret ?? null;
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
        if (!isset($data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }
        if (!$this->takesTheAccountOf(payment: $data)) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($data['payer_information']);

        if ($data['additional_data'] != null) {
            $business = json_decode($data['additional_data']);
            $business_name = $business->business_name ?? "my_business";
            $business_logo = $business->business_logo ?? url('/');
        } else {
            $business_name = "my_business";
            $business_logo = url('/');
        }

        return view('payment.razor-pay', compact('data', 'payer', 'business_logo', 'business_name') + ['apiKey' => $this->apiKey]);
    }

    public function payment(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        return $this->conclude(paymentId: $request['payment_id'], sent: GatewayAnswer::of(decoded: $request->all()));
    }

    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        return $this->conclude(paymentId: $request['payment_request_id'], sent: GatewayAnswer::of(decoded: $request->all()));
    }

    /**
     * The same return, in fields of the shop's own naming.
     *
     * `payment_id` is RazorPay's name here, and under /payment it is the name of a payment of the SHOP's, so
     * App\Http\Middleware\EnsureGatewayTakesThisPayment answers 404 to a request that carries it before it comes this far. No page or app of this
     * shop sends one.
     */
    public function verifyPayment(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        return $this->conclude(paymentId: $request['payment_request_id'], sent: GatewayAnswer::of(decoded: [
            'razorpay_payment_id' => $request['payment_id'],
            'razorpay_order_id' => $request['order_id'],
            'razorpay_signature' => $request['signature'],
        ]));
    }

    public function cancel(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
        return $payment_data === null ? redirect()->route('payment-fail') : $this->payment_response($payment_data, 'fail');
    }

    public function createOrder(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $request->validate([
            'payment_request_id' => 'required|uuid',
        ]);

        // The amount and the currency are those of the STORED payment, whatever the request says of either.
        $paymentRecord = $this->payment::where(['id' => $request['payment_request_id']])
            ->where(['is_paid' => 0])
            ->first();

        if (!$paymentRecord) {
            return response()->json(['status' => false, 'message' => translate('payment_request_not_found')], 404);
        }

        if (!$this->takesTheAccountOf(payment: $paymentRecord)) {
            return response()->json(['status' => false, 'message' => translate('something_went_wrong')]);
        }

        try {
            $razorpayOrder = $this->razorPay()->order->create([
                'receipt' => 'order_' . uniqid(),
                'amount' => (int) CurrencyMinorUnit::of(amount: $paymentRecord->payment_amount, currencyCode: $paymentRecord->currency_code),
                'currency' => $paymentRecord->currency_code,
                'payment_capture' => 1,
                // Binds the Razorpay order to this record, so a later payment can be traced back to
                // the checkout it was created for.
                'notes' => ['payment_request_id' => (string) $paymentRecord->id],
            ]);

            GatewayReferencesOfAPayment::keep(payment: $paymentRecord, reference: (string) $razorpayOrder['id']);

            return response()->json([
                'status' => true,
                'payment_request_id' => $request['payment_request_id'],
                'order_id' => $razorpayOrder['id'],
                'amount' => $razorpayOrder['amount'],
                'currency' => $razorpayOrder['currency']
            ]);
        } catch (\Exception $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'message' => translate('something_went_wrong'),
            ]);
        }
    }

    /**
     * What a return from RazorPay comes to, whichever of its three addresses it came to.
     *
     * A return names a payment of RazorPay's and a payment of the shop's, and neither name proves that the one was made for the other. RazorPay is asked
     * for the first of them, and its own order says which payment of the shop's it is for.
     */
    private function conclude(mixed $paymentId, GatewayAnswer $sent): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $paymentId])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        if ($payment->is_paid && $payment->transaction_id === $sent->text('razorpay_payment_id')) {
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $state = $this->stateOf(payment: $payment, sent: $sent);

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    /**
     * What RazorPay itself says of the payment a return names.
     *
     * The signature on a return covers RazorPay's own two names and nothing of the shop's. A return that carries one has to carry a true one, and of a
     * return that carries none, as a payment without an order comes back, it is RazorPay's answer alone that counts.
     */
    private function stateOf(PaymentRequest $payment, GatewayAnswer $sent): GatewayTransactionState
    {
        $transactionId = $sent->text('razorpay_payment_id');
        if (preg_match(self::TRANSACTION_ID, $transactionId) !== 1) {
            return GatewayTransactionState::unknown();
        }

        if ($this->isFalselySigned(sent: $sent)) {
            GatewayReturnLog::doesNotHold(gateway: self::GATEWAY, payment: $payment, reference: $transactionId);

            return GatewayTransactionState::unknown();
        }

        $transaction = $this->transaction(id: $transactionId);
        $state = $this->stateOfTransaction(payment: $payment, transaction: $transaction);
        GatewayReturnLog::leftOpen(
            gateway: self::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $transactionId,
            status: $transaction->text('status'),
        );

        return $state;
    }

    /** Money RazorPay holds and has not taken is left with it: it captures an order of the shop's by itself. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(payment: $payment, ask: function (string $orderId): GatewayTransactionState {
            $payments = $this->ask(static fn (Api $razorPay): Entity => $razorPay->order->fetch($orderId)->payments());
            foreach ($payments->entries('items') as $transaction) {
                if ($transaction->text('status') === 'captured') {
                    return $this->takenBy(transaction: $transaction, paymentId: $this->order(id: $orderId)->text('notes.payment_request_id'));
                }
            }

            return GatewayTransactionState::unknown();
        });
    }

    private function stateOfTransaction(PaymentRequest $payment, GatewayAnswer $transaction): GatewayTransactionState
    {
        $paymentId = $this->paymentNamedByTheOrderOf(transaction: $transaction);
        if ($paymentId === null) {
            return GatewayTransactionState::unknown();
        }

        if ($this->isHeldFor(payment: $payment, transaction: $transaction, paymentId: $paymentId)) {
            $transaction = $this->captured(transaction: $transaction);
        }

        if ($transaction->text('status') === 'captured') {
            return $this->takenBy(transaction: $transaction, paymentId: $paymentId);
        }

        // Money RazorPay only holds, and money it gave back, settles nothing and fails nothing. A refusal is one only of the payment it names.
        return $transaction->text('status') === 'failed' && $paymentId !== ''
            ? GatewayTransactionState::refused(reference: $transaction->text('id'), merchantReference: $paymentId)
            : GatewayTransactionState::unknown();
    }

    private function takenBy(GatewayAnswer $transaction, string $paymentId): GatewayTransactionState
    {
        return GatewayTransactionState::paid(
            reference: $transaction->text('id'),
            minorUnits: $transaction->text('amount'),
            currency: $transaction->text('currency'),
            merchantReference: $paymentId,
        );
    }

    /** Whether a return carries a signature that is not RazorPay's over the order and the payment it names. */
    private function isFalselySigned(GatewayAnswer $sent): bool
    {
        $signature = $sent->text('razorpay_signature');

        return $signature !== '' && !app(GatewayReturnVerification::class)->signatureHolds(
            algorithm: 'sha256',
            signedString: $sent->text('razorpay_order_id') . '|' . $sent->text('razorpay_payment_id'),
            provided: $signature,
            secret: $this->apiSecret,
        );
    }

    /**
     * The payment of the shop's that a payment of RazorPay's was made for, as createOrder() wrote it on RazorPay's order.
     *
     * Empty for one made without an order of ours, and null while RazorPay does not answer for the order, which leaves open whose the money is.
     */
    private function paymentNamedByTheOrderOf(GatewayAnswer $transaction): ?string
    {
        $orderId = $transaction->text('order_id');
        if ($orderId === '') {
            return '';
        }

        $order = $this->order(id: $orderId);
        if ($order->isEmpty() && $transaction->text('status') === 'captured') {
            // The money is taken, and one lost answer would send a customer who paid away without what was paid for.
            $order = $this->order(id: $orderId);
        }

        return $order->isEmpty() ? null : $order->text('notes.payment_request_id');
    }

    /** Whether RazorPay holds the money of this very payment and has not taken it yet. Money that is another's is left where it is. */
    private function isHeldFor(PaymentRequest $payment, GatewayAnswer $transaction, string $paymentId): bool
    {
        return $transaction->text('status') === 'authorized'
            && in_array($paymentId, ['', $payment->id], true)
            && app(GatewayConfirmations::class)->thePaymentItSettles(
                gateway: self::GATEWAY,
                paymentId: $payment->id,
                reference: $transaction->text('id'),
                minorUnits: $transaction->text('amount'),
                currency: $transaction->text('currency'),
            ) !== null;
    }

    /** Takes the money RazorPay holds, or finds it taken: RazorPay captures an order of the shop's by itself, at times just after the customer is back. */
    private function captured(GatewayAnswer $transaction): GatewayAnswer
    {
        $id = $transaction->text('id');
        $sum = ['amount' => (int) $transaction->text('amount'), 'currency' => $transaction->text('currency')];
        $captured = $this->ask(static fn (Api $razorPay): Payment => $razorPay->payment->fetch($id)->capture($sum));

        return $captured->isEmpty() ? $this->transaction(id: $id) : $captured;
    }

    /** What RazorPay says of an order the shop created. */
    private function order(string $id): GatewayAnswer
    {
        return $this->ask(static fn (Api $razorPay): Order => $razorPay->order->fetch($id));
    }

    /** What RazorPay says of a payment of its own. */
    private function transaction(string $id): GatewayAnswer
    {
        return $this->ask(static fn (Api $razorPay): Payment => $razorPay->payment->fetch($id));
    }

    /**
     * What RazorPay answers through its own client, and nothing for a call it did not answer.
     *
     * @param Closure(Api): Entity $call
     */
    private function ask(Closure $call): GatewayAnswer
    {
        try {
            return GatewayAnswer::of(decoded: $call($this->razorPay())->toArray());
        } catch (Throwable $exception) {
            // Its client raises alike for a dropped connection, for a refusal to answer and for a body it cannot read. None of them says what became of
            // the money.
            Log::warning('gateway.unreachable', ['gateway' => self::GATEWAY, 'reason' => $exception::class]);

            return GatewayAnswer::of(decoded: null);
        }
    }

    /** RazorPay's own client, which does its own talking to RazorPay. It is asked of the container so that a test can answer in RazorPay's place. */
    private function razorPay(): Api
    {
        return app(Api::class, ['key' => $this->apiKey, 'secret' => $this->apiSecret]);
    }
}
