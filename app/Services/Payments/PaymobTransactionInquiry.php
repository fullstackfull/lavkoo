<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\Settings\StoredCredentials;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Asks Paymob what became of one of its transactions (D2-11), with the key of the account the payment was taken through.
 *
 * Paymob's retrieve-transaction endpoint answers the same fields its browser return carries — success, amount_cents, currency — with the difference
 * that this answer came over a connection the server made, authenticated with a key only the server and Paymob hold. A browser carries whatever it is
 * handed; this does not.
 *
 * The host is pinned to the list of Paymob regions the controller already knows, so a settings row an attacker can reach cannot send a live secret key
 * to a host of their own — the same control App\Services\MyFatoorah\MyFatoorahClient applies to its own base URL.
 */
final class PaymobTransactionInquiry implements GatewayTransactionInquiry
{
    /** Paymob's regional hosts, as App\Http\Controllers\Payment_Methods\PaymobController lists them. A host outside this list is never called. */
    public const HOSTS = [
        'https://accept.paymob.com',
        'https://pakistan.paymob.com',
        'https://ksa.paymob.com',
        'https://oman.paymob.com',
        'https://uae.paymob.com',
    ];

    /** The regions as the settings of this gateway write them. */
    public const HOST_OF_A_REGION = [
        'egypt' => self::HOSTS[0],
        'PAK' => self::HOSTS[1],
        'KSA' => self::HOSTS[2],
        'oman' => self::HOSTS[3],
        'UAE' => self::HOSTS[4],
    ];

    private const PATH = '/api/acceptance/transactions/';

    private const TOKEN_PATH = '/api/auth/tokens';

    /** Paymob's inquiry by the reference WE gave the intention, which is the payment's own id (`special_reference`). */
    private const INQUIRY_PATH = '/api/ecommerce/orders/transaction_inquiry';

    /**
     * Whether Paymob can be asked at all.
     *
     * THE SECRET FALLS BACK TO THE PLATFORM SETTINGS ROW, and that is a repair rather than a convenience.
     * This used to require a company account, and `GatewayAccountRegistry::covers()` is true for Paymob
     * from the moment the gateway is on the list -- it does not ask whether per-company accounts are
     * switched on. So on today's platform, where no payment carries an account stamp, switching
     * `GCC_PAYMENT_CONFIRM_RETURNS` on made every Paymob return unconfirmable, and an unconfirmable
     * return settles nothing: the switch would have refused every Paymob payment on the platform the day
     * it was turned on. The platform row is the credential every Paymob payment is actually taken with
     * (`PaymobController::credentialsFor` falls back to it in the same way), so asking with it is asking
     * with the right key.
     */
    public function canAsk(?PaymentGatewayAccount $account): bool
    {
        return ($this->key(account: $account, name: 'api_key') ?? $this->key(account: $account, name: 'secret_key')) !== null && $this->host() !== null;
    }

    public function transaction(?PaymentGatewayAccount $account, string $reference): GatewayTransactionState
    {
        if (trim($reference) === '' || !$this->canAsk(account: $account)) {
            return GatewayTransactionState::unknown();
        }

        $url = $this->host() . self::PATH . rawurlencode(trim($reference));

        try {
            $identity = $this->identity(account: $account);
            if ($identity === null) {
                return GatewayTransactionState::unknown();
            }
            $response = $this->http()->withHeaders(['Authorization' => $identity])->get($url);
        } catch (ConnectionException) {
            // A dropped connection says nothing about whether the money moved.
            Log::warning('paymob.inquiry_unreachable', ['account' => $account?->id]);

            return GatewayTransactionState::unknown();
        }

        if (!$response->successful()) {
            Log::warning('paymob.inquiry_refused_to_answer', ['account' => $account?->id, 'status' => $response->status()]);

            return GatewayTransactionState::unknown();
        }

        return $this->read(body: $response->json(), reference: $reference);
    }

