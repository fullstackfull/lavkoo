<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Services\Payments\AddressOfAProvider;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayReturnVerification;
use App\Services\Payments\GatewayTransactionState;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PaytabsController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores PayTabs' settings and its payments under. */
    private const GATEWAY = 'paytabs';

    /** The only transaction this shop starts. PayTabs writes the same letters on a refund, a void and an authorisation, and none of those is a payment. */
    private const SALE = 'sale';

    /** PayTabs' letter for money it took. On hold and pending, H and P, are not among its refusals either: the money may still be taken. */
    private const TAKEN = 'A';

    /** Declined, error, expired, cancelled by the customer, voided. */
    private const NOT_TAKEN = ['D', 'E', 'X', 'C', 'V'];

    private mixed $config_values = null;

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

    public function payment(Request $request): JsonResponse|RedirectResponse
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
        if (!$this->takesTheAccountOf(payment: $payment_data)) {
            return $this->payment_response($payment_data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($payment_data['payer_information']);
        $returnAddress = route('paytabs.callback', ['payment_id' => $payment_data->id]);

        $started = $this->ask(path: 'payment/request', fields: [
            "tran_type" => self::SALE,
            "tran_class" => "ecom",
            "cart_id" => $payment_data->id,
            "cart_currency" => $payment_data->currency_code,
            "cart_amount" => CurrencyMinorUnit::inWholeUnits(amount: $payment_data->payment_amount, currencyCode: $payment_data->currency_code),
            "cart_description" => "products",
            "paypage_lang" => "en",
            "callback" => $returnAddress, // Nullable - Must be HTTPS, otherwise no post data from paytabs
            "return" => $returnAddress, // Must be HTTPS, otherwise no post data from paytabs , must be relative to your site URL
            "customer_details" => [
                "name" => $payer->name ?? null,
                "email" => $payer->email ?? null,
                "phone" => $payer->phone ?? "000000",
                "street1" => "N/A",
                "city" => "N/A",
                "state" => "N/A",
                "country" => "N/A",
                "zip" => "00000"
            ],
            "shipping_details" => [
                "name" => "N/A",
                "email" => "N/A",
                "phone" => "N/A",
                "street1" => "N/A",
                "city" => "N/A",
                "state" => "N/A",
                "country" => "N/A",
                "zip" => "0000"
            ],
            "user_defined" => [
                "udf9" => "UDF9",
                "udf3" => "UDF3"
            ]
        ]);
        GatewayReferencesOfAPayment::keep(payment: $payment_data, reference: $started->text('tran_ref'));
        $page = $started->text('redirect_url');

        return $page === '' ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200) : redirect()->away($page);
    }

    /**
     * The one address PayTabs sends both of its answers to: its server posts a notification, and the customer's browser brings a form.
     *
     * Each is signed, and each only names a transaction: what became of it is what PayTabs answers when the server asks. The notification is the one that
     * settles the payment of a customer who closed the page after paying, and the two together settle it once.
     */
    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request->input('payment_id')])->first();
        // Whose signature it has to be is read off the payment, so a delivery about it that another merchant signed does not hold.
        $reference = $payment !== null && $this->takesTheAccountOf(payment: $payment) ? $this->referenceSignedIn(request: $request) : '';
        if ($reference === '') {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        $state = $this->stateOf(transaction: $this->ask(path: 'payment/query', fields: ['tran_ref' => $reference]), asked: $reference);
        $page = app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state);

        return $request->isJson() ? $this->answerToTheNotification(payment: $payment, state: $state) : $this->payment_response($payment, $page);
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $reference): GatewayTransactionState => $this->stateOf(
                transaction: $this->ask(path: 'payment/query', fields: ['tran_ref' => $reference]),
                asked: $reference,
            ),
        );
    }

    public function response(Request $request)
    {
        return response()->json($this->response_formatter(GATEWAYS_DEFAULT_200), 200);
    }

    /** @param array<string, mixed> $fields */
    private function ask(string $path, array $fields): GatewayAnswer
    {
        $address = rtrim($this->config_values->base_url ?? '', '/') . '/' . $path;
        $connection = app(AddressOfAProvider::class)->connection(gateway: self::GATEWAY, address: $address);

        return $connection === null ? GatewayAnswer::of(decoded: null) : GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withOptions($connection)
            ->withHeaders(['authorization' => $this->config_values->server_key ?? ''])
            ->post($address, $fields + ['profile_id' => $this->config_values->profile_id ?? null]));
    }

    /** The transaction named in what PayTabs signed, empty where its signature does not hold. */
    private function referenceSignedIn(Request $request): string
    {
        if ($request->isJson()) {
            return $this->isSigned(content: $request->getContent(), signature: $request->header('Signature'))
                ? GatewayAnswer::of(decoded: $request->json()->all())->text('tran_ref')
                : '';
        }

        // The form is signed over its filled fields, in the order of their names.
        $form = GatewayAnswer::sentIn(request: $request);
        $fields = array_filter(Arr::except($form->signedValues(), 'signature'));
        ksort($fields);

        return $this->isSigned(content: http_build_query($fields), signature: $form->text('signature')) ? $form->text('tranRef') : '';
    }

    private function isSigned(string $content, ?string $signature): bool
    {
        return app(GatewayReturnVerification::class)->signatureHolds(
            algorithm: 'sha256',
            signedString: $content,
            provided: $signature,
            secret: $this->config_values->server_key ?? null,
        );
    }

    /** PAID and REFUSED on PayTabs' own letter for a sale, about the payment whose id it was started with as the cart. */
    private function stateOf(GatewayAnswer $transaction, string $asked): GatewayTransactionState
    {
        $payment = $transaction->text('cart_id');
        $letter = $transaction->text('payment_result.response_status');

        // A refund is a transaction of its own under the cart it gives back, and its letter is about that.
        $isASale = in_array(strtolower($transaction->text('tran_type')), ['', self::SALE], true);
        $isOfThisShop = $isASale && Str::isUuid($payment);

        return match (true) {
            $isOfThisShop && $letter === self::TAKEN => $transaction->paidInWholeUnits(
                reference: 'tran_ref',
                amount: $this->amountTakenIn(transaction: $transaction),
                currency: 'cart_currency',
                merchantReference: $payment,
            ),
            $isOfThisShop && in_array($letter, self::NOT_TAKEN, true) => GatewayTransactionState::refused(
                reference: $transaction->text('tran_ref'),
                merchantReference: $payment,
            ),
            default => GatewayTransactionState::unknown(reference: $asked, said: $letter, saysTaken: $isASale && $letter === self::TAKEN),
        };
    }

    /** The field that says how much of the cart was paid. A card charged in its owner's currency is charged another figure for the same cart. */
    private function amountTakenIn(GatewayAnswer $transaction): string
    {
        return $transaction->text('tran_currency') === $transaction->text('cart_currency')
            ? WhatAGatewayTook::fieldOf(answer: $transaction, asked: 'cart_amount', taken: 'tran_total')
            : 'cart_amount';
    }

    /** PayTabs' server gets an answer and never a page. While the outcome is not known it is told so, and can send its notification again. */
    private function answerToTheNotification(PaymentRequest $payment, GatewayTransactionState $state): JsonResponse
    {
        return $state->isUnknown() && !$payment->is_paid
            ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 503)
            : response()->json($this->response_formatter(GATEWAYS_DEFAULT_200), 200);
    }
}
