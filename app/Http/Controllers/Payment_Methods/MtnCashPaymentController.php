<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Models\MtnCashTerminal;
use App\Services\Payments\AddressOfAProvider;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use App\Traits\Processor;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use App\Models\MtnCashTransaction;
use App\Models\PaymentRequest;
use Illuminate\Support\Str;


class MtnCashPaymentController extends Controller implements SaysWhatBecameOfAPayment
{
    use Processor;

    /** The key the shop stores MTN Cash's settings and its payments under. */
    private const GATEWAY = 'mtn_cash';

    /** The only money MTN Cash takes. */
    private const CURRENCY = 'SYP';

    /** The one status of an invoice that says its money was taken. */
    private const PAID = 9;

    /** What a transaction says while its invoice may not be there at MTN. */
    private const NOT_KNOWN_TO_BE_MADE = ['created', 'creating', 'create_unknown', 'invoice_create_failed'];

    private const NOT_AN_ADDRESS = 'The MTN API URL must be a public address that begins with https.';

    private array $configValues = [];

public function __construct()
{
    $config = $this->payment_config(self::GATEWAY, 'payment_config');

    if (!is_null($config)) {

        $values = match ($config->mode) {
            'test' => $config->test_values,
            'live' => $config->live_values,
            default => null,
        };

        if (is_array($values)) {
            $this->configValues = $values;
        } elseif (is_string($values)) {
            $this->configValues = json_decode($values, true) ?? [];
        }
    }

    // D2-08: the five ADMINISTRATIVE actions only -- the terminal keys, the activation and the connection tests. A gateway's credentials
    // are one row for the whole installation, so an employee the country scopes restrict is answered like for a page that does not exist.
    // The customer-facing and point-of-sale actions of this controller are somebody paying and are deliberately not listed. Inert while
    // `gcc.staff.gateway_settings.scoped` is off.
    $this->middleware(ScopeGatewaySettingsToStaffCountries::class)
        ->only(['generateKeys', 'activationPrecheck', 'activate', 'authTest', 'importOriginalKeys']);
}

public function payment(Request $request)
{
    $validator = Validator::make($request->all(), [
        'payment_id' => 'required|uuid',
    ]);

    if ($validator->fails()) {
        abort(404);
    }

    $payment = PaymentRequest::where('id', $request->payment_id)
        ->where('payment_method', self::GATEWAY)
        ->first();

    if (!$payment) {
        abort(404);
    }

    if ((int) $payment->is_paid === 1) {
        return $this->payment_response($payment, 'success');
    }

    if (strtoupper((string) $payment->currency_code) !== self::CURRENCY) {
        return response()->view(
            'payment-methods.mtn-cash.payment',
            [
                'payment' => $payment,
                'fatalError' => translate('mtn_cash_takes_only_syrian_pounds'),
            ],
            422
        );
    }

    $terminal = $this->getReadyTerminal();

    if (!$terminal) {
        return response()->view(
            'payment-methods.mtn-cash.payment',
            [
                'payment' => $payment,
                'fatalError' => translate('mtn_cash_cannot_be_used_right_now'),
            ],
            422
        );
    }

    return view('payment-methods.mtn-cash.payment', [
        'payment' => $payment,
        'fatalError' => null,
    ]);
}


public function initiate(Request $request)
{
    $validator = Validator::make($request->all(), [
        'payment_id' => 'required|uuid',
        'phone' => 'required|string|max:30',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'message' => 'يرجى إدخال رقم MTN صحيح.',
        ], 422);
    }

    $payment = PaymentRequest::where('id', $request->payment_id)
        ->where('payment_method', self::GATEWAY)
        ->first();

    if (!$payment) {
        return response()->json([
            'status' => false,
            'message' => 'طلب الدفع غير موجود.',
        ], 404);
    }

    if ((int) $payment->is_paid === 1) {
        return response()->json([
            'status' => true,
            'message' => 'تم دفع هذه العملية مسبقًا.',
            'redirect_url' => $this->getPaymentRedirectUrl($payment, 'success'),
        ]);
    }

    if (strtoupper((string) $payment->currency_code) !== self::CURRENCY) {
        return response()->json([
            'status' => false,
            'message' => 'MTN Cash يدعم الدفع بالليرة السورية فقط.',
        ], 422);
    }

    $phone = $this->normalizePhone($request->phone);

    if (!$phone) {
        return response()->json([
            'status' => false,
            'message' => 'رقم MTN غير صحيح. مثال: 09XXXXXXXX أو 9639XXXXXXXX.',
        ], 422);
    }

    $terminal = $this->getReadyTerminal();

    if (!$terminal) {
        return response()->json([
            'status' => false,
            'message' => 'بوابة MTN Cash غير جاهزة حاليًا.',
        ], 503);
    }