    /** @param mixed $body what Paymob answered */
    private function read(mixed $body, string $reference): GatewayTransactionState
    {
        if (!is_array($body)) {
            return GatewayTransactionState::unknown();
        }

        $success = $body['success'] ?? null;
        $pending = $body['pending'] ?? null;
        $amount = $body['amount_cents'] ?? null;
        $currency = $body['currency'] ?? null;

        $ours = $this->ourReferenceIn(body: $body);

        if ($this->isTrue(value: $pending)) {
            return GatewayTransactionState::open(reference: $reference, merchantReference: $ours);
        }

        if (!$this->isTrue(value: $success)) {
            // Paymob said so itself: this transaction did not take the money.
            return $success === null
                ? GatewayTransactionState::unknown()
                : GatewayTransactionState::refused(reference: $reference, merchantReference: $ours);
        }

        if ($this->wasGivenBack(body: $body)) {
            Log::warning('paymob.transaction_was_given_back', ['transaction' => $reference, 'reference' => $ours]);

            return GatewayTransactionState::unknown();
        }

        if ($this->isTrue(value: $body['is_auth'] ?? null) && !$this->isTrue(value: $body['is_capture'] ?? null)) {
            // The bank holds the money and nobody has taken it yet.
            Log::warning('paymob.transaction_is_authorised_and_not_captured', ['transaction' => $reference, 'reference' => $ours]);

            return GatewayTransactionState::open(reference: $reference, merchantReference: $ours);
        }

        if (!is_numeric($amount) || !is_string($currency) || $currency === '') {
            // Paid, but the answer does not say how much of what. Unusable as a confirmation.
            return GatewayTransactionState::unknown();
        }

        return GatewayTransactionState::paid(
            reference: $reference,
            minorUnits: $amount,
            currency: strtoupper($currency),
            merchantReference: $ours,
        );
    }

