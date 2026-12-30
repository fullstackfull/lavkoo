<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\SaysWhatBecameOfAPayment;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class PaypalPaymentController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    /** The key this shop stores PayPal's settings and its payments under. */
    private const GATEWAY = 'paypal';

    /** An order the customer agreed to and whose money has not been taken yet. */
    private const APPROVED = 'APPROVED';

    /** An order that was called off before any money was taken. */
    private const VOIDED = 'VOIDED';

    /** A capture that took the money, and the ones that took nothing. PENDING is neither: PayPal is still looking at it. */
    private const TAKEN = 'COMPLETED';

    private const NOT_TAKEN = ['DECLINED', 'FAILED'];

    /** PayPal's reasons for not capturing an order that say no to the money. Its other reasons are about the request. */
    private const DECLINED_FOR = ['INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED'];

    /** Where a payment keeps, among its additional data, what PayPal has refused it: by the capture, or by the request where none was made. */
    private const REFUSED_CAPTURES = 'paypal_refused_captures';

    private mixed $config_values = null;
    private string $base_url;
    private ?string $access_token = null;

    private PaymentRequest $payment;

    public function __construct(PaymentRequest $payment)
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
            $this->base_url = ($config->mode == 'test') ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
        }
        $this->payment = $payment;
    }

    /** Opens an order at PayPal and sends the customer there to agree to it. */
    public function payment(Request $request): JsonResponse|RedirectResponse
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

        $amount = CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code);
        $order = $this->ask(call: fn (PendingRequest $http): Response => $http
            ->withHeaders(['PayPal-Request-Id' => (string) Str::uuid()])
            ->post($this->base_url . '/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [
                    [
                        'reference_id' => $data->id,
                        'amount' => [
                            'currency_code' => $data->currency_code,
                            'value' => number_format($amount, CurrencyMinorUnit::places($data->currency_code), '.', '')
                        ],
                        'description' => 'payment ID :' . $data->id
                    ]
                ],
                'application_context' => [
                    'return_url' => route('paypal.success', ['payment_id' => $data->id]),
                    'cancel_url' => route('paypal.cancel', ['payment_id' => $data->id])
                ]
            ]));

        GatewayReferencesOfAPayment::keep(payment: $data, reference: $order->text('id'));

        // PayPal names the page it wants the customer sent to by one word or the other, depending on how the order was asked for.
        $links = $this->placesOf(answer: $order, list: 'links', named: 'rel');
        $page = $links['approve'] ?? $links['payer-action'] ?? null;

        return $page === null
            ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200)
            : redirect()->away($order->text($page . '.href'));
    }

    /** Where PayPal sends the customer who turned back. That is the customer's word and not PayPal's, so it fails no payment. */
    public function cancel(Request $request): Application|JsonResponse|Redirector|\Illuminate\Contracts\Foundation\Application|RedirectResponse
    {
        $data = $this->payment::where(['id' => $request->input('payment_id')])->first();
        if ($data === null) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        // Only a front end that is sent a flag tells a cancelled payment from a failed one: the shop itself has one page for both.
        $isSentAFlag = in_array($data->payment_platform, ['web', 'app']) && $data->external_redirect_link != null;

        return $this->payment_response($data, $isSentAFlag ? 'cancel' : ConcludesAGatewayReturn::FAIL);
    }

    /**
     * Where PayPal sends the customer who agreed to the order. No money has moved yet: it is this shop that takes it.
     *
     * So PayPal is asked for the order first, and its money is taken only when the order is for this payment, in its amount and its currency. An order
     * whose money was taken before is concluded from what PayPal says of it, and nothing is taken again.
     */
    public function success(Request $request): Application|JsonResponse|Redirector|\Illuminate\Contracts\Foundation\Application|RedirectResponse
    {
        $payment = $this->payment::where(['id' => $request->input('payment_id')])->first();
        if ($payment === null) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        $id = $this->orderNamedIn(request: $request);
        $order = $this->order(id: $id);
        if ($this->mayBeCaptured(order: $order, payment: $payment)) {
            $state = $this->capture(orderId: $id, payment: $payment);
        } else {
            $this->keepTheRefusalsIn(order: $order, payment: $payment);
            $state = $this->stateOf(order: $order, id: $id);
        }

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    /** An order the customer agreed to and never came back from is not captured here: its money is taken only while the customer looks on. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $id): GatewayTransactionState => $this->stateOf(order: $this->order(id: $id), id: $id),
        );
    }

    /** The order the customer is sent back with, empty for anything that is none of PayPal's. */
    private function orderNamedIn(Request $request): string
    {
        $id = $request->input('token');

        return is_string($id) && preg_match('/\A[A-Z0-9]{1,36}\z/', $id) === 1 ? $id : '';
    }

    /** What PayPal says of the order it calls by this id. */
    private function order(string $id): GatewayAnswer
    {
        if ($id === '') {
            return GatewayAnswer::of(decoded: null);
        }

        return $this->ask(call: fn (PendingRequest $http): Response => $http->get($this->base_url . '/v2/checkout/orders/' . rawurlencode($id)));
    }

    /** Whether the customer agreed to pay with this order just what this payment still waits for. */
    private function mayBeCaptured(GatewayAnswer $order, PaymentRequest $payment): bool
    {
        if ($order->text('status') !== self::APPROVED || $order->text('purchase_units.0.reference_id') !== $payment->id) {
            return false;
        }

        $amount = $order->text('purchase_units.0.amount.value');
        $currency = $order->text('purchase_units.0.amount.currency_code');

        return app(GatewayConfirmations::class)->thePaymentItSettles(
            gateway: self::GATEWAY,
            paymentId: $payment->id,
            reference: $order->text('id'),
            minorUnits: is_numeric($amount) ? CurrencyMinorUnit::of(amount: $amount, currencyCode: $currency) : null,
            currency: $currency,
        ) !== null;
    }

    /**
     * Takes the money of an order, once, and says what became of it.
     *
     * This shop is sent no notification by PayPal, so this is the last it hears of the payment. An answer that does not say whether the money was taken
     * -- none at all, or that another request was quicker -- is therefore followed by a look at PayPal's record of the order.
     *
     * That answer may be about an order the customer agreed to before, whose capture PayPal was still looking at: it is the first answer to this request
     * id. What became of that order comes first. Where it was paid it settles the payment, and only where it was refused is this one captured.
     */
    private function capture(string $orderId, PaymentRequest $payment): GatewayTransactionState
    {
        $captureId = $this->captureIdOf(payment: $payment);
        $refusal = '';
        $captured = $this->ask(call: function (PendingRequest $http) use ($orderId, $captureId, &$refusal): Response {
            $response = $http
                ->withHeaders(['PayPal-Request-Id' => $captureId, 'Prefer' => 'return=representation'])
                ->withBody('', 'application/json')
                ->post($this->base_url . '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture');
            $refusal = $response->unprocessableContent() ? GatewayAnswer::of(decoded: $response->json())->text('details.0.issue') : '';

            return $response;
        });

        if ($refusal !== '') {
            $this->keepAsRefused(payment: $payment, refused: [$captureId]);
        }
        if (in_array($refusal, self::DECLINED_FOR, true)) {
            return GatewayTransactionState::refused(reference: $orderId, merchantReference: $payment->id);
        }

        $answeredFor = $captured->text('id') ?: $orderId;
        $order = $this->stateOf(order: $captured, id: $answeredFor)->isUnknown() ? $this->order(id: $answeredFor) : $captured;
        $isARefusalNotKnownBefore = $this->keepTheRefusalsIn(order: $order, payment: $payment);

        return $isARefusalNotKnownBefore && $answeredFor !== $orderId
            ? $this->capture(orderId: $orderId, payment: $payment)
            : $this->stateOf(order: $order, id: $answeredFor);
    }

    /**
     * PAID and REFUSED on PayPal's own word for the captures of an order, about the payment the order was opened for.
     *
     * Its word for the order is not enough: one that PayPal calls completed may hold a capture that was declined, or that it is still looking at.
     */
    private function stateOf(GatewayAnswer $order, string $id): GatewayTransactionState
    {
        $payment = $order->text('purchase_units.0.reference_id');
        $isOfThisShop = Str::isUuid($payment);
        $captures = $this->capturesOf(order: $order);
        $isTaken = isset($captures[self::TAKEN]);
        $tookNothing = $captures === []
            ? $order->text('status') === self::VOIDED
            : array_diff(array_keys($captures), self::NOT_TAKEN) === [];

        return match (true) {
            $isOfThisShop && $isTaken => $order->paidInWholeUnits(
                reference: 'id',
                amount: $captures[self::TAKEN] . '.amount.value',
                currency: $captures[self::TAKEN] . '.amount.currency_code',
                merchantReference: $payment,
            ),
            $isOfThisShop && $tookNothing => GatewayTransactionState::refused(reference: $order->text('id'), merchantReference: $payment),
            default => GatewayTransactionState::unknown(
                reference: $id,
                said: implode(', ', array_keys($captures)) ?: $order->text('status'),
                saysTaken: $isTaken,
            ),
        };
    }

    /** @return array<string, string> PayPal's word for what became of a capture of this order => where the capture stands in its answer */
    private function capturesOf(GatewayAnswer $order): array
    {
        return $this->placesOf(answer: $order, list: 'purchase_units.0.payments.captures', named: 'status');
    }

    /**
     * Where each entry of a list in PayPal's answer stands, by the entry's own word for what it is.
     *
     * @return array<string, string> the word => the path of the entry
     */
    private function placesOf(GatewayAnswer $answer, string $list, string $named): array
    {
        $places = [];
        for ($entry = 0; ($word = $answer->text("$list.$entry.$named")) !== ''; $entry++) {
            $places[$word] = "$list.$entry";
        }

        return $places;
    }

    /**
     * The id PayPal knows a repeated capture by: the same for the same payment, so a request that is sent twice takes the money once.
     *
     * PayPal answers an id it has seen with what it answered the first time. That is what is wanted of an answer that got lost, and not after a refusal: a
     * customer whose card was declined and who comes back with another one would be told of the first card again. So a refusal is followed by a new id.
     */
    private function captureIdOf(PaymentRequest $payment): string
    {
        return Uuid::uuid5($payment->id, 'capture after refusals: ' . count($this->refusalsOf(payment: $payment)))->toString();
    }

    /** @return list<string> */
    private function refusalsOf(PaymentRequest $payment): array
    {
        return json_decode((string) $payment->additional_data, true)[self::REFUSED_CAPTURES] ?? [];
    }

    /** Keeps what PayPal refused of this payment's order, whenever it is that PayPal says so. False where nothing of it is news. */
    private function keepTheRefusalsIn(GatewayAnswer $order, PaymentRequest $payment): bool
    {
        if ($order->text('purchase_units.0.reference_id') !== $payment->id) {
            return false;
        }

        $refused = Arr::only($this->capturesOf(order: $order), self::NOT_TAKEN);

        return $this->keepAsRefused(
            payment: $payment,
            refused: array_map(static fn (string $capture): string => $order->text($capture . '.id'), array_values($refused)),
        );
    }

    /**
     * A refusal is kept by its name and once, because the page of a refused order may be opened again, and that is no reason for a new request id.
     *
     * @param list<string> $refused
     */
    private function keepAsRefused(PaymentRequest $payment, array $refused): bool
    {
        $known = $this->refusalsOf(payment: $payment);
        $news = array_diff($refused, $known);
        if ($news === []) {
            return false;
        }

        $data = (object) json_decode((string) $payment->additional_data);
        $data->{self::REFUSED_CAPTURES} = [...$known, ...$news];

        return $payment->update(['additional_data' => json_encode($data)]);
    }

    /**
     * What PayPal answers to a call it takes from this shop alone.
     *
     * @param Closure(PendingRequest): Response $call
     */
    private function ask(Closure $call): GatewayAnswer
    {
        $token = $this->accessToken();

        return $token === ''
            ? GatewayAnswer::of(decoded: null)
            : GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $call($http->withToken($token)));
    }

    /** The key PayPal gives this shop for its other calls, empty when it gives none. */
    private function accessToken(): string
    {
        if (!$this->config_values) {
            return '';
        }

        return $this->access_token ??= GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withBasicAuth($this->config_values->client_id ?? '', $this->config_values->client_secret ?? '')
            ->asForm()
            ->post($this->base_url . '/v1/oauth2/token', ['grant_type' => 'client_credentials']))->text('access_token');
    }
}