    /*
     * ننشئ transaction واحدة فقط لكل PaymentRequest.
     * هذا يمنع double invoices عند الضغط مرتين.
     */
    try {
        $transaction = DB::transaction(function () use ($payment, $phone) {

            // The row of the payment is what two presses wait for: before the first invoice there is no other row to hold.
            PaymentRequest::whereKey($payment->id)->lockForUpdate()->first();

            $existing = MtnCashTransaction::where('payment_id', $payment->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->phone = $phone;
                $existing->save();

                return $existing;
            }

            $invoice = $this->generateInvoiceNumber();

            return MtnCashTransaction::create([
                'payment_id' => $payment->id,
                'invoice' => $invoice,
                'guid' => $invoice . '-' . Str::lower(Str::random(10)),
                'phone' => $phone,
                'status' => 'created',
            ]);
        });

    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'تعذر إنشاء عملية الدفع. حاول مرة أخرى.',
        ], 500);
    }

    /*
     * The invoice is made at MTN until it is known to be there.
     */
    if (in_array($transaction->status, self::NOT_KNOWN_TO_BE_MADE, true)) {

        $refusal = $this->whyItCannotBeAskedForExactly(payment: $payment);
        if ($refusal !== null) {
            return response()->json(['status' => false, 'message' => $refusal], 422);
        }

        $amountInMinimumUnits = $this->figureInMinimumUnits(payment: $payment);

        if ($amountInMinimumUnits <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'قيمة عملية الدفع غير صحيحة.',
            ], 422);
        }

        $wasAskedBefore = $transaction->status !== 'created';
        if (!$this->isTheOneThatMakesTheInvoiceOf(transaction: $transaction)) {
            return $this->invoiceNotKnownYet();
        }

        // It may have been made by the press whose answer was lost. MTN is asked about its number before it is asked to make it.
        if ($wasAskedBefore) {
            $earlier = $this->getInvoiceFromMtn((int) $transaction->invoice);
            if (!$earlier['success'] && !$earlier['answered']) {
                $transaction->update(['status' => 'create_unknown']);

                return $this->invoiceNotKnownYet();
            }
        }

        $createInvoiceResponse = ($earlier['success'] ?? false) ? ['transport_ok' => true, 'data' => $earlier['data']] : $this->sendSignedRequest(
            'pos_web/invoice/create',
            [
                'Amount' => $amountInMinimumUnits,
                'Invoice' => (int) $transaction->invoice,
                'TTL' => 15,
            ]
        );

        /*
         * في حال انقطع الاتصال بعد أن MTN أنشأت الفاتورة،
         * نفحص invoice/get قبل اعتبار العملية فاشلة.
         */
        if (!$createInvoiceResponse['transport_ok']) {

            $recovery = $this->getInvoiceFromMtn(
                (int) $transaction->invoice
            );

            if (!$recovery['success']) {
                $transaction->update([
                    'status' => 'create_unknown',
                    'mtn_response' => $this->whatIsKeptOf($createInvoiceResponse),
                ]);

                return $this->invoiceNotKnownYet();
            }

        } else {

            $createData = $createInvoiceResponse['data'];

            if ((int) ($createData['Errno'] ?? 0) !== 0) {

                /*
                 * قد تكون الفاتورة أنشئت فعلاً ثم ضاع الرد.
                 * نعمل invoice/get للتأكد.
                 */
                $recovery = $this->getInvoiceFromMtn(
                    (int) $transaction->invoice
                );

                if (!$recovery['success']) {
                    $transaction->update([
                        'status' => 'invoice_create_failed',
                        'mtn_response' => $this->whatIsKeptOf($createData),
                    ]);

                    return response()->json([
                        'status' => false,
                        'message' => $this->mtnErrorMessage($createData),
                    ], 422);
                }
            }
        }

        $transaction->update([
            'status' => 'invoice_created',
            'mtn_response' => $this->whatIsKeptOf($createInvoiceResponse['data'] ?? []),
        ]);
    }

    /*
     * إذا كانت مدفوعة من محاولة سابقة، لا نرسل OTP جديد.
     */
    $invoiceCheck = $this->getInvoiceFromMtn(
        (int) $transaction->invoice
    );

    if (
        $invoiceCheck['success'] &&
        (int) ($invoiceCheck['data']['Status'] ?? -1) === 9
    ) {
        return $this->finishSuccessfulPayment(
            $payment,
            $transaction,
            $invoiceCheck['data']
        );
    }

    /*
     * إرسال OTP.
     * MTN تتطلب Invoice + Phone + Guid.
     */
    $initResponse = $this->sendSignedRequest(
        'pos_web/payment_phone/initiate',
        [
            'Phone' => $phone,
            'Invoice' => (int) $transaction->invoice,
            'Guid' => $transaction->guid,
        ]
    );

    if (!$initResponse['transport_ok']) {
        return response()->json([
            'status' => false,
            'message' => 'تعذر الاتصال بـ MTN Cash. حاول مرة أخرى.',
        ], 503);
    }

    $initData = $initResponse['data'];

    $errno = (int) ($initData['Errno'] ?? 0);

    if ($errno !== 0) {

        /*
         * Errno 409 = invoice already paid.
         * لا نعتمد الخطأ نفسه، بل نتحقق من invoice/get.
         */
        if ($errno === 409) {
            $invoiceCheck = $this->getInvoiceFromMtn(
                (int) $transaction->invoice
            );

            if (
                $invoiceCheck['success'] &&
                (int) ($invoiceCheck['data']['Status'] ?? -1) === 9
            ) {
                return $this->finishSuccessfulPayment(
                    $payment,
                    $transaction,
                    $invoiceCheck['data']
                );
            }
        }

        $transaction->update([
            'status' => 'initiate_failed',
            'mtn_response' => $this->whatIsKeptOf($initData),
        ]);

        return response()->json([
            'status' => false,
            'message' => $this->mtnErrorMessage($initData),
        ], 422);
    }

    $operationNumber = $initData['OperationNumber'] ?? null;

    if (!$operationNumber) {
        $transaction->update([
            'status' => 'initiate_invalid_response',
            'mtn_response' => $this->whatIsKeptOf($initData),
        ]);

        return response()->json([
            'status' => false,
            'message' => 'استجابة MTN Cash غير مكتملة.',
        ], 502);
    }

    $transaction->update([
        'phone' => $phone,
        'operation_number' => (string) $operationNumber,
        'status' => 'otp_sent',
        'mtn_response' => $this->whatIsKeptOf($initData),
    ]);

    return response()->json([
        'status' => true,
        'message' => 'تم إرسال رمز التحقق.',
    ]);
}


