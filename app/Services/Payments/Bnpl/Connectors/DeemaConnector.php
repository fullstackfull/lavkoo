<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

/**
 * deema of Kuwait, as docs.deema.me describes it (read 2027-01-01). Two servers of its own, and the key goes as it is after the word `Basic`.
 *
 * `authorized` is an approved purchase whose funds are kept and is not money: only `captured` is. No document names a request that captures, so nothing
 * here asks for one and the state is read until deema says it.
 */
final class DeemaConnector extends InstalmentConnector
{
    public const KEY = 'deema';

    public const PROTOCOL = 'v1';

    private const API_KEY = 'api_key';

    private const SIGNATURE_HEADER = 'signature_header';

    private const LIVE = 'https://api.deema.me/api/merchant/v1';

    private const SANDBOX = 'https://sandbox-api.deema.me/api/merchant/v1';

    private const NOT_FOUND = 404;

    private const A_PURCHASE_NOBODY_MADE = 'a-look-at-the-connection';

    private const STATES = [
        'pending' => PaymentState::WAITING,
        'authorized' => PaymentState::AUTHORISED,
        'captured' => PaymentState::COLLECTED,
        'fully_captured' => PaymentState::COLLECTED,
        'partially_captured' => PaymentState::IN_REVIEW,
        'declined' => PaymentState::FAILED,
        'declined_by_regulator' => PaymentState::FAILED,
        'declined_by_deema' => PaymentState::FAILED,
        'payment_cancelled' => PaymentState::CANCELLED,
        'expired' => PaymentState::EXPIRED,
        'partially_refunded' => PaymentState::COLLECTED,
        'fully_refunded' => PaymentState::COLLECTED,
    ];

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'deema',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PAY_LATER],
            fields: [
                new CredentialField(name: self::API_KEY, words: 'api_key', help: 'deema_key_is_in_its_portal_and_signs_its_notifications_too'),
                new CredentialField(name: self::SIGNATURE_HEADER, words: 'deema_signature_header', isSecret: false, isRequired: false, help: 'deema_signature_header_is_the_name_you_wrote_in_its_portal'),
                new CredentialField(name: 'public_key', words: 'public_key', isSecret: false, isRequired: false, help: 'without_it_no_plan_is_shown_under_a_price'),
            ],
            documentation: 'https://docs.deema.me',
            limit: 'deema_limits_in_words',
            protocols: [self::PROTOCOL],
            provesItsCountries: true,
        );
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        if ($attempt->providerReference === null || $this->gapIn(account: $account) !== null || TheSameAccount::differenceBetween(account: $account, attempt: $attempt) !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent');
        }

        $reply = $this->call($account, static fn (PendingRequest $deema): Response => $deema->post('/order/' . rawurlencode($attempt->providerReference) . '/refund', [
            'amount' => (float) $amount->amount,
            'currency' => $amount->currency,
            'comment' => $reason ?? $idempotencyKey,
            'merchant_reference' => $idempotencyKey,
        ]));
        $isThisOne = $reply->isGood() && ($reply->body['success'] ?? null) === true && $reply->text('data.order_reference') === $attempt->providerReference;

        // The figure it answers with is not said to be of this refund or of all of them, so it is not compared.
        return match (true) {
            $isThisOne => new RefundAnswer(state: RefundState::GIVEN_BACK, reference: $idempotencyKey, said: $reply->text('data.order_status')),
            $reply->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, said: $reply->said()),
            default => new RefundAnswer(state: RefundState::UNKNOWN, reference: $idempotencyKey, said: $reply->said()),
        };
    }

    /** Signed with the account's own key over three values, in a header whose name the merchant chose in deema's portal. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $key = (string) $account->secret(self::API_KEY);
        $header = (string) $account->secret(self::SIGNATURE_HEADER);
        $signature = $header === '' ? null : $notification->headers->get($header);
        $sent = json_decode($notification->getContent(), true);

        if ($key === '' || !is_string($signature) || !is_array($sent)) {
            return false;
        }
        $signed = '';
        foreach (['purchase_id' => 'purchase_id', 'purchase_status' => 'status', 'order_reference' => 'order_ref'] as $word => $field) {
            $value = $sent[$field] ?? null;
            if (!is_string($value) && !is_int($value)) {
                return false;
            }
            $signed .= $word . $value;
        }

        return hash_equals(hash_hmac('sha256', $signed, $key), strtolower(trim($signature)));
    }

    /** It names a purchase and is never believed about its money: the signature covers no amount, so the purchase is read again. */
    public function noticeOf(Request $notification): ?Notice
    {
        $sent = new ProviderReply(status: null, body: (array) json_decode($notification->getContent(), true));
        $purchase = $sent->text('order_ref');

        return $purchase === null || $purchase === '' ? null : new Notice(
            event: $sent->text('status') ?? 'purchase',
            eventId: hash('sha256', $notification->getContent()),
            providerReference: $purchase,
            ourReference: $sent->text('merchant_order_ref'),
        );
    }

    protected function gapIn(AccountInUse $account): ?string
    {
        return self::areFilled($account, [self::API_KEY]) ? null : 'keys_missing';
    }

    protected function send(AccountInUse $account, Attempt $attempt, ExactAmount $amount, BnplPurchase $purchase, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $reply = $this->call($account, static fn (PendingRequest $deema): Response => $deema->post('/purchase', [
            'amount' => (float) $amount->amount,
            'currency_code' => $amount->currency,
            'merchant_order_id' => $attempt->id,
            'merchant_urls' => ['success' => $returnTo, 'failure' => $returnTo],
        ]));
        if (!$reply->isGood()) {
            return self::notStarted($reply);
        }
        $page = self::page($reply->text('data.redirect_link'));

        return new ProviderAnswer(
            state: $page === null ? PaymentState::UNKNOWN : PaymentState::WAITING,
            reference: $reply->text('data.order_reference'),
            redirectTo: $page,
            said: $reply->text('data.order_status'),
        );
    }

    protected function ask(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $address = $attempt->providerReference === null
            ? '/purchase/' . rawurlencode($attempt->id) . '/retrieve_by_merchant_id'
            : '/purchase/' . rawurlencode($attempt->providerReference) . '/retrieve_by_reference';
        $reply = $this->call($account, static fn (PendingRequest $deema): Response => $deema->get($address));
        $word = strtolower((string) $reply->text('data.status'));
        $currency = $reply->text('data.currency_code');

        return !$reply->isGood()
            ? new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $reply->said())
            : new ProviderAnswer(
                state: self::STATES[$word] ?? PaymentState::UNKNOWN,
                reference: $reply->text('data.order_reference'),
                units: $this->unitsOf(amount: $reply->text('data.amount'), currency: $currency),
                currency: $currency,
                ourReference: $reply->text('data.merchant_order_id'),
                said: $word,
            );
    }

    protected function endsIt(AccountInUse $account, Attempt $attempt): bool
    {
        if ($attempt->providerReference === null) {
            return false;
        }
        $reply = $this->call($account, static fn (PendingRequest $deema): Response => $deema->post('/purchase/' . rawurlencode($attempt->providerReference) . '/cancel-order'));

        return $reply->isGood()
            && $reply->text('data.order_reference') === $attempt->providerReference
            && (self::STATES[strtolower((string) $reply->text('data.status'))] ?? null) === PaymentState::CANCELLED;
    }

    /** A purchase nobody made is answered 404, and only to a key deema knows. */
    protected function knowsTheKeysOf(AccountInUse $account): ProviderReply
    {
        $reply = $this->call($account, static fn (PendingRequest $deema): Response => $deema->get('/purchase/' . self::A_PURCHASE_NOBODY_MADE . '/retrieve_by_merchant_id'));

        return $reply->status === self::NOT_FOUND ? new ProviderReply(status: 200) : $reply;
    }

    /** @param callable(PendingRequest): Response $call */
    private function call(AccountInUse $account, callable $call): ProviderReply
    {
        return ProviderCall::to(
            host: $account->isTest() ? self::SANDBOX : self::LIVE,
            headers: ['Authorization' => 'Basic ' . $account->secret(self::API_KEY)],
            call: $call,
        );
    }
}
