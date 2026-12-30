<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\SaysWhatBecameOfAPayment;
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
use Illuminate\Support\Str;

class SslCommerzPaymentController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    /** The key this shop stores SSLCommerz's settings and its payments under. */
    private const GATEWAY = 'ssl_commerz';

    private const LIVE_HOST = 'https://securepay.sslcommerz.com';

    private const SANDBOX_HOST = 'https://sandbox.sslcommerz.com';

    /** Where a payment is started, and where SSLCommerz is asked what became of one. */
    private const START_PATH = '/gwprocess/v4/api.php';

    private const VALIDATION_PATH = '/validator/api/validationserverAPI.php';

    /** Where SSLCommerz is asked which payments it knows by a reference of the shop's. */
    private const SEARCH_PATH = '/validator/api/merchantTransIDvalidationAPI.php';

    /** The longest reference a payment may be started with at SSLCommerz. A payment's own id is longer, so it travels in `value_a`. */
    private const LONGEST_REFERENCE = 30;

    /** SSLCommerz's words for money it took, the second being the first said again to a shop that asks twice, and its words for money it did not. */
    private const TAKEN = ['VALID', 'VALIDATED'];

    private const NOT_TAKEN = ['FAILED', 'CANCELLED'];

    private $store_id;
    private $store_password;
    private string $host = self::SANDBOX_HOST;
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->payment_config(self::GATEWAY, 'payment_config');
        $values = null;
        if (!is_null($config) && $config->mode == 'live') {
            $values = json_decode($config->live_values);
        } elseif (!is_null($config) && $config->mode == 'test') {
            $values = json_decode($config->test_values);
        }

        // A configuration row whose mode is neither "live" nor "test" leaves the credential blob
        // unread, and reading a property off it then throws — in the CONSTRUCTOR, which Laravel runs
        // whenever it gathers this route's middleware. So one malformed settings row took down
        // `route:list`, every page that enumerates routes, and this gateway's own endpoints. Guarded
        // rather than assumed: an unusable configuration is a gateway that cannot take a payment,
        // which is what the readiness check reports, not a fatal error.
        if ($config && $values) {
            $this->store_id = $values->store_id;
            $this->store_password = $values->store_password;
            $this->host = $config->mode == 'live' ? self::LIVE_HOST : self::SANDBOX_HOST;
        }
        $this->payment = $payment;
        $this->user = $user;
    }

    public function index(Request $request): JsonResponse|RedirectResponse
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

        $payer_information = json_decode($data['payer_information']);

        $post_data = array();
        $post_data['store_id'] = $this->store_id;
        $post_data['store_passwd'] = $this->store_password;
        $post_data['total_amount'] = CurrencyMinorUnit::inWholeUnits(amount: $data['payment_amount'], currencyCode: $data['currency_code']);
        $post_data['currency'] = $data['currency_code'];
        $post_data['tran_id'] = Str::random(self::LONGEST_REFERENCE);
        GatewayReferencesOfAPayment::keep(payment: $data, reference: $post_data['tran_id']);

        $post_data['success_url'] = url('/') . '/payment/sslcommerz/success?payment_id=' . $data['id'];
        $post_data['fail_url'] = url('/') . '/payment/sslcommerz/failed?payment_id=' . $data['id'];
        $post_data['cancel_url'] = url('/') . '/payment/sslcommerz/canceled?payment_id=' . $data['id'];

        # CUSTOMER INFORMATION
        $post_data['cus_name'] = $payer_information->name;
        $post_data['cus_email'] = $payer_information->email && $payer_information->email != '' ? $payer_information->email : 'example@example.com';
        $post_data['cus_add1'] = 'N/A';
        $post_data['cus_add2'] = "";
        $post_data['cus_city'] = "";
        $post_data['cus_state'] = "";
        $post_data['cus_postcode'] = "";
        $post_data['cus_country'] = "";
        $post_data['cus_phone'] = $payer_information->phone ?? '0000000000';
        $post_data['cus_fax'] = "";

        # SHIPMENT INFORMATION
        $post_data['ship_name'] = "N/A";
        $post_data['ship_add1'] = "N/A";
        $post_data['ship_add2'] = "N/A";
        $post_data['ship_city'] = "N/A";
        $post_data['ship_state'] = "N/A";
        $post_data['ship_postcode'] = "N/A";
        $post_data['ship_phone'] = "";
        $post_data['ship_country'] = "N/A";

        $post_data['shipping_method'] = "NO";
        $post_data['product_name'] = "N/A";
        $post_data['product_category'] = "N/A";
        $post_data['product_profile'] = "service";

        # OPTIONAL PARAMETERS, WHICH SSLCOMMERZ REPORTS BACK AS THEY WERE SENT: THE FIRST SAYS WHICH PAYMENT THE MONEY IS FOR
        $post_data['value_a'] = $data['id'];
        $post_data['value_b'] = "ref002";
        $post_data['value_c'] = "ref003";
        $post_data['value_d'] = "ref004";

        $answer = GatewayAnswer::to(
            gateway: self::GATEWAY,
            call: fn (PendingRequest $http): Response => $http->asMultipart()->post($this->host . self::START_PATH, $post_data),
        );

        if ($answer->isEmpty()) {
            return back();
        }

        $page = $answer->text('GatewayPageURL');

        return $page === '' ? response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200) : redirect()->away($page);
    }

    /**
     * Where SSLCommerz sends the customer after a payment that went through.
     *
     * The signature says the post is SSLCommerz's. What was paid, in which currency and for which payment is SSLCommerz's own answer to the validation
     * call.
     */
    public function success(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        $posted = GatewayAnswer::sentIn(request: $request);
        $signed = $this->signedFieldsOf(payment: $payment, posted: $posted);
        if ($payment->is_paid && $payment->transaction_id === $signed->text('tran_id')) {
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        $state = $signed->isEmpty()
            ? GatewayTransactionState::unknown()
            : $this->stateValidatedBy(payment: $payment, reference: $signed->text('tran_id'), validationId: $posted->text('val_id'));

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    public function failed(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        return $this->returnedUnpaid(request: $request, flag: ConcludesAGatewayReturn::FAIL);
    }

    public function canceled(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        return $this->returnedUnpaid(request: $request, flag: 'cancel');
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        return GatewayReferencesOfAPayment::theOneThatWasPaid(payment: $payment, ask: $this->stateOfTheOneStartedAs(...));
    }

    /** Finds the payment by the shop's own reference, and has SSLCommerz say what became of it where every return has it said. */
    private function stateOfTheOneStartedAs(string $reference): GatewayTransactionState
    {
        $found = GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http->get($this->host . self::SEARCH_PATH, [
            'tran_id' => $reference,
            'store_id' => $this->store_id,
            'store_passwd' => $this->store_password,
            'format' => 'json',
        ]));

        foreach ($found->entries('element') as $one) {
            if (in_array($one->text('status'), self::TAKEN, true)) {
                return $this->stateOf(answer: $this->validationOf(validationId: $one->text('val_id')));
            }
        }

        return GatewayTransactionState::unknown();
    }

    /** Where SSLCommerz sends the customer when no money was taken. Its signed word, about the payment it names, is what fails that payment. */
    private function returnedUnpaid(Request $request, string $flag): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        $signed = $this->signedFieldsOf(payment: $payment, posted: GatewayAnswer::sentIn(request: $request));
        $state = in_array($signed->text('status'), self::NOT_TAKEN, true) && Str::isUuid($signed->text('value_a'))
            ? GatewayTransactionState::refused(reference: $signed->text('tran_id'), merchantReference: $signed->text('value_a'))
            : GatewayTransactionState::unknown();
        app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state);

        // Only a front end that is sent a flag tells a cancelled payment from a failed one: the shop itself has one page for both.
        $isSentAFlag = in_array($payment->payment_platform, ['web', 'app'], true) && $payment->external_redirect_link !== null;

        return $this->payment_response($payment, $isSentAFlag ? $flag : ConcludesAGatewayReturn::FAIL);
    }

    /** What the validation call says of a payment SSLCommerz sent the customer back from as paid. */
    private function stateValidatedBy(PaymentRequest $payment, string $reference, string $validationId): GatewayTransactionState
    {
        $answer = $this->validationOf(validationId: $validationId);
        $state = $this->stateOf(answer: $answer);
        GatewayReturnLog::leftOpen(gateway: self::GATEWAY, payment: $payment, state: $state, reference: $reference, status: $answer->text('status'));

        return $state;
    }

    /** What SSLCommerz itself answers about a payment it calls by this id. */
    private function validationOf(string $validationId): GatewayAnswer
    {
        if (preg_match('/^[A-Za-z0-9]{1,50}$/', $validationId) !== 1) {
            return GatewayAnswer::of(decoded: null);
        }

        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http->get($this->host . self::VALIDATION_PATH, [
            'val_id' => $validationId,
            'store_id' => $this->store_id,
            'store_passwd' => $this->store_password,
            'v' => 1,
            'format' => 'json',
        ]));
    }

    /**
     * PAID on SSLCommerz's own word, by the amount and the currency the payment was started with and not by the ones it converted them into.
     *
     * Every other status of this answer is about the question and not about the payment -- an id it does not know, a store it does not -- so none of
     * them is a refusal.
     */
    private function stateOf(GatewayAnswer $answer): GatewayTransactionState
    {
        if (!in_array($answer->text('status'), self::TAKEN, true)) {
            return GatewayTransactionState::unknown();
        }

        if ($answer->text('risk_level') === '1') {
            // The money was taken and SSLCommerz asks the shop to look at the customer before it hands anything over, which is an operator's to do.
            Log::warning('ssl_commerz.payment_is_marked_risky', ['payment' => $answer->text('value_a'), 'reference' => $answer->text('tran_id')]);
        }

        return $answer->paidInWholeUnits(
            reference: 'tran_id',
            amount: 'currency_amount',
            currency: 'currency_type',
            merchantReference: $answer->text('value_a'),
        );
    }

    /** The fields of a post that SSLCommerz's signature covers, and none of them where it does not hold. */
    private function signedFieldsOf(PaymentRequest $payment, GatewayAnswer $posted): GatewayAnswer
    {
        $signed = array_intersect_key($posted->signedValues(), array_flip(explode(',', $posted->text('verify_key'))));
        $signature = $posted->text('verify_sign');
        if ($this->signatureHolds(signed: $signed, signature: $signature)) {
            return GatewayAnswer::of(decoded: $signed);
        }

        if ($signature !== '') {
            GatewayReturnLog::doesNotHold(gateway: self::GATEWAY, payment: $payment, reference: $posted->text('tran_id'));
        }

        return GatewayAnswer::of(decoded: null);
    }

    /** @param array<string, string> $signed */
    private function signatureHolds(array $signed, string $signature): bool
    {
        if ((string) $this->store_password === '') {
            // Without the store's password there is nothing to check a signature with.
            return false;
        }

        $signed['store_passwd'] = md5($this->store_password);
        ksort($signed);
        $pairs = array_map(static fn (string $field, string $value): string => $field . '=' . $value, array_keys($signed), $signed);

        return hash_equals(md5(implode('&', $pairs)), $signature);
    }
}