public function confirm(Request $request)
{
    $validator = Validator::make($request->all(), [
        'payment_id' => 'required|uuid',
        'otp' => ['required', 'regex:/^\d{6}$/'],
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'message' => 'رمز التحقق يجب أن يتكون من 6 أرقام.',
        ], 422);
    }

    $payment = PaymentRequest::where('id', $request->payment_id)
        ->where('payment_method', self::GATEWAY)
        ->first();

    if (!$payment) {
        return response()->json([
            'status' => false,
            'message' => 'طلب الدفع غير موجود.',
        ], 404);
    }

    if ((int) $payment->is_paid === 1) {
        return response()->json([
            'status' => true,
            'message' => 'تم الدفع مسبقًا.',
            'redirect_url' => $this->getPaymentRedirectUrl(
                $payment,
                'success'
            ),
        ]);
    }

    $transaction = MtnCashTransaction::where(
        'payment_id',
        $payment->id
    )->first();

    if (
        !$transaction ||
        !$transaction->operation_number ||
        !$transaction->phone ||
        !$transaction->guid
    ) {
        return response()->json([
            'status' => false,
            'message' => 'يجب إرسال رمز التحقق أولًا.',
        ], 422);
    }

    /*
     * MTN sample:
     * base64_encode(hash('sha256', $otp, true))
     */
    $encodedOtp = base64_encode(
        hash('sha256', (string) $request->otp, true)
    );

    $confirmResponse = $this->sendSignedRequest(
        'pos_web/payment_phone/confirm',
        [
            'Phone' => $transaction->phone,
            'Guid' => $transaction->guid,
            'OperationNumber' => is_numeric($transaction->operation_number)
                ? (int) $transaction->operation_number
                : $transaction->operation_number,
            'Invoice' => (int) $transaction->invoice,
            'Code' => $encodedOtp,
        ]
    );

    if (!$confirmResponse['transport_ok']) {

        /*
         * مهم جداً:
         * إذا انقطع الاتصال أثناء confirm لا نقول فشل.
         * MTN نفسها تطلب invoice/get لاستعادة النتيجة.
         */
        $invoiceCheck = $this->getInvoiceFromMtn(
            (int) $transaction->invoice
        );

        if (
            $invoiceCheck['success'] &&
            (int) ($invoiceCheck['data']['Status'] ?? -1) === 9
        ) {
            return $this->finishSuccessfulPayment(
                $payment,
                $transaction,
                $invoiceCheck['data']
            );
        }

        return response()->json([
            'status' => false,
            'message' => 'تعذر التأكد من نتيجة الدفع. لم يتم اعتبار العملية مدفوعة. حاول مرة أخرى.',
        ], 503);
    }

    $confirmData = $confirmResponse['data'];

    $errno = (int) ($confirmData['Errno'] ?? 0);

    /*
     * Incorrect OTP / expired OTP وغيرها:
     * لا نشغل failure_hook لأن العميل يجب أن يبقى قادر على المحاولة.
     */
 if ($errno !== 0) {

    /*
     * لا نعتمد خطأ confirm لوحده.
     * ممكن MTN تكون نفذت الدفع فعلاً كما حصل معنا.
     */
    $invoiceCheck = $this->getInvoiceFromMtn(
        (int) $transaction->invoice
    );

    if (
        $invoiceCheck['success'] &&
        (int) ($invoiceCheck['data']['Status'] ?? -1) === 9
    ) {
        return $this->finishSuccessfulPayment(
            $payment,
            $transaction,
            $invoiceCheck['data']
        );
    }

    $transaction->update([
        'status' => 'confirm_failed',
        'mtn_response' => $this->whatIsKeptOf($confirmData),
    ]);

    return response()->json([
        'status' => false,
        'message' => $this->mtnErrorMessage($confirmData),
        'errno' => $errno,
    ], 422);
}

    /*
     * حتى لو confirm رجع نجاح،
     * لا نعتبر PaymentRequest مدفوع قبل invoice/get.
     */
    $invoiceCheck = $this->getInvoiceFromMtn(
        (int) $transaction->invoice
    );

    if (!$invoiceCheck['success']) {
        $transaction->update([
            'status' => 'verification_pending',
            'mtn_response' => $this->whatIsKeptOf($confirmData),
        ]);

        return $this->notVerifiedYet();
    }

    $invoiceData = $invoiceCheck['data'];

    $invoiceStatus = (int) ($invoiceData['Status'] ?? -1);

    if ($invoiceStatus === 9) {
        return $this->finishSuccessfulPayment(
            $payment,
            $transaction,
            $invoiceData
        );
    }

    if ($invoiceStatus === 5 || $invoiceStatus === 1) {

        $transaction->update([
            'status' => $invoiceStatus === 5
                ? 'processing'
                : 'active',
            'mtn_response' => $this->whatIsKeptOf($invoiceData),
        ]);

        return response()->json([
            'status' => false,
            'message' => 'عملية الدفع ما زالت قيد المعالجة. يرجى الانتظار ثم المحاولة مرة أخرى.',
        ], 202);
    }

    if ($invoiceStatus === 8 || $invoiceStatus === 0) {

        $transaction->update([
            'status' => $invoiceStatus === 8
                ? 'failed'
                : 'canceled',
            'mtn_response' => $this->whatIsKeptOf($invoiceData),
        ]);

        return response()->json([
            'status' => false,
            'message' => $invoiceStatus === 8
                ? 'فشلت عملية الدفع لدى MTN Cash.'
                : 'تم إلغاء فاتورة MTN Cash.',
        ], 422);
    }

    return response()->json([
        'status' => false,
        'message' => 'حالة عملية الدفع غير مكتملة. لم يتم تسجيل العملية كمدفوعة.',
    ], 202);
}


