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
use App\Services\Payments\PaymentAttemptReference;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Services\Payments\Gateways\TakesTheAccountOfAPayment;
use App\Traits\Processor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;

class PaytmController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;
    use TakesTheAccountOfAPayment;

    /** The key this shop stores Paytm's settings and its payments under. */
    private const GATEWAY = 'paytm';

    /** The one currency Paytm takes. Its answer about an order states a figure and no currency. */
    private const CURRENCY = 'INR';

    /** The shape Paytm documents for an order id. */
    private const ORDER_ID = '/^[A-Za-z0-9@_.-]{1,50}$/';

    private PaymentRequest $payment;
    private $user;
    /** @var array<string, string> what Paytm is called with, under the names it has always had here */
    private array $settings = [];

    public function __construct(PaymentRequest $payment, User $user)
    {
        $this->useTheSettingsOfTheShop();
        $this->payment = $payment;
        $this->user = $user;
    }

    /** What stands in the environment of the server is the shop's own, and stands for no company's account. */
    private function useSettings(?object $values, string $mode): void
    {
        $host = $mode === 'live' ? 'https://secure.paytmpayments.com' : 'https://securestage.paytmpayments.com';
        $isTheShops = $this->accountInUse === self::THE_SHOPS;
        $own = static fn (string $name, string $stored): string => $isTheShops ? (string) env($name, $stored) : $stored;

        $this->settings = $values === null ? [] : [
            'PAYTM_MERCHANT_KEY' => $own('PAYTM_MERCHANT_KEY', (string) ($values->merchant_key ?? '')),
            'PAYTM_MERCHANT_MID' => $own('PAYTM_MERCHANT_MID', (string) ($values->merchant_id ?? '')),
            'PAYTM_MERCHANT_WEBSITE' => $own('PAYTM_MERCHANT_WEBSITE', (string) ($values->merchant_website_link ?? '')),
            'PAYTM_TXN_URL' => $own('PAYTM_TXN_URL', $host . '/theia/processTransaction'),
            'PAYTM_ORDER_STATUS_URL' => $host . '/v3/order/status',
        ];
    }

    function encrypt_e($input, $ky): bool|string
    {
        $key = html_entity_decode($ky);
        $iv = "@@@@&&&&####$$$$";
        $data = openssl_encrypt($input, "AES-128-CBC", $key, 0, $iv);
        return $data;
    }

    function decrypt_e($crypt, $ky): bool|string
    {
        $key = html_entity_decode($ky);
        $iv = "@@@@&&&&####$$$$";
        $data = openssl_decrypt($crypt, "AES-128-CBC", $key, 0, $iv);
        return $data;
    }

    /**
     * The salt of a Paytm checksum.
     *
     * It used to seed the general-purpose generator from the clock -- srand((double) microtime() *
     * 1000000) -- and then take characters with rand() % strlen(), so the salt of a request was a
     * function of the moment the request arrived. A salt whose value can be worked out is not doing
     * the job a salt exists for.
     *
     * Same alphabet, same length, same output shape; only the source of the choice changed, to the
     * cryptographically secure generator. The modulo is gone too: random_int is given the index range
     * directly, so no character is more likely than another.
     */
    function generateSalt_e($length): string
    {
        $random = "";

        $data = "AbcDE123IJKLMN67QRSTUVWXYZ";
        $data .= "aBCdefghijklmn123opq45rs67tuv89wxyz";
        $data .= "0FGH45OP89";

        for ($i = 0; $i < $length; $i++) {
            $random .= substr($data, random_int(0, strlen($data) - 1), 1);
        }

        return $random;
    }

    function checkString_e($value)
    {
        if ($value == 'null')
            $value = '';
        return $value;
    }

    function getChecksumFromArray($arrayList, $key, $sort = 1): bool|string
    {
        if ($sort != 0) {
            ksort($arrayList);
        }
        $str = $this->getArray2Str($arrayList);
        $salt = $this->generateSalt_e(4);
        $finalString = $str . "|" . $salt;
        $hash = hash("sha256", $finalString);
        $hashString = $hash . $salt;
        $checksum = $this->encrypt_e($hashString, $key);
        return $checksum;
    }

    function getChecksumFromString($str, $key): bool|string
    {

        $salt = $this->generateSalt_e(4);
        $finalString = $str . "|" . $salt;
        $hash = hash("sha256", $finalString);
        $hashString = $hash . $salt;
        $checksum = $this->encrypt_e($hashString, $key);
        return $checksum;
    }

    function verifychecksum_e($arrayList, $key, $checksumvalue): string
    {
        $arrayList = $this->removeCheckSumParam($arrayList);
        ksort($arrayList);
        $str = $this->getArray2StrForVerify($arrayList);
        $paytm_hash = $this->decrypt_e($checksumvalue, $key);
        $salt = substr($paytm_hash, -4);

        $finalString = $str . "|" . $salt;

        $website_hash = hash("sha256", $finalString);
        $website_hash .= $salt;

        return hash_equals($website_hash, (string) $paytm_hash) ? "TRUE" : "FALSE";
    }

    function verifychecksum_eFromStr($str, $key, $checksumvalue): string
    {
        $paytm_hash = $this->decrypt_e($checksumvalue, $key);
        $salt = substr($paytm_hash, -4);

        $finalString = $str . "|" . $salt;

        $website_hash = hash("sha256", $finalString);
        $website_hash .= $salt;

        $validFlag = "FALSE";
        if ($website_hash == $paytm_hash) {
            $validFlag = "TRUE";
        } else {
            $validFlag = "FALSE";
        }
        return $validFlag;
    }

    function getArray2Str($arrayList): string
    {
        $findme = 'REFUND';
        $findmepipe = '|';
        $paramStr = "";
        $flag = 1;
        foreach ($arrayList as $key => $value) {
            $pos = strpos($value, $findme);
            $pospipe = strpos($value, $findmepipe);
            if ($pos !== false || $pospipe !== false) {
                continue;
            }

            if ($flag) {
                $paramStr .= $this->checkString_e($value);
                $flag = 0;
            } else {
                $paramStr .= "|" . $this->checkString_e($value);
            }
        }
        return $paramStr;
    }

    function getArray2StrForVerify($arrayList): string
    {
        $paramStr = "";
        $flag = 1;
        foreach ($arrayList as $key => $value) {
            if ($flag) {
                $paramStr .= $this->checkString_e($value);
                $flag = 0;
            } else {
                $paramStr .= "|" . $this->checkString_e($value);
            }
        }
        return $paramStr;
    }

    function redirect2PG($paramList, $key)
    {
        $hashString = $this->getchecksumFromArray($paramList);
        $checksum = $this->encrypt_e($hashString, $key);
    }

    function removeCheckSumParam($arrayList)
    {
        if (isset($arrayList["CHECKSUMHASH"])) {
            unset($arrayList["CHECKSUMHASH"]);
        }
        return $arrayList;
    }

    function getTxnStatus($requestParamList)
    {
        return $this->callAPI("PAYTM_STATUS_QUERY_URL", $requestParamList);
    }

    function getTxnStatusNew($requestParamList)
    {
        return $this->callNewAPI("PAYTM_STATUS_QUERY_NEW_URL", $requestParamList);
    }

    function initiateTxnRefund($requestParamList)
    {
        $CHECKSUM = $this->getRefundChecksumFromArray($requestParamList, "PAYTM_MERCHANT_KEY", 0);
        $requestParamList["CHECKSUM"] = $CHECKSUM;
        return $this->callAPI("PAYTM_REFUND_URL", $requestParamList);
    }

    function callAPI($apiURL, $requestParamList)
    {
        $jsonResponse = "";
        $responseParamList = array();
        $JsonData = json_encode($requestParamList);
        $postData = 'JsonData=' . urlencode($JsonData);
        $ch = curl_init($apiURL);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Content-Length: ' . strlen($postData))
        );
        $jsonResponse = curl_exec($ch);
        $responseParamList = json_decode($jsonResponse, true);
        return $responseParamList;
    }

    function callNewAPI($apiURL, $requestParamList)
    {
        $jsonResponse = "";
        $responseParamList = array();
        $JsonData = json_encode($requestParamList);
        $postData = 'JsonData=' . urlencode($JsonData);
        $ch = curl_init($apiURL);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Content-Length: ' . strlen($postData))
        );
        $jsonResponse = curl_exec($ch);
        $responseParamList = json_decode($jsonResponse, true);
        return $responseParamList;
    }

    function getRefundChecksumFromArray($arrayList, $key, $sort = 1)
    {
        if ($sort != 0) {
            ksort($arrayList);
        }
        $str = $this->getRefundArray2Str($arrayList);
        $salt = $this->generateSalt_e(4);
        $finalString = $str . "|" . $salt;
        $hash = hash("sha256", $finalString);
        $hashString = $hash . $salt;
        $checksum = $this->encrypt_e($hashString, $key);
        return $checksum;
    }

    function getRefundArray2Str($arrayList)
    {
        $findmepipe = '|';
        $paramStr = "";
        $flag = 1;
        foreach ($arrayList as $key => $value) {
            $pospipe = strpos($value, $findmepipe);
            if ($pospipe !== false) {
                continue;
            }

            if ($flag) {
                $paramStr .= $this->checkString_e($value);
                $flag = 0;
            } else {
                $paramStr .= "|" . $this->checkString_e($value);
            }
        }
        return $paramStr;
    }

    function callRefundAPI($refundApiURL, $requestParamList)
    {
        $jsonResponse = "";
        $responseParamList = array();
        $JsonData = json_encode($requestParamList);
        $postData = 'JsonData=' . urlencode($JsonData);
        $ch = curl_init($refundApiURL);
        curl_setopt($ch, CURLOPT_URL, $refundApiURL);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $headers = array();
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $jsonResponse = curl_exec($ch);
        $responseParamList = json_decode($jsonResponse, true);
        return $responseParamList;
    }

    //payment functions
    public function payment(Request $request): View|Factory|JsonResponse|Redirector|RedirectResponse|Application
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
        if (!app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: self::GATEWAY, currencyCode: (string) $data->currency_code)) {
            // Paytm is told a figure and no currency, and takes it in rupees. Money taken for a payment in any other currency could not be settled.
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }
        if (!$this->takesTheAccountOf(payment: $data) || $this->settings === []) {
            return $this->payment_response($data, ConcludesAGatewayReturn::FAIL);
        }

        $payer = json_decode($data['payer_information']);

        $paramList = array();
        $ORDER_ID = PaymentAttemptReference::for(payment: $data);
        GatewayReferencesOfAPayment::keep(payment: $data, reference: $ORDER_ID);
        $CUST_ID = $data['payer_id'];
        $INDUSTRY_TYPE_ID = $request["INDUSTRY_TYPE_ID"];
        $CHANNEL_ID = $request["CHANNEL_ID"];
        $TXN_AMOUNT = CurrencyMinorUnit::inWholeUnits(amount: $data->payment_amount, currencyCode: $data->currency_code);

        // Create an array having all required parameters for creating checksum.
        $paramList["MID"] = $this->settings['PAYTM_MERCHANT_MID'];
        $paramList["ORDER_ID"] = $ORDER_ID;
        $paramList["CUST_ID"] = $data['payer_id'];
        $paramList["INDUSTRY_TYPE_ID"] = $INDUSTRY_TYPE_ID;
        $paramList["CHANNEL_ID"] = $CHANNEL_ID;
        $paramList["TXN_AMOUNT"] = $TXN_AMOUNT;
        $paramList["WEBSITE"] = $this->settings['PAYTM_MERCHANT_WEBSITE'];

        $paramList["CALLBACK_URL"] = route('paytm.response', ['payment_id' => $data->id]);
        $paramList["MSISDN"] = $payer->phone; //Mobile number of customer
        $paramList["EMAIL"] = $payer->email; //Email ID of customer
        $paramList["VERIFIED_BY"] = "EMAIL"; //
        $paramList["IS_USER_VERIFIED"] = "YES"; //

        //Here checksum string will return by getChecksumFromArray() function.
        $checkSum = $this->getChecksumFromArray($paramList, $this->settings['PAYTM_MERCHANT_KEY']);

        return view('payment.paytm', compact('checkSum', 'paramList', 'data') + ['address' => $this->settings['PAYTM_TXN_URL']]);
    }

    /**
     * Where Paytm sends the customer, and its own notification, once the payment is over.
     *
     * What it posts says which order to ask Paytm about, and nothing else in it is read as the outcome: Paytm asks its merchants to take that from its
     * answer about the order, which states the transaction, the amount and what became of it.
     */
    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment = $this->payment::where(['id' => $request['payment_id']])->first();
        if ($payment === null) {
            return redirect()->route('payment-fail');
        }

        if (!$this->takesTheAccountOf(payment: $payment)) {
            return $this->payment_response($payment, $payment->is_paid ? ConcludesAGatewayReturn::SUCCESS : ConcludesAGatewayReturn::FAIL);
        }

        $signed = $this->signedFieldsOf(payment: $payment, posted: GatewayAnswer::sentIn(request: $request));
        if ($payment->is_paid && $payment->transaction_id === $signed->text('TXNID')) {
            return $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS);
        }

        $state = $signed->isEmpty()
            ? GatewayTransactionState::unknown()
            : $this->stateOfOrder(payment: $payment, orderId: $signed->text('ORDERID'));

        return $this->payment_response($payment, app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state));
    }

    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
    {
        if (!$this->takesTheAccountOf(payment: $payment)) {
            return GatewayTransactionState::unknown();
        }

        return GatewayReferencesOfAPayment::theOneThatWasPaid(
            payment: $payment,
            ask: fn (string $orderId): GatewayTransactionState => $this->stateOfOrder(payment: $payment, orderId: $orderId),
        );
    }

    /** What Paytm answers about an order: which payment it was for, what became of it, and how much was taken. */
    private function stateOfOrder(PaymentRequest $payment, string $orderId): GatewayTransactionState
    {
        $answer = $this->answerAbout(orderId: $orderId);
        $isAboutTheOrder = $orderId !== '' && $answer->text('body.orderId') === $orderId;
        $state = $isAboutTheOrder ? $this->stateOf(answer: $answer) : GatewayTransactionState::unknown();
        GatewayReturnLog::leftOpen(
            gateway: self::GATEWAY,
            payment: $payment,
            state: $state,
            reference: $answer->text('body.txnId') ?: $orderId,
            status: $answer->text('body.resultInfo.resultStatus'),
        );

        return $state;
    }

    /**
     * Paytm's other words, PENDING and NO_RECORD_FOUND, decide nothing.
     *
     * TXN_FAILURE is also what it answers to a question it does not take up. So it is a refusal only of a transaction Paytm names, and, since a refusal
     * carries no money to tell one payment from another by, only of the payment its order names.
     */
    private function stateOf(GatewayAnswer $answer): GatewayTransactionState
    {
        $status = $answer->text('body.resultInfo.resultStatus');
        $transactionId = $answer->text('body.txnId');
        $amount = $answer->text('body.txnAmount');
        $paymentId = PaymentAttemptReference::paymentIdIn(reference: $answer->text('body.orderId'));

        if ($status === 'TXN_SUCCESS' && $transactionId !== '' && is_numeric($amount)) {
            return GatewayTransactionState::paid(
                reference: $transactionId,
                minorUnits: CurrencyMinorUnit::of(amount: $amount, currencyCode: self::CURRENCY),
                currency: self::CURRENCY,
                merchantReference: $paymentId,
            );
        }

        return $status === 'TXN_FAILURE' && $transactionId !== '' && $paymentId !== ''
            ? GatewayTransactionState::refused(reference: $transactionId, merchantReference: $paymentId)
            : GatewayTransactionState::unknown();
    }

    /** Asks Paytm about an order. The signature is over the body byte for byte, so the body is put together once and sent as it was signed. */
    private function answerAbout(string $orderId): GatewayAnswer
    {
        if ($this->settings === [] || preg_match(self::ORDER_ID, $orderId) !== 1) {
            return GatewayAnswer::of(decoded: null);
        }

        $body = json_encode(['mid' => $this->settings['PAYTM_MERCHANT_MID'], 'orderId' => $orderId], JSON_UNESCAPED_SLASHES);
        $signature = json_encode($this->getChecksumFromString($body, $this->settings['PAYTM_MERCHANT_KEY']), JSON_UNESCAPED_SLASHES);

        return GatewayAnswer::to(gateway: self::GATEWAY, call: fn (PendingRequest $http): Response => $http
            ->withBody('{"body":' . $body . ',"head":{"signature":' . $signature . '}}')
            ->post($this->settings['PAYTM_ORDER_STATUS_URL']));
    }

    /** The fields of a post under Paytm's checksum, and none of them where it does not hold or this shop has no key to check it with. */
    private function signedFieldsOf(PaymentRequest $payment, GatewayAnswer $posted): GatewayAnswer
    {
        $merchantKey = $this->settings['PAYTM_MERCHANT_KEY'] ?? '';
        $checksum = $posted->text('CHECKSUMHASH');
        if ($merchantKey !== '' && $this->verifychecksum_e($posted->signedValues(), $merchantKey, $checksum) === 'TRUE') {
            return GatewayAnswer::of(decoded: $posted->signedValues());
        }

        if ($checksum !== '') {
            GatewayReturnLog::doesNotHold(gateway: self::GATEWAY, payment: $payment, reference: $posted->text('TXNID'));
        }

        return GatewayAnswer::of(decoded: null);
    }
}
