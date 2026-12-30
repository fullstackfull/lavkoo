<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\PaymentGatewayMode;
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
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\InvalidArgumentException;

/**
 * Liqpay Payment Module
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * @category        LiqPay
 * @package         liqpay/liqpay
 * @version         3.0
 * @author          Liqpay
 * @copyright       Copyright (c) 2014 Liqpay
 * @license         http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 *
 * EXTENSION INFORMATION
 *
 * LIQPAY API       https://www.liqpay.ua/documentation/en
 *
 */

/**
 * Payment method liqpay process
 *
 * @author      Liqpay <support@liqpay.ua>
 */
class LiqPay
{
    /** The key this shop stores LiqPay's settings and its payments under. */
    const GATEWAY = 'liqpay';

    const CURRENCY_EUR = 'EUR';
    const CURRENCY_USD = 'USD';
    const CURRENCY_UAH = 'UAH';
    const CURRENCY_RUB = 'RUB';
    const CURRENCY_RUR = 'RUR';

    private $_api_url = 'https://www.liqpay.ua/api/';
    private $_checkout_url = 'https://www.liqpay.ua/api/3/checkout';
    protected $_supportedCurrencies = array(
        self::CURRENCY_EUR,
        self::CURRENCY_USD,
        self::CURRENCY_UAH,
        self::CURRENCY_RUB,
        self::CURRENCY_RUR,
    );
    private $_public_key;
    private $_private_key;

    /** What LiqPay signs with. Its code samples say the first and the text beside one of them the second; both are keyed with the shop's private key. */
    private const SIGNATURE_DIGESTS = ['sha1', 'sha3-256'];

    /**
     * Constructor.
     *
     * @param string $public_key
     * @param string $private_key
     * @param string $api_url (optional)
     *
     * @throws InvalidArgumentException
     */
    public function __construct($public_key, $private_key, $api_url = null)
    {
        if (empty($public_key)) {
            throw new InvalidArgumentException('public_key is empty');
        }

        if (empty($private_key)) {
            throw new InvalidArgumentException('private_key is empty');
        }

        $this->_public_key = $public_key;
        $this->_private_key = $private_key;

        if (null !== $api_url) {
            $this->_api_url = $api_url;
        }
    }

    /**
     * Call API
     *
     * @param string $path
     * @param array $params
     *
     * @return GatewayAnswer
     */
    public function api($path, $params = array())
    {
        if (!isset($params['version'])) {
            throw new InvalidArgumentException('version is null');
        }
        $data = $this->encode_params(array_merge(['public_key' => $this->_public_key], $params));
        $signature = $this->str_to_sign($this->_private_key . $data . $this->_private_key);

        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http->asForm()->post($this->_api_url . $path, [
            'data' => $data,
            'signature' => $signature,
        ]));
    }

    /** What LiqPay put its signature to, or an answer without fields where the signature is not its own. */
    public function signed(string $data, string $signature): GatewayAnswer
    {
        foreach (self::SIGNATURE_DIGESTS as $digest) {
            if (hash_equals(base64_encode(hash($digest, $this->_private_key . $data . $this->_private_key, true)), $signature)) {
                return GatewayAnswer::of(decoded: $this->decode_params($data));
            }
        }

        return GatewayAnswer::of(decoded: null);
    }

    /**
     * cnb_form
     *
     * @param array $params
     *
     * @return string
     *
     * @throws InvalidArgumentException
     */
    public function cnb_form($params)
    {
        $language = 'en';
        if (isset($params['language']) && $params['language'] == 'en') {
            $language = 'en';
        }

        $params = $this->cnb_params($params);
        $data = $this->encode_params($params);
        $signature = $this->cnb_signature($params);

        return sprintf('
            <form method="POST" action="%s" accept-charset="utf-8">
                %s
                %s
                <input type="image" src="//static.liqpay.ua/buttons/p1%s.radius.png" name="btn_text" />
            </form>
            ',
            $this->_checkout_url,
            sprintf('<input type="hidden" name="%s" value="%s" />', 'data', $data),
            sprintf('<input type="hidden" name="%s" value="%s" />', 'signature', $signature),
            $language
        );
    }

    /**
     * cnb_form raw data for custom form
     *
     * @param $params
     * @return array
     */
    public function cnb_form_raw($params)
    {
        $params = $this->cnb_params($params);

        return array(
            'url' => $this->_checkout_url,
            'data' => $this->encode_params($params),
            'signature' => $this->cnb_signature($params)
        );
    }

    /**
     * cnb_signature
     *
     * @param array $params
     *
     * @return string
     */
    public function cnb_signature($params)
    {
        $params = $this->cnb_params($params);
        $private_key = $this->_private_key;

        $json = $this->encode_params($params);
        $signature = $this->str_to_sign($private_key . $json . $private_key);

        return $signature;
    }

    /**
     * cnb_params
     *
     * @param array $params
     *
     * @return array $params
     */
    private function cnb_params($params)
    {
        $params['public_key'] = $this->_public_key;

        if (!isset($params['version'])) {
            throw new InvalidArgumentException('version is null');
        }
        if (!isset($params['amount'])) {
            throw new InvalidArgumentException('amount is null');
        }
        if (!isset($params['currency'])) {
            throw new InvalidArgumentException('currency is null');
        }
        if (!in_array($params['currency'], $this->_supportedCurrencies)) {
            throw new InvalidArgumentException('currency is not supported');
        }
        if ($params['currency'] == self::CURRENCY_RUR) {
            $params['currency'] = self::CURRENCY_RUB;
        }
        if (!isset($params['description'])) {
            throw new InvalidArgumentException('description is null');
        }

        return $params;
    }

    /**
     * encode_params
     *
     * @param array $params
     * @return string
     */
    private function encode_params($params)
    {
        return base64_encode(json_encode($params));
    }

    /**
     * decode_params
     *
     * @param string $params
     * @return array
     */
    public function decode_params($params)
    {
        return json_decode(base64_decode($params), true);
    }

    /**
     * str_to_sign
     *
     * @param string $str
     *
     * @return string
     */
    public function str_to_sign($str)
    {
        $signature = base64_encode(sha1($str, 1));

        return $signature;
    }
}