private function getReadyTerminal(): ?MtnCashTerminal
{
    $terminalId = trim(
        (string) ($this->configValues['terminal_id'] ?? '')
    );

    if ($terminalId === '') {
        return null;
    }

    return MtnCashTerminal::where('terminal_id', $terminalId)
        ->where('is_activated', 1)
        ->whereNotNull('private_key')
        ->first();
}


private function normalizePhone(string $phone): ?string
{
    $phone = preg_replace('/\D+/', '', $phone);

    if (!$phone) {
        return null;
    }

    /*
     * 009639xxxxxxxx → 9639xxxxxxxx
     */
    if (str_starts_with($phone, '00963')) {
        $phone = substr($phone, 2);
    }

    /*
     * 09xxxxxxxx → 9639xxxxxxxx
     */
    if (
        str_starts_with($phone, '09') &&
        strlen($phone) === 10
    ) {
        $phone = '963' . substr($phone, 1);
    }

    /*
     * 9xxxxxxxx → 9639xxxxxxxx
     */
    if (
        str_starts_with($phone, '9') &&
        strlen($phone) === 9
    ) {
        $phone = '963' . $phone;
    }

    if (!preg_match('/^9639\d{8}$/', $phone)) {
        return null;
    }

    return $phone;
}


/** Fourteen digits no invoice of this shop has, such as 26082915301245: MTN answers a second one by the state of the first. */
private function generateInvoiceNumber(): int
{
    do {
        $invoice = (int) (
            now()->format('ymdHis')
            . random_int(10, 99)
        );
    } while (MtnCashTransaction::where('invoice', $invoice)->exists());

    return $invoice;
}

/** @return array<string, mixed>|null */
private function connectionTo(string $apiUrl): ?array
{
    return app(AddressOfAProvider::class)->connection(gateway: self::GATEWAY, address: $apiUrl);
}

private function sendSignedRequest(
    string $requestName,
    array $body
): array {

    $terminal = $this->getReadyTerminal();

    if (!$terminal) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'MTN terminal is not ready.',
            ],
        ];
    }

    $apiUrl = rtrim(
        trim((string) ($this->configValues['api_url'] ?? '')),
        '/'
    );

    if ($apiUrl === '') {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'MTN API URL is missing.',
            ],
        ];
    }

    $connection = $this->connectionTo($apiUrl);

    if ($connection === null) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => self::NOT_AN_ADDRESS,
            ],
        ];
    }

    try {
        $privateKey = Crypt::decryptString(
            $terminal->private_key
        );
    } catch (\Throwable $e) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'Unable to decrypt private key.',
            ],
        ];
    }

    $privateResource = openssl_pkey_get_private(
        $privateKey
    );

    if (!$privateResource) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'Invalid private key.',
            ],
        ];
    }

    $flags =
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES;

    if (defined('JSON_UNESCAPED_LINE_TERMINATORS')) {
        $flags |= JSON_UNESCAPED_LINE_TERMINATORS;
    }

    $jsonBody = json_encode($body, $flags);

    if ($jsonBody === false) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'Unable to encode MTN request.',
            ],
        ];
    }

    $signature = '';

    if (!openssl_sign(
        $jsonBody,
        $signature,
        $privateResource,
        OPENSSL_ALGO_SHA256
    )) {
        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'Unable to sign MTN request.',
            ],
        ];
    }

    try {

        $response = Http::withOptions($connection)->withHeaders([
            'Subject' => $terminal->terminal_id,
            'Request-Name' => $requestName,
            'X-Signature' => base64_encode($signature),
            'Accept-Language' => 'en',
            'Content-Type' => 'application/json',
        ])
            ->withBody($jsonBody, 'application/json')
            ->connectTimeout(10)
            ->timeout(30)
            ->post($apiUrl);

        $data = $response->json();

        if (!is_array($data)) {
            $data = [
                'Error' => 'Invalid MTN response.',
                'Raw' => $response->body(),
            ];
        }

        return [
            'transport_ok' => true,
            'http_status' => $response->status(),
            'data' => $data,
        ];

    } catch (\Throwable $e) {

        return [
            'transport_ok' => false,
            'http_status' => 0,
            'data' => [
                'Error' => 'MTN connection failed.',
            ],
        ];
    }
}


