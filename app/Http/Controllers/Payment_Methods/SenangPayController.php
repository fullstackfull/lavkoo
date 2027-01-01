<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayReturnVerification;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SenangPayController extends Controller
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores senangPay's settings and its payments under. */
    private const GATEWAY = 'senang_pay';

    /** The one currency senangPay takes. It is never told a currency and never states one. */
    private const CURRENCY = 'MYR';

    /** What senangPay signs of a return, in the order it signs it in, after the shop's own secret. */
    private const SIGNED_FIELDS = ['status_id', 'order_id', 'transaction_id', 'msg'];

    /** senangPay writes nothing longer than this into a field of a return. */
    private const LONGEST_FIELD = 100;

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

    public function index(Request $request): View|Factory|JsonResponse|Redirector|RedirectResponse|Application
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $payment_data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($payment_data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }
        if (!app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: self::GATEWAY, currencyCode: (string) $payment_data->currency_code)) {
            // The figure would be taken in ringgit whatever currency the payment is in, and a payment in another one could then not be settled.
            return $this->payment_response($payment_data, ConcludesAGatewayReturn::FAIL);
        }
        if (!$this->takesTheAccountOf(payment: $payment_data)) {
            return $this->payment_response($payment_data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($payment_data['payer_information']);
        $config = $this->config_values;
        session()->put('payment_id', $payment_data->id);
        return view('payment.senang-pay', compact('payment_data', 'payer', 'config'));
    }

    /**
     * Where senangPay sends the customer, and posts its own notification, once the payment is over.
     *
     * It signs what became of the payment together with the order id the shop gave it, so that order id says which payment this is about. The session says
     * only whose page to show while nothing signed does: a customer may have another payment open, and a notification comes with no session at all.
     */
    public function return_senang_pay(Request $request): JsonResponse|Redirector|RedirectResponse|Response|Application
    {
        $sent = GatewayAnswer::sentIn(request: $request);
        $signed = $this->holdsTheKeyFor(sent: $sent) ? $this->signedFieldsOf(sent: $sent) : GatewayAnswer::of(decoded: null);
        $payment = $this->paymentNamedBy(signed: $signed);
        if ($payment === null) {
            $open = $this->payment::where(['id' => session()->get('payment_id')])->first();

            return $open === null
                ? redirect()->route('payment-fail')
                : $this->payment_response($open, $open->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $state = $this->stateOf(signed: $signed, payment: $payment);
        GatewayReturnLog::leftOpen(
            gateway: self::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $signed->text('transaction_id'),
            status: $signed->text('status_id'),
        );
        $page = app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state);

        // senangPay's server waits for this one word, and has not delivered its notification until it reads it.
        return $request->isMethod('POST') ? response('OK') : $this->payment_response($payment, $page);
    }

    /**
     * Takes the key of the account that the payment named in a return was started with, before anything in it is believed: whose signature it has to be is
     * read off that payment, so a return that another merchant signed does not hold.
     */
    private function holdsTheKeyFor(GatewayAnswer $sent): bool
    {
        $orderId = $sent->text('order_id');
        $named = Str::isUuid($orderId) ? $this->payment::where(['id' => $orderId, 'payment_method' => self::GATEWAY])->first() : null;

        return $named === null || $this->takesTheAccountOf(payment: $named);
    }

    /** The payment whose id senangPay signed as its order id, or null when it signed none of this shop's. */
    private function paymentNamedBy(GatewayAnswer $signed): ?PaymentRequest
    {
        $orderId = $signed->text('order_id');
        if (Str::isUuid($orderId)) {
            return $this->payment::where(['id' => $orderId, 'payment_method' => self::GATEWAY])->first();
        }

        if ($orderId !== '') {
            // A payment started before its id was the order id: the signed one is a second that several payments can share and the return states no
            // amount, so nothing in it says which of them was paid. An operator can tell, by the transaction, in senangPay's own dashboard.
            Log::critical('senang_pay.return_names_no_payment', [
                'order' => $orderId, 'transaction' => $signed->text('transaction_id'), 'status' => $signed->text('status_id'),
            ]);
        }

        return null;
    }

    /**
     * What senangPay signed became of this payment.
     *
     * The return states no amount. What was paid is the payment's own amount all the same, because the shop signed that amount and this order id
     * together when it sent the customer over, and senangPay takes no form whose signature does not hold.
     */
    private function stateOf(GatewayAnswer $signed, PaymentRequest $payment): GatewayTransactionState
    {
        $status = $signed->text('status_id');
        if ($status === '1' && !$this->namesOneTransaction(signed: $signed)) {
            return GatewayTransactionState::unknown();
        }

        return match ($status) {
            '1' => GatewayTransactionState::paid(
                reference: $signed->text('transaction_id'),
                minorUnits: CurrencyMinorUnit::of(amount: $payment->payment_amount, currencyCode: $payment->currency_code),
                currency: self::CURRENCY,
                merchantReference: $signed->text('order_id'),
            ),
            '0' => GatewayTransactionState::refused(reference: $signed->text('transaction_id'), merchantReference: $signed->text('order_id')),
            // 2 is a payment still waiting for somebody's approval, and any other word is none of senangPay's.
            default => GatewayTransactionState::unknown(),
        };
    }

    /**
     * Whether it is certain where the transaction ends and the message begins.
     *
     * senangPay signs its fields one after the other with nothing between them, and the transaction is what settles a payment once. It writes the
     * transaction in digits and the message in words, so one that is all digits before a message that starts with none is the one senangPay signed.
     */
    private function namesOneTransaction(GatewayAnswer $signed): bool
    {
        return ctype_digit($signed->text('transaction_id')) && !ctype_digit(substr($signed->text('msg'), 0, 1));
    }

    /** The fields of a return under senangPay's signature, and none of them where it does not hold or this shop has no key to check it with. */
    private function signedFieldsOf(GatewayAnswer $sent): GatewayAnswer
    {
        $secret = trim((string) ($this->config_values?->secret_key ?? ''));
        $signed = array_fill_keys(self::SIGNED_FIELDS, '');
        $signed = array_replace($signed, array_intersect_key($sent->signedValues(), $signed));

        $holds = app(GatewayReturnVerification::class)->signatureHolds(
            algorithm: 'sha256',
            signedString: $secret . implode('', $signed),
            provided: $sent->text('hash'),
            secret: $secret,
        );

        if ($holds) {
            return GatewayAnswer::of(decoded: $signed);
        }

        if ($sent->text('hash') !== '') {
            // Which fields a return carries is typed into senangPay's dashboard by hand. Where one of these is missing there, no return holds and no
            // payment settles, and the customer's page cannot tell an operator why.
            Log::warning('senang_pay.return_does_not_hold', [
                'transaction' => Str::limit($sent->text('transaction_id'), self::LONGEST_FIELD),
                'missing' => array_keys(array_diff_key(array_flip(self::SIGNED_FIELDS), $sent->signedValues())),
            ]);
        }

        return GatewayAnswer::of(decoded: null);
    }
}