class LiqPayController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    private PaymentRequest $payment;

    public function __construct(PaymentRequest $payment)
    {
        $this->payment = $payment;
    }

    public function payment(Request $request): JsonResponse|string|RedirectResponse
    {
        try {
            $tran = Str::random(6) . '-' . rand(1, 1000);
            $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
            if (!isset($data)) {
                return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
            }

            $liqpay = $this->liqPay();
            if ($liqpay === null) {
                return back();
            }

            $html = $liqpay->cnb_form(array(
                'action' => 'pay',
                'amount' => CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code),
                'currency' => $data->currency_code, //USD
                'description' => 'Transaction ID: ' . $tran,
                'order_id' => $data->id,
                'result_url' => route('liqpay.callback', ['payment_id' => $data->id]),
                'server_url' => route('liqpay.callback',['payment_id' => $data->id]),
                'version' => '3'
            ));
            return $html;
        } catch (\Exception $ex) {
            return back();
        }
    }

    /**
     * Where LiqPay posts its notification and sends the customer back.
     *
     * A notification carries what became of the payment under LiqPay's signature. A browser may come back with nothing but the address it was given, and
     * then it is LiqPay that is asked.
     */
    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        $sent = GatewayAnswer::sentIn(request: $request);
        if ($sent->text('data') === '' && $payment->is_paid) {
            // The notification was here before the customer.
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        $state = $this->outcomeFor(payment: $payment, sent: $sent);

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: LiqPay::GATEWAY, payment: $payment, state: $state));
    }

    /** LiqPay knows a payment by its own id, so nothing else is kept to ask it with. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        return $this->outcomeFor(payment: $payment, sent: GatewayAnswer::of(decoded: null));
    }

    /** What the request carries under LiqPay's signature, or, where it carries nothing of LiqPay's, its answer to a question of the shop's own. */
    private function outcomeFor(PaymentRequest $payment, GatewayAnswer $sent): GatewayTransactionState
    {
        $liqpay = $this->liqPay();
        $isSent = $sent->text('data') !== '';
        $answer = match (true) {
            $liqpay === null => GatewayAnswer::of(decoded: null),
            $isSent => $liqpay->signed(data: $sent->text('data'), signature: $sent->text('signature')),
            default => $liqpay->api('request', ['action' => 'status', 'version' => '3', 'order_id' => $payment->id]),
        };

        if ($isSent && $answer->isEmpty()) {
            GatewayReturnLog::doesNotHold(gateway: LiqPay::GATEWAY, payment: $payment, reference: '');

            return GatewayTransactionState::unknown();
        }

        $state = $this->stateOf(answer: $answer);
        GatewayReturnLog::leftOpen(
            gateway: LiqPay::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $answer->text('payment_id'),
            status: $answer->text('status'),
        );

        return $state;
    }

    /**
     * What LiqPay says became of the payment it was given as `order_id`.
     *
     * It has some twenty words for a payment that is still on its way, among them one for money it has taken and may yet give back, and none of those
     * settles or fails anything. "error" is also what it answers to a question about an order it does not know, so a refusal is one only of the payment it
     * names.
     *
     * "sandbox" is its word for a payment under the shop's test keys that went through. It moved no money, so it settles only while the operator has the
     * gateway in test mode, which is where the shop is tried before it relies on LiqPay.
     */
    private function stateOf(GatewayAnswer $answer): GatewayTransactionState
    {
        $status = $answer->text('status');
        $orderId = $answer->text('order_id');

        if ($status === 'success' || ($status === 'sandbox' && $this->isInTestMode())) {
            return $answer->paidInWholeUnits(reference: 'payment_id', amount: 'amount', currency: 'currency', merchantReference: $orderId);
        }

        return in_array($status, ['failure', 'error'], true) && Str::isUuid($orderId)
            ? GatewayTransactionState::refused(reference: $answer->text('payment_id'), merchantReference: $orderId)
            : GatewayTransactionState::unknown();
    }

    private function isInTestMode(): bool
    {
        return app(PaymentGatewayMode::class)->of(gateway: LiqPay::GATEWAY) === GatewayAccountRegistry::ENVIRONMENT_TEST;
    }

    /** LiqPay under this shop's keys, or null while its settings hold none: without them nothing is started, signed or asked. */
    private function liqPay(): ?LiqPay
    {
        $config = $this->payment_config(LiqPay::GATEWAY, 'payment_config');
        $values = null;
        if (!is_null($config) && $config->mode == 'live') {
            $values = json_decode($config->live_values);
        } elseif (!is_null($config) && $config->mode == 'test') {
            $values = json_decode($config->test_values);
        }

        return empty($values->public_key) || empty($values->private_key) ? null : new LiqPay($values->public_key, $values->private_key);
    }
}