/** One press makes the invoice. One that was cut off in the middle leaves it to a press after two minutes, which is longer than MTN is waited for. */
private function isTheOneThatMakesTheInvoiceOf(MtnCashTransaction $transaction): bool
{
    $isTheOne = MtnCashTransaction::whereKey($transaction->id)
        ->where(static fn (Builder $query): Builder => $query
            ->whereIn('status', array_diff(self::NOT_KNOWN_TO_BE_MADE, ['creating']))
            ->orWhere(static fn (Builder $cutOff): Builder => $cutOff->where('status', 'creating')->where('updated_at', '<', now()->subMinutes(2))))
        ->update(['status' => 'creating']) === 1;
    $transaction->refresh();

    return $isTheOne;
}

/**
 * What is kept of an answer: the few fields somebody needs who looks into a payment later. Who paid, from which telephone, and whatever else MTN writes is
 * not kept.
 *
 * @param array<string, mixed> $answer
 * @return array<string, bool|float|int|string|null>
 */
private function whatIsKeptOf(array $answer): array
{
    $told = array_merge($answer, is_array($answer['data'] ?? null) ? $answer['data'] : []);

    return array_filter(array_intersect_key($told, array_flip(['transport_ok', 'http_status', 'Errno', 'Status', 'Invoice', 'Amount', 'Transaction'])), is_scalar(...));
}

private function invoiceNotKnownYet(): JsonResponse
{
    return response()->json([
        'status' => false,
        'message' => translate('the_provider_did_not_answer_try_again_in_a_moment'),
    ], 503);
}

/** @return array{success: bool, answered: bool, data: array<string, mixed>} `answered` says that MTN answered at all */
private function getInvoiceFromMtn(int $invoice): array
{
    $response = $this->sendSignedRequest(
        'pos_web/invoice/get',
        [
            'Invoice' => $invoice,
        ]
    );

    if (!$response['transport_ok']) {
        return [
            'success' => false,
            'answered' => false,
            'data' => $response['data'] ?? [],
        ];
    }

    $data = $response['data'] ?? [];

    if ((int) ($data['Errno'] ?? 0) !== 0) {
        return [
            'success' => false,
            'answered' => (int) ($data['Errno'] ?? 0) !== 0,
            'data' => $data,
        ];
    }

    /*
     * MTN invoice/get returns the invoice inside Receipt.
     */
    $invoiceData = $data['Receipt'] ?? $data;

    if (!is_array($invoiceData)) {
        return [
            'success' => false,
            'answered' => (int) ($data['Errno'] ?? 0) !== 0,
            'data' => $data,
        ];
    }

    if (!array_key_exists('Status', $invoiceData)) {
        return [
            'success' => false,
            'answered' => (int) ($data['Errno'] ?? 0) !== 0,
            'data' => $data,
        ];
    }

    return [
        'success' => true,
        'answered' => true,
        'data' => $invoiceData,
    ];
}

/**
 * An invoice MTN says was paid. What follows from it is decided where every asked gateway's return is decided ({@see ConcludesAGatewayReturn}): it settles
 * this payment and no other, once, and once for one transaction of MTN's.
 */
private function finishSuccessfulPayment(
    PaymentRequest $payment,
    MtnCashTransaction $transaction,
    array $invoiceData
) {
    /*
     * Status 9 فقط = paid successfully.
     */
    if ((int) ($invoiceData['Status'] ?? -1) !== 9) {
        return response()->json([
            'status' => false,
            'message' => 'MTN لم تؤكد نجاح الدفع.',
        ], 422);
    }

    $state = $this->stateOf(payment: $payment, transaction: $transaction, invoiceData: $invoiceData);

    $transaction->update([
        'transaction_number' => $state->reference,
        'status' => $state->isPaid() ? 'paid' : 'verification_pending',
        'mtn_response' => $this->whatIsKeptOf($invoiceData),
    ]);

    if (app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $state) !== ConcludesAGatewayReturn::SUCCESS) {
        return $this->notVerifiedYet();
    }

    return response()->json([
        'status' => true,
        'message' => 'تم الدفع بنجاح.',
        'redirect_url' => $this->getPaymentRedirectUrl(
            $payment,
            'success'
        ),
    ]);
}

/**
 * What a paid invoice says of this payment.
 *
 * MTN is asked about the number this server gave the invoice, which it asked for at the payment's own figure. Where the answer states a number or a figure
 * of its own, that one has to be the same. What the answer leaves out is held by the number that was asked about.
 */
private function stateOf(PaymentRequest $payment, MtnCashTransaction $transaction, array $invoiceData): GatewayTransactionState
{
    $reference = (string) (($invoiceData['Transaction'] ?? '') ?: $transaction->transaction_number ?: 'MTN-' . $transaction->invoice);
    $isAboutAnother = match (true) {
        (string) ($invoiceData['Invoice'] ?? $transaction->invoice) !== (string) $transaction->invoice => 'paid, for another invoice',
        !$this->isTheFigureOf(payment: $payment, stated: $invoiceData['Amount'] ?? null) => 'paid, at another figure',
        default => null,
    };

    return $isAboutAnother !== null
        ? GatewayTransactionState::unknown(reference: $reference, said: $isAboutAnother, saysTaken: true)
        : GatewayTransactionState::paid(
            reference: $reference,
            minorUnits: CurrencyMinorUnit::of(amount: $payment->payment_amount, currencyCode: $payment->currency_code),
            currency: self::CURRENCY,
        );
}