    /**
     * Whether the money of a successful transaction is with the customer again. `success` says how the transaction went on the day, and Paymob keeps it
     * true on one that was voided or refunded since; a void and a refund are successful transactions of their own as well. None of them is money this
     * shop holds.
     *
     * @param array<string, mixed> $body
     */
    private function wasGivenBack(array $body): bool
    {
        foreach (['is_voided', 'is_refunded', 'is_void', 'is_refund'] as $flag) {
            if ($this->isTrue(value: $body[$flag] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The reference WE gave the intention, as Paymob's answer reports it: `special_reference` on the way out, `merchant_order_id` on the way back.
     *
     * The retrieve-transaction endpoint writes it inside the transaction's order; the inquiry endpoint answers the transaction with it beside the
     * order as well, so both shapes are read. Null when the answer does not carry it, because the field is Paymob's to send and a caller that
     * read "absent" as "another payment's" would refuse every payment on an endpoint that leaves it out.
     *
     * @param mixed $body what Paymob answered, in whatever shape it answered it
     */
    private function ourReferenceIn(mixed $body): ?string
    {
        if (!is_array($body)) {
            return null;
        }

        $order = $body['order'] ?? null;
        $candidates = [
            is_array($order) ? ($order['merchant_order_id'] ?? null) : null,
            $body['merchant_order_id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_scalar($candidate) && trim((string) $candidate) !== '') {
                return trim((string) $candidate);
            }
        }

        return null;
    }

    /** Paymob writes its booleans as true, "true" and 1 depending on the field and the endpoint. */
    private function isTrue(mixed $value): bool
    {
        return $value === true || $value === 1 || (is_string($value) && strcasecmp($value, 'true') === 0);
    }

    /**
     * What became of the transaction of OUR OWN reference, which is what a recovery sweep has to ask with.
     *
     * A customer who closed the browser at Paymob never came back with Paymob's transaction id, so there
     * is nothing on the payment row to ask `transaction()` about. What the shop does hold is the reference
     * it gave the intention when the payment started -- the payment's own id, sent as `special_reference`
     * for exactly this reason -- and Paymob's inquiry endpoint answers on it.
     *
     * The answer is read by the same `read()` as the other endpoint's, so a sweep and a browser return
     * cannot come to different conclusions about one transaction; and the reference the state carries is
     * PAYMOB's transaction id out of the answer, never ours, because that is what the confirmation
     * register holds and what one-transaction-settles-one-payment is keyed on.
     */
    public function transactionOfOurReference(?PaymentGatewayAccount $account, string $ourReference): GatewayTransactionState
    {
        if (trim($ourReference) === '' || !$this->canAsk(account: $account)) {
            return GatewayTransactionState::unknown();
        }

        try {
            $identity = $this->identity(account: $account);
            if ($identity === null) {
                return GatewayTransactionState::unknown();
            }
            $response = $this->http()->withHeaders(['Authorization' => $identity])->post($this->host() . self::INQUIRY_PATH, ['merchant_order_id' => trim($ourReference)]);
        } catch (ConnectionException) {
            Log::warning('paymob.inquiry_unreachable', ['account' => $account?->id, 'reference' => $ourReference]);

            return GatewayTransactionState::unknown();
        }

        if (!$response->successful()) {
            // 404 is Paymob saying it has no transaction of this reference, which is the ordinary answer
            // for a customer who abandoned before paying. It is not a refusal and it settles nothing.
            Log::info('paymob.inquiry_has_no_transaction_of_our_reference', ['status' => $response->status(), 'reference' => $ourReference]);

            return GatewayTransactionState::unknown();
        }

        $body = $response->json();
        $paymobsOwnReference = is_array($body) ? ($body['id'] ?? null) : null;

        if (!is_scalar($paymobsOwnReference) || (string) $paymobsOwnReference === '') {
            return GatewayTransactionState::unknown();
        }

        $named = $this->ourReferenceIn(body: $body);

        if ($named !== null && strcasecmp($named, trim($ourReference)) !== 0) {
            // Asked about one of our references and answered about another: not a refusal of ours, and certainly not a confirmation of it.
            Log::warning('paymob.inquiry_answered_about_another_reference', ['asked' => trim($ourReference), 'named' => $named]);

            return GatewayTransactionState::unknown();
        }

        return $this->read(body: $body, reference: (string) $paymobsOwnReference);
    }

    /**
     * How this shop says who it is. Paymob's questions about a transaction are asked with a token made from the API key ("Transaction inquiry",
     * 28 June 2026, read 31 December 2026). A shop that has written no API key, or one Paymob gives no token for, is asked for as before, with its secret key:
     * settings of an earlier form may still hold an API key that is long out of use.
     */
    private function identity(?PaymentGatewayAccount $account): ?string
    {
        $apiKey = $this->key(account: $account, name: 'api_key');
        $secretKey = $this->key(account: $account, name: 'secret_key');
        $asBefore = $secretKey === null ? null : 'Token ' . $secretKey;
        if ($apiKey === null) {
            return $asBefore;
        }

        $response = $this->http()->post($this->host() . self::TOKEN_PATH, ['api_key' => $apiKey]);
        $token = $response->successful() ? $response->json('token') : null;
        if (!is_string($token) || $token === '') {
            Log::warning('paymob.inquiry_was_given_no_token', ['account' => $account?->id, 'status' => $response->status()]);

            return $asBefore;
        }

        return 'Bearer ' . $token;
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout((int) config('gcc.storefronts.payment_accounts.inquiry.connect_timeout', 10))
            ->timeout((int) config('gcc.storefronts.payment_accounts.inquiry.timeout', 30))
            // A redirect would send the key again, to wherever it points.
            ->withoutRedirecting();
    }

    /**
     * The account's own key. A payment of no account is asked about with the platform settings row's, and so is one whose account has none of any kind: an
     * account that has a secret key of its own is never asked for with the API key of the platform.
     */
    private function key(?PaymentGatewayAccount $account, string $name): ?string
    {
        $secrets = app(GatewayAccountSecrets::class);
        $own = $account === null ? null : $secrets->read(account: $account, name: $name);
        if (is_string($own) && $own !== '') {
            return $own;
        }
        if ($account !== null && $name === 'api_key' && (string) $secrets->read(account: $account, name: 'secret_key') !== '') {
            return null;
        }
        $ofThePlatform = $this->platformValues()[$name] ?? null;

        return is_scalar($ofThePlatform) && (string) $ofThePlatform !== '' ? (string) $ofThePlatform : null;
    }

    /**
     * The one platform-wide settings row, read the way the gateway's own controller reads
     * it: the live blob while the row's mode is live, the test blob while it is test, and nothing for a row
     * whose mode is neither -- a malformed row must never hand a test key to a live gateway or the reverse.
     *
     * @return array<string, mixed>
     */
    private function platformValues(): array
    {
        if (!Schema::hasTable('addon_settings')) {
            return [];
        }

        $row = app(StoredCredentials::class)->row(
            row: DB::table('addon_settings')->where('key_name', 'paymob_accept')->where('settings_type', 'payment_config')->first(),
        );
        $blob = match ($row->mode ?? null) {
            'live' => $row->live_values ?? null,
            'test' => $row->test_values ?? null,
            default => null,
        };
        $values = json_decode((string) $blob, true);

        return is_array($values) ? $values : [];
    }

    /**
     * The host the payments are made at, which the platform row names by its region; the configured one where the row names none. Only while it is one
     * Paymob publishes.
     */
    private function host(): ?string
    {
        $ofTheRow = self::HOST_OF_A_REGION[$this->platformValues()['supported_country'] ?? ''] ?? null;
        if ($ofTheRow !== null) {
            return $ofTheRow;
        }

        $configured = (string) config('gcc.storefronts.payment_accounts.inquiry.paymob_host', self::HOSTS[0]);

        return in_array($configured, self::HOSTS, true) ? $configured : null;
    }
}
