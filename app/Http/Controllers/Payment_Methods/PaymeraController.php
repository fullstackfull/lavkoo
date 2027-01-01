<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Monitoring\Support\Redactor;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\SettlesAConfirmedPayment;
use App\Traits\Processor;
use Brian2694\Toastr\Facades\Toastr;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Paymera is told a terminal and a figure, and never a currency: the terminal takes the figure in the currency it was set up for. So a payment in any other
 * currency has to be stopped here, because nothing after this place could tell. Which one the terminal takes is known to the operator alone, who records
 * it with the gateway's other settings; until then a payment goes on in any currency the platform offers Paymera for.
 *
 * Paymera's answer about a payment is known here to carry a status and a reference of its own (docs/integrations/paymera.md). It is asked about one payment
 * by the id Paymera gave that payment, and a payment it says it accepted is settled at the figure it was created with. Nobody has shown this code whether the
 * answer states that figure too: where it does, under the name it was asked for by, it has to be the same.
 */
class PaymeraController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    private const GATEWAY = 'paymera';

    /** The setting that lets this gateway take whole amounts alone. */
    public const WHOLE_AMOUNTS_ONLY = 'whole_amounts_only';

    private const TEST_BASE_URL = 'https://egate-t.paymera.cc';
    private const LIVE_BASE_URL = 'https://egate.paymera.cc';

    private PaymentRequest $payment;
    private ?object $values = null;
    private string $baseUrl = self::TEST_BASE_URL;

    /** Why this gateway cannot take a payment as it is set up, in words an operator can act on, or null when it can. */
    private ?string $configurationGap = null;

    public function __construct(PaymentRequest $payment)
    {
        $config = $this->payment_config('paymera', 'payment_config');

        if (!is_null($config) && $config->mode == 'live') {

            $this->values = json_decode($config->live_values);
            $this->baseUrl = self::LIVE_BASE_URL;

        } elseif (!is_null($config) && $config->mode == 'test') {

            $this->values = json_decode($config->test_values);
            $this->baseUrl = self::TEST_BASE_URL;
        }

        $this->configurationGap = match (true) {
            is_null($config) => 'no addon_settings row for key_name=paymera settings_type=payment_config',
            !in_array($config->mode, ['live', 'test'], true) => 'mode is ' . var_export($config->mode, true) . ', expected "live" or "test"',
            default => $this->gapIn(values: $this->values, column: $config->mode . '_values'),
        };

        $this->payment = $payment;
    }

    /** Which of the settings a payment needs are missing from the set the gateway's own mode reads. */
    private function gapIn(?object $values, string $column): ?string
    {
        if (!is_object($values)) {
            return $column . ' is empty or not valid JSON';
        }

        $needed = $this->signsWithTheSecretKey() ? ['terminal_id', 'token'] : ['terminal_id', 'username', 'token'];
        $missing = array_values(array_filter($needed, static fn (string $field): bool => empty($values->$field ?? null)));

        return $missing === [] ? null : $column . ' has no ' . implode(', ', $missing);
    }

    /**
     * Create Paymera payment and redirect customer
     * to Paymera hosted payment page.
     */
    public function index(
        Request $request
    ): JsonResponse|Redirector|RedirectResponse|Application {

        $validator = Validator::make(
            $request->all(),
            [
                'payment_id' => 'required|uuid',
            ]
        );

        if ($validator->fails()) {

            return response()->json(
                $this->response_formatter(
                    GATEWAYS_DEFAULT_400,
                    null,
                    $this->error_processor($validator)
                ),
                400
            );
        }

        $data = $this->payment::where([
                'id' => $request['payment_id'],
            ])
            ->where('is_paid', 0)
            ->first();

        if (!isset($data)) {

            return response()->json(
                $this->response_formatter(
                    GATEWAYS_DEFAULT_204
                ),
                200
            );
        }

        if (!$this->isConfigured()) {
            return $this->paymentFailed($data, 'gateway_not_configured: ' . $this->configurationGap);
        }

        if (!$this->takesTheCurrencyOf(payment: $data)) {
            return $this->paymentFailed(data: $data, reason: 'the_terminal_does_not_take_this_currency', fireHook: false);
        }

        if ($this->hasNoFigureFor(payment: $data)) {
            return $this->anotherWayFor(payment: $data);
        }

        $callbackUrl = route(
            'paymera.callback',
            [
                'payment_id' => $data->id,
            ]
        );

        $body = [
            'lang' => $this->lang(),
            'terminalId' => (string) $this->values->terminal_id,

            'amount' => $this->figureOf(payment: $data),

            'callbackURL' => $callbackUrl,
            'triggerURL' => $callbackUrl,
            'notes' => 'Payment ' . $data->id,
        ];

        try {

            $response = Http::withHeaders($this->requestHeaders())
                ->timeout(30)
                ->post(
                    $this->baseUrl . '/api/create-payment',
                    $body
                );

        } catch (\Throwable $e) {

            return $this->paymentFailed($data, 'create_payment_unreachable: ' . class_basename($e));
        }

        $json = $response->json();

        if (
            is_array($json)
            && (int) ($json['ErrorCode'] ?? -1) === 0
            && !empty($json['Data']['url'])
        ) {

            $additional = json_decode(
                $data->additional_data,
                true
            ) ?: [];

            $additional['paymera_payment_id']
                = $json['Data']['paymentId'] ?? null;

            $this->payment::where([
                'id' => $data->id,
            ])->update([
                'additional_data' => json_encode(
                    $additional
                ),
            ]);
            GatewayReferencesOfAPayment::keep(payment: $data, reference: (string) $additional['paymera_payment_id']);

            return redirect()->away(
                $json['Data']['url']
            );
        }

        return $this->paymentFailed($data, $this->refusal(call: 'create_payment', httpStatus: $response->status(), json: $json));
    }

    /**
     * Paymera callback / trigger.
     */
    public function callback(
        Request $request
    ): Redirector|RedirectResponse|Application {

        $data = $this->payment::where([
            'id' => $request['payment_id'],
        ])->first();

        if (!isset($data)) {
            return redirect()->route('payment-fail');
        }

        /*
         * Callback may reach us more than once.
         */
        if ((int) $data->is_paid === 1) {

            return $this->payment_response(
                $data,
                'success'
            );
        }

        $additional = json_decode(
            $data->additional_data,
            true
        ) ?: [];

        $paymeraId =
            $additional['paymera_payment_id'] ?? null;

        if (
            empty($paymeraId)
            || !$this->isConfigured()
        ) {

            return $this->paymentFailed(
                $data,
                empty($paymeraId) ? 'no_paymera_payment_id' : 'gateway_not_configured: ' . $this->configurationGap,
                false
            );
        }

        /*
         * Check payment status directly with Paymera.
         */
        try {

            $response = Http::withHeaders($this->requestHeaders())
                ->timeout(30)
                ->get(
                    $this->baseUrl
                    . '/api/get-payment-status/'
                    . $paymeraId
                );

        } catch (\Throwable $e) {

            // Nothing was learned about the payment, so nothing is said of it: neither the failure hook nor a line that calls it failed.
            return $this->payment_response($data, 'fail');
        }

        $json = $response->json();

        if (
            !is_array($json)
            || (int) ($json['ErrorCode'] ?? -1) !== 0
        ) {

            return $this->paymentFailed(
                $data,
                $this->refusal(call: 'get_payment_status', httpStatus: $response->status(), json: $json),
                false
            );
        }

        $status =
            $json['Data']['status'] ?? null;

        /*
         * Payment accepted.
         */
        if ($status === 'A') {

            return $this->concludeAnAcceptedPayment(
                payment: $data,
                reference: (string) (($json['Data']['rrn'] ?? '') ?: $paymeraId),
                statedFigure: $json['Data']['amount'] ?? null,
            );
        }

        /*
         * P = pending.
         * Do not execute failure hook yet.
         */
        if ($status === 'P') {

            return $this->payment_response(
                $data,
                'fail'
            );
        }

        /*
         * F = failed
         * C = cancelled
         */
        return $this->paymentFailed(
            $data,
            $this->refusal(call: 'get_payment_status', httpStatus: $response->status(), json: $json, status: $status),
            in_array(
                $status,
                ['F', 'C'],
                true
            )
        );
    }

    /**
     * A payment Paymera says it accepted.
     *
     * It is settled in the one place that writes a payment as paid: once for a payment, and once for a reference of Paymera's. A payment whose currency
     * this terminal does not take was taken in another, at the same figure, and one at another figure is not what was asked for. Neither is settled as if it
     * had been paid: it stays open, and the line says that Paymera has the money.
     */
    private function concludeAnAcceptedPayment(PaymentRequest $payment, string $reference, mixed $statedFigure): Redirector|RedirectResponse|Application
    {
        $isAnother = $this->whyItIsAnother(payment: $payment, statedFigure: $statedFigure);
        if ($isAnother !== null) {
            Log::critical('gateway.outcome_not_known', [
                'gateway' => self::GATEWAY,
                'payment' => $payment->id,
                'reference' => $reference,
                'said' => $isAnother,
                'says_taken' => true,
            ]);

            return $this->paymentFailed(data: $payment, reason: $isAnother, fireHook: false);
        }

        $settled = app(SettlesAConfirmedPayment::class)->settle(
            gateway: self::GATEWAY,
            paymentId: (string) $payment->id,
            reference: $reference,
            minorUnits: CurrencyMinorUnit::of(amount: $payment->payment_amount, currencyCode: $payment->currency_code),
            currency: (string) $payment->currency_code,
        );
        if ($settled !== null) {
            $this->runSuccessHook($settled);
        }

        return $this->payment_response($payment->refresh(), $payment->is_paid ? 'success' : 'fail');
    }

    /** Why an accepted payment is not the one that was asked for, or null where it is. */
    private function whyItIsAnother(PaymentRequest $payment, mixed $statedFigure): ?string
    {
        return match (true) {
            !$this->takesTheCurrencyOf(payment: $payment) => 'accepted, in a currency this terminal does not take',
            $statedFigure !== null && (!is_numeric($statedFigure) || (float) $statedFigure !== (float) $this->figureOf(payment: $payment)) => 'accepted, at another figure',
            default => null,
        };
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->isConfigured()) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $id): GatewayTransactionState => $this->stateOf(payment: $payment, paymeraId: $id),
            // A payment started before every attempt was kept holds the last one alone.
            otherwise: json_decode((string) $payment->additional_data, true)['paymera_payment_id'] ?? null,
        );
    }

    private function stateOf(PaymentRequest $payment, string $paymeraId): GatewayTransactionState
    {
        $answer = GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withHeaders($this->requestHeaders())
            ->get($this->baseUrl . '/api/get-payment-status/' . rawurlencode($paymeraId)));
        if ($answer->text('ErrorCode') !== '0' || $answer->text('Data.status') !== 'A') {
            return GatewayTransactionState::unknown();
        }

        $reference = $answer->text('Data.rrn') ?: $paymeraId;
        $isAnother = $this->whyItIsAnother(payment: $payment, statedFigure: $answer->text('Data.amount') === '' ? null : $answer->text('Data.amount'));

        return $isAnother !== null
            ? GatewayTransactionState::unknown(reference: $reference, said: $isAnother, saysTaken: true)
            : GatewayTransactionState::paid(
                reference: $reference,
                minorUnits: CurrencyMinorUnit::of(amount: $payment->payment_amount, currencyCode: $payment->currency_code),
                currency: (string) $payment->currency_code,
            );
    }

    /** The figure Paymera is asked for: whole units of the terminal's currency, which is the only kind it is told. */
    private function figureOf(PaymentRequest $payment): int
    {
        return (int) round((float) $payment->payment_amount);
    }

    /**
     * Whether this payment is not a whole figure and the shop has said it sends whole ones alone. A payment that was started before it said so was asked for
     * at the rounded figure, and is read at that one: this is asked when a payment starts and at no other time.
     */
    private function hasNoFigureFor(PaymentRequest $payment): bool
    {
        return (string) ($this->values->{self::WHOLE_AMOUNTS_ONLY} ?? '') === '1'
            && BigDecimal::of((string) $payment->payment_amount)->stripTrailingZeros()->getScale() > 0;
    }

    /** Nothing was asked of Paymera and nothing has become of the payment. A customer who pays for a basket on the website chooses again. */
    private function anotherWayFor(PaymentRequest $payment): Redirector|RedirectResponse|Application
    {
        if ($payment->payment_platform !== 'web' || $payment->success_hook !== HookOfASettledPayment::WRITES_THE_ORDERS) {
            return $this->paymentFailed(data: $payment, reason: 'the_terminal_takes_whole_amounts_only', fireHook: false);
        }

        Toastr::error(translate('this_way_takes_whole_amounts_only_choose_another_way'));

        return redirect()->route('checkout-payment');
    }

    /** Whether this terminal takes the currency of the payment: one the platform offers Paymera for, and the recorded one where one is. */
    private function takesTheCurrencyOf(PaymentRequest $payment): bool
    {
        return app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: self::GATEWAY, currencyCode: (string) $payment->currency_code);
    }

    /**
     * A failing hook must not undo a payment Paymera has accepted, so it is logged and the response still succeeds.
     * The log carries the payment id, the exception class and where it was thrown, never the message or the payload.
     */
    private function runSuccessHook(PaymentRequest $paymentRequest): void
    {
        try {
            app(HookOfASettledPayment::class)->run(payment: $paymentRequest);
        } catch (\Throwable $error) {
            Log::error('Paymera success hook failed', [
                'payment_id' => $paymentRequest->id,
                'exception' => $error::class,
                'file' => $error->getFile(),
                'line' => $error->getLine(),
            ]);
        }
    }

    /**
     * Paymera has two ways of knowing a shop. One is given a secret key, which the owner writes on the gateway's settings or the server keeps as PAYMERA_SECRET_KEY, and which is never written in source; the other is given
     * a user name with its token, and has no such key. Which of them this shop is, is told by the key being there.
     *
     * @return array<string, string>
     */
    private function requestHeaders(): array
    {
        $common = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];

        if (!$this->signsWithTheSecretKey()) {
            return $common + ['Authorization' => 'Basic ' . base64_encode($this->values->username . ':' . $this->values->token)];
        }

        return $common + [
            'username' => (string) $this->values->token,
            'Authorization' => 'Bearer ' . $this->values->token,
            'X-Secret-Key' => $this->secretKey(),
            'X-Platform' => (string) config('services.paymera.platform'),
        ];
    }

    private function signsWithTheSecretKey(): bool
    {
        return $this->secretKey() !== '';
    }

    /** The one written in the panel, for the mode the gateway is in; the server's own where none is. */
    private function secretKey(): string
    {
        $written = trim((string) ($this->values->secret_key ?? ''));

        return $written !== '' ? $written : (string) config('services.paymera.secret_key');
    }

    private function isConfigured(): bool
    {
        return $this->configurationGap === null;
    }

    private function lang(): string
    {
        return LanguageOfAFolder::isArabic(app()->getLocale()) ? 'ar' : 'en';
    }

    /** What Paymera answered, in the few words a line of the log can keep. */
    private function refusal(string $call, int $httpStatus, mixed $json, ?string $status = null): string
    {
        $parts = [$call, 'http=' . $httpStatus];

        if ($status !== null) {
            $parts[] = 'status=' . $status;
        }

        if (is_array($json)) {
            $parts[] = 'code=' . (is_scalar($json['ErrorCode'] ?? null) ? $json['ErrorCode'] : '?');

            if (!empty($json['Message']) && is_scalar($json['Message'])) {
                $parts[] = 'msg=' . $json['Message'];
            }
        }

        return implode(' ', $parts);
    }

    /** The customer is told the payment failed; the reason goes to the log and to the failure hook, without anything secret in it. */
    private function paymentFailed(PaymentRequest $data, string $reason, bool $fireHook = true): Redirector|RedirectResponse|Application
    {
        $reason = Str::limit(app(Redactor::class)->text($reason), 180, '');

        Log::warning('Paymera payment failed', ['payment_id' => $data->id, 'reason' => $reason, 'hook_fired' => $fireHook]);

        // On the model in hand and never saved: the hook records which gateway refused and why, and the stored payment stays as it was.
        $data->failure_reason = $reason;
        $data->payment_method = self::GATEWAY;

        if ($fireHook && function_exists($data->failure_hook)) {
            call_user_func($data->failure_hook, $data);
        }

        return $this->payment_response($data, 'fail');
    }
}