/** MTN is asked about the invoice this server made for the payment. */
public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState
{
    $transaction = MtnCashTransaction::query()->where('payment_id', $payment->id)->latest('id')->first();
    $invoice = $transaction === null ? [] : $this->getInvoiceFromMtn((int) $transaction->invoice);

    return ($invoice['success'] ?? false) && (int) $invoice['data']['Status'] === self::PAID
        ? $this->stateOf(payment: $payment, transaction: $transaction, invoiceData: $invoice['data'])
        : GatewayTransactionState::unknown();
}

private function isTheFigureOf(PaymentRequest $payment, mixed $stated): bool
{
    return $stated === null || (is_numeric($stated) && (int) round((float) $stated) === $this->figureInMinimumUnits(payment: $payment));
}

/** The unit MTN named when the terminal was activated, or null where no answer of its own is kept. */
private function unitOfTheTerminal(): ?int
{
    $fractional = (int) data_get($this->getReadyTerminal()?->terminal_settings, 'Currency.Fractional');

    return $fractional > 0 ? $fractional : null;
}

/** Why no invoice is made at the figure of this payment, in words for the customer, or null when one can be: nobody guesses the unit or rounds the price. */
private function whyItCannotBeAskedForExactly(PaymentRequest $payment): ?string
{
    $unit = $this->unitOfTheTerminal();
    $price = BigDecimal::of((string) $payment->payment_amount)->toScale(CurrencyMinorUnit::places(self::CURRENCY), RoundingMode::HALF_UP);

    return match (true) {
        $unit === null => translate('mtn_cash_cannot_be_used_right_now'),
        $price->multipliedBy($unit)->stripTrailingZeros()->getScale() > 0 => translate('this_way_takes_whole_amounts_only_choose_another_way'),
        default => null,
    };
}

/**
 * The payment's figure in the unit this terminal counts in, which is what MTN is asked for and what its answer is compared with. An invoice made while the
 * unit was still guessed was asked for in hundredths, and is read in them.
 */
private function figureInMinimumUnits(PaymentRequest $payment): int
{
    return (int) round(((float) $payment->payment_amount) * ($this->unitOfTheTerminal() ?? 100));
}

private function notVerifiedYet(): JsonResponse
{
    return response()->json([
        'status' => false,
        'message' => 'تم إرسال التأكيد ولكن تعذر التحقق النهائي من MTN. لم يتم تسجيل الطلب كمدفوع بعد.',
    ], 503);
}


private function getPaymentRedirectUrl(
    PaymentRequest $payment,
    string $flag
): string {

    $response = $this->payment_response(
        $payment,
        $flag
    );

    if (
        $response instanceof
        \Illuminate\Http\RedirectResponse
    ) {
        return $response->getTargetUrl();
    }

    return route(
        $flag === 'success'
            ? 'payment-success'
            : 'payment-fail'
    );
}


private function mtnErrorMessage(array $data): string
{
    $errno = (int) ($data['Errno'] ?? 0);

    return match ($errno) {

        302 =>
            'طرفية MTN Cash محظورة. يرجى التواصل مع MTN.',

        403 =>
            'محفظة العميل محظورة مؤقتًا.',

        404 =>
            'رقم الهاتف غير مرتبط بمحفظة MTN Cash صالحة.',

        409 =>
            'تم دفع هذه الفاتورة مسبقًا.',

        603 =>
            'فاتورة MTN Cash مغلقة.',

        609 =>
            'تم إلغاء الفاتورة.',

        660 =>
            'تم استنفاد محاولات إدخال رمز التحقق.',

        661 =>
            'انتهت صلاحية رمز التحقق. أعد إرسال الرمز.',

        662 =>
            'رمز التحقق غير صحيح.',

        default =>
            !empty($data['Error'])
                ? 'MTN Cash: ' . $data['Error']
                : 'تعذر إتمام العملية عبر MTN Cash.',
    };
}







public function activate()
{
    $terminalId = trim($this->configValues['terminal_id'] ?? '');
    $activationCode = trim($this->configValues['activation_code'] ?? '');
    $serial = trim($this->configValues['serial'] ?? '');
    $apiUrl = rtrim(trim($this->configValues['api_url'] ?? ''), '/');

    if (
        $terminalId === '' ||
        $activationCode === '' ||
        strlen($activationCode) !== 8 ||
        $serial === '' ||
        $apiUrl === ''
    ) {
        return response()->json([
            'status' => false,
            'message' => 'MTN configuration is incomplete.',
        ], 422);
    }

    $connection = $this->connectionTo($apiUrl);

    if ($connection === null) {
        return response()->json(['status' => false, 'message' => self::NOT_AN_ADDRESS], 422);
    }

    $terminal = MtnCashTerminal::where('terminal_id', $terminalId)->first();

    if (!$terminal) {
        return response()->json([
            'status' => false,
            'message' => 'MTN terminal record not found.',
        ], 404);
    }

    if ($terminal->is_activated) {
        return response()->json([
            'status' => false,
            'message' => 'MTN terminal is already activated.',
        ], 409);
    }

    try {
        $privateKey = Crypt::decryptString($terminal->private_key);
        $publicKey = Crypt::decryptString($terminal->public_key);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Unable to read stored RSA keys.',
        ], 500);
    }

    $body = [
        'Secret' => $activationCode,
        'Key' => $publicKey,
        'Serial' => $serial,
    ];

    $flags =
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES;

    if (defined('JSON_UNESCAPED_LINE_TERMINATORS')) {
        $flags |= JSON_UNESCAPED_LINE_TERMINATORS;
    }

    $jsonBody = json_encode($body, $flags);

    $privateResource = openssl_pkey_get_private($privateKey);

    if (!$privateResource) {
        return response()->json([
            'status' => false,
            'message' => 'Invalid MTN private key.',
        ], 500);
    }

    $signature = '';

    if (!openssl_sign(
        $jsonBody,
        $signature,
        $privateResource,
        OPENSSL_ALGO_SHA256
    )) {
        return response()->json([
            'status' => false,
            'message' => 'Unable to sign MTN activation request.',
        ], 500);
    }

    try {
        $response = Http::withOptions($connection)->withHeaders([
            'Subject' => $terminalId,
            'Request-Name' => 'pos_web/pos/activate',
            'X-Signature' => base64_encode($signature),
            'Accept-Language' => 'en',
            'Content-Type' => 'application/json',
        ])
            ->withBody($jsonBody, 'application/json')
            ->timeout(30)
            ->post($apiUrl);

    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => false,
            'message' => 'Unable to connect to MTN.',
        ], 500);
    }

    $responseData = $response->json();

    if (!is_array($responseData)) {
        return response()->json([
            'status' => false,
            'message' => 'Invalid response received from MTN.',
            'http_status' => $response->status(),
            'raw_response' => $response->body(),
        ], 502);
    }

    $errno = (int)($responseData['Errno'] ?? 0);

    $success =
        $response->successful() &&
        $errno === 0 &&
        isset($responseData['Settings']);

    if (!$success) {
        return response()->json([
            'status' => false,
            'message' => 'MTN terminal activation failed.',
            'http_status' => $response->status(),
            'mtn_response' => $responseData,
        ], 422);
    }

    $terminal->update([
        'is_activated' => true,
        'activated_at' => now(),
        'terminal_settings' => $responseData['Settings'],
    ]);

    return response()->json([
        'status' => true,
        'message' => 'MTN terminal activated successfully.',
        'is_activated' => true,
        'settings' => $responseData['Settings'],
    ]);
}


public function authTest()
{
    $terminalId = trim($this->configValues['terminal_id'] ?? '');
    $apiUrl = rtrim(trim($this->configValues['api_url'] ?? ''), '/');

    $terminal = MtnCashTerminal::where('terminal_id', $terminalId)->first();

    if (!$terminal || empty($terminal->private_key)) {
        return response()->json([
            'status' => false,
            'message' => 'MTN terminal/private key not found.',
        ], 422);
    }

    $connection = $this->connectionTo($apiUrl);

    if ($connection === null) {
        return response()->json(['status' => false, 'message' => self::NOT_AN_ADDRESS], 422);
    }

    try {
        $privateKey = Crypt::decryptString($terminal->private_key);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Unable to decrypt MTN private key.',
        ], 500);
    }

    // رقم Invoice للاختبار فقط
    $body = [
        'Invoice' => 999999999999,
    ];

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    if (defined('JSON_UNESCAPED_LINE_TERMINATORS')) {
        $flags |= JSON_UNESCAPED_LINE_TERMINATORS;
    }

    $jsonBody = json_encode($body, $flags);

    $privateResource = openssl_pkey_get_private($privateKey);

    $signature = '';

    if (!$privateResource || !openssl_sign(
        $jsonBody,
        $signature,
        $privateResource,
        OPENSSL_ALGO_SHA256
    )) {
        return response()->json([
            'status' => false,
            'message' => 'Unable to sign MTN request.',
        ], 500);
    }

    try {
        $response = Http::withOptions($connection)->withHeaders([
            'Subject' => $terminalId,
            'Request-Name' => 'pos_web/invoice/get',
            'X-Signature' => base64_encode($signature),
            'Accept-Language' => 'en',
            'Content-Type' => 'application/json',
        ])
            ->withBody($jsonBody, 'application/json')
            ->timeout(30)
            ->post($apiUrl);

    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => false,
            'message' => 'Connection to MTN failed.',
        ], 500);
    }

    return response()->json([
        'http_status' => $response->status(),
        'mtn_response' => $response->json() ?? $response->body(),
    ]);
}

/** Whether the two key files this import reads were put on the server, which is the only time its button is worth drawing. */
public static function originalKeyFilesAreThere(): bool
{
    return file_exists(storage_path('app/mtn/private.pem')) && file_exists(storage_path('app/mtn/public.pem'));
}

public function importOriginalKeys()
{
    $terminalId = trim($this->configValues['terminal_id'] ?? '');

    if ($terminalId === '') {
        return response()->json([
            'status' => false,
            'message' => 'Terminal ID missing.',
        ], 422);
    }

    $privateKeyPath = storage_path('app/mtn/private.pem');
    $publicKeyPath = storage_path('app/mtn/public.pem');

    if (!self::originalKeyFilesAreThere()) {
        return response()->json([
            'status' => false,
            'message' => 'Key files not found.',
        ], 404);
    }

    $privateKey = trim(file_get_contents($privateKeyPath));
    $publicKeyPem = trim(file_get_contents($publicKeyPath));

    if (!openssl_pkey_get_private($privateKey)) {
        return response()->json([
            'status' => false,
            'message' => 'Invalid private key.',
        ], 422);
    }

    $publicKeyBase64 = preg_replace(
        '/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\r|\n/',
        '',
        $publicKeyPem
    );

    MtnCashTerminal::updateOrCreate(
        ['terminal_id' => $terminalId],
        [
            'private_key' => Crypt::encryptString($privateKey),
            'public_key' => Crypt::encryptString($publicKeyBase64),
            'is_activated' => false,
            'activated_at' => null,
        ]
    );

    return response()->json([
        'status' => true,
        'message' => 'Original MTN keys imported successfully.',
        'terminal_id' => $terminalId,
    ]);
}

    public function generateKeys(Request $request)
    {
        $validator = Validator::make([
            'terminal_id' => $this->configValues['terminal_id'] ?? null,
        ], [
            'terminal_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'MTN Terminal ID is not configured.',
            ], 422);
        }

        $terminalId = trim($this->configValues['terminal_id']);

        $existingTerminal = MtnCashTerminal::where('terminal_id', $terminalId)->first();

        if ($existingTerminal && !empty($existingTerminal->private_key)) {
            return response()->json([
                'status' => false,
                'message' => 'RSA keys already exist for this terminal. Existing keys were not changed.',
            ], 409);
        }

        $keyConfig = [
            'private_key_bits' => 1024,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $resource = openssl_pkey_new($keyConfig);

        if ($resource === false) {
            return response()->json([
                'status' => false,
                'message' => 'Unable to generate RSA key pair.',
            ], 500);
        }

        $privateKey = '';

        if (!openssl_pkey_export($resource, $privateKey)) {
            return response()->json([
                'status' => false,
                'message' => 'Unable to export RSA private key.',
            ], 500);
        }

        $details = openssl_pkey_get_details($resource);

        if (!$details || empty($details['key'])) {
            return response()->json([
                'status' => false,
                'message' => 'Unable to extract RSA public key.',
            ], 500);
        }

        $publicKeyPem = $details['key'];

        $publicKeyBase64 = str_replace(
            [
                '-----BEGIN PUBLIC KEY-----',
                '-----END PUBLIC KEY-----',
                "\r",
                "\n",
            ],
            '',
            $publicKeyPem
        );

        DB::transaction(function () use (
            $terminalId,
            $privateKey,
            $publicKeyBase64
        ) {
            MtnCashTerminal::updateOrCreate(
                [
                    'terminal_id' => $terminalId,
                ],
                [
                    'private_key' => Crypt::encryptString($privateKey),
                    'public_key' => Crypt::encryptString($publicKeyBase64),
                    'is_activated' => false,
                    'activated_at' => null,
                ]
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'MTN RSA keys generated and stored successfully.',
            'terminal_id' => $terminalId,
            'is_activated' => false,
        ]);
    }







public function activationPrecheck()
{
    $terminalId = trim($this->configValues['terminal_id'] ?? '');
    $activationCode = trim($this->configValues['activation_code'] ?? '');
    $serial = trim($this->configValues['serial'] ?? '');
    $apiUrl = trim($this->configValues['api_url'] ?? '');

    if ($terminalId === '') {
        return response()->json([
            'status' => false,
            'message' => 'Terminal ID is missing.',
        ], 422);
    }

    if ($activationCode === '' || strlen($activationCode) !== 8) {
        return response()->json([
            'status' => false,
            'message' => 'Activation Code must be exactly 8 characters.',
        ], 422);
    }

    if ($serial === '') {
        return response()->json([
            'status' => false,
            'message' => 'Serial is missing.',
        ], 422);
    }

    if ($apiUrl === '') {
        return response()->json([
            'status' => false,
            'message' => 'API URL is missing.',
        ], 422);
    }

    $terminal = MtnCashTerminal::where('terminal_id', $terminalId)->first();

    if (!$terminal) {
        return response()->json([
            'status' => false,
            'message' => 'MTN terminal record was not found.',
        ], 404);
    }

    if (empty($terminal->private_key) || empty($terminal->public_key)) {
        return response()->json([
            'status' => false,
            'message' => 'RSA keys are missing.',
        ], 422);
    }

    try {
        $privateKey = Crypt::decryptString($terminal->private_key);
        $publicKey = Crypt::decryptString($terminal->public_key);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Unable to decrypt stored RSA keys.',
        ], 500);
    }

    $privateResource = openssl_pkey_get_private($privateKey);

    if (!$privateResource) {
        return response()->json([
            'status' => false,
            'message' => 'Stored private key is invalid.',
        ], 500);
    }

    $body = [
        'Secret' => $activationCode,
        'Key' => $publicKey,
        'Serial' => $serial,
    ];

    $jsonBody = json_encode(
        $body,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    $signature = '';

    $signed = openssl_sign(
        $jsonBody,
        $signature,
        $privateResource,
        OPENSSL_ALGO_SHA256
    );

    if (!$signed) {
        return response()->json([
            'status' => false,
            'message' => 'RSA signature test failed.',
        ], 500);
    }

    return response()->json([
        'status' => true,
        'message' => 'MTN activation pre-check passed. No request was sent to MTN.',
        'terminal_id' => $terminalId,
        'serial' => $serial,
        'api_url' => $apiUrl,
        'public_key_length' => strlen($publicKey),
        'signature_length' => strlen(base64_encode($signature)),
        'already_activated' => (bool) $terminal->is_activated,
    ]);
}





}