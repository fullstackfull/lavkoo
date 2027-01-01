<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Bnpl\Plans\TalyPlans;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Local\TheSameAccount;
use App\Services\Storefront\AppLanguageCode;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Taly of Kuwait, as docs.taly.io describes it (read 2027-01-01).
 *
 * **Two things wait for a document.** Its pages name the server of the test environment and no other, so a live account is refused before anything is sent.
 * And what it answers to a question about an order is not written down: the words it uses elsewhere are read there and anything else is no answer, so
 * reading is not declared as an ability and a payment is settled by its signed notification, which names the amount, the currency and both references.
 */
final class TalyConnector extends InstalmentConnector
{
    public const KEY = 'taly';

    public const PROTOCOL = 'v2';

    private const CLIENT = 'client_id';

    private const CLIENT_SECRET = 'client_secret';

    private const USER = 'username';

    private const PASSWORD = 'api_password';

    private const SANDBOX = 'https://api.dev-taly.io';

    /** Taly's number for the order, which a refund asks for. Its token for the same order is the reference. */
    private const KEPT_ORDER = 'taly_order';

    private const SIGNATURE = 'Taly-Signature';

    private const STATES = [
        'INITIATED' => PaymentState::WAITING,
        'CONFIRMED' => PaymentState::COLLECTED,
        'CANCELLED' => PaymentState::CANCELLED,
        'REJECTED' => PaymentState::FAILED,
    ];

    /** An order of this reference exists: an earlier start was done and its answer was lost. */
    private const ALREADY_THERE = 'T714';

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'taly',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PAY_LATER],
            fields: [
                new CredentialField(name: self::CLIENT, words: 'taly_client_name', isSecret: false, help: 'taly_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::CLIENT_SECRET, words: 'taly_client_secret', help: 'taly_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::USER, words: 'taly_user_name', isSecret: false, help: 'taly_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::PASSWORD, words: 'taly_password', help: 'taly_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: GatewayAccountSecrets::WEBHOOK_SECRET, words: 'paying_later_notification_secret', help: 'taly_settles_by_its_signed_notification_so_this_key_is_needed'),
                new CredentialField(name: TalyPlans::NUMBER_OF_PAYMENTS, words: 'taly_number_of_payments', isSecret: false, isRequired: false, help: 'taly_number_of_payments_is_three_or_four_as_in_your_contract'),
            ],
            documentation: 'https://docs.taly.io',
            limit: 'taly_limits_in_words',
            protocols: [self::PROTOCOL],
            provesItsCountries: true,
        );
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $order = $attempt->kept[self::KEPT_ORDER] ?? null;
        if ($order === null || $this->gapIn(account: $account) !== null || TheSameAccount::differenceBetween(account: $account, attempt: $attempt) !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent');
        }
        $session = $this->session(account: $account);
        if (!$session->isGood()) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $session->said());
        }

        $reply = $this->call($session, static fn (PendingRequest $taly): Response => $taly->put('/accounts/merchant/orders/refund', [
            'orderId' => (string) $order,
            'refundAmount' => (float) $amount->amount,
            'returnReason' => $reason ?? $idempotencyKey,
            'currency' => $amount->currency,
            'merchantRefundId' => $idempotencyKey,
        ]));
        $isGiven = $reply->isGood() && $reply->text('refundStatus') === 'SUCCESS' && $reply->text('orderId') === (string) $order;

        return match (true) {
            $isGiven => new RefundAnswer(
                state: RefundState::GIVEN_BACK,
                reference: $idempotencyKey,
                units: $this->unitsOf(amount: $reply->text('refundAmount'), currency: $amount->currency),
                currency: $amount->currency,
                said: $reply->text('refundStatus'),
            ),
            $reply->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, said: $reply->text('errorCode') ?? $reply->said()),
            default => new RefundAnswer(state: RefundState::UNKNOWN, reference: $idempotencyKey, said: $reply->said()),
        };
    }

    /** The values in the order of their names, joined by `&` and written as they were sent: an amount of 2.000 is signed as 2.000. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $secret = (string) $account->secret(GatewayAccountSecrets::WEBHOOK_SECRET);
        $signature = $notification->headers->get(self::SIGNATURE);
        $values = self::valuesAsWritten($notification);

        if ($secret === '' || !is_string($signature) || $values === []) {
            return false;
        }
        ksort($values);

        return hash_equals(hash_hmac('sha256', implode('&', $values), $secret), strtolower(trim($signature)));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $values = self::valuesAsWritten($notification);
        $token = $values['orderToken'] ?? '';
        if ($token === '') {
            return null;
        }
        $says = $this->told(
            word: $values['orderStatus'] ?? null,
            reference: $token,
            ours: $values['merchantOrderId'] ?? null,
            amount: $values['amount'] ?? null,
            currency: $values['currency'] ?? null,
        );

        return new Notice(
            event: strtolower($values['orderStatus'] ?? '') ?: 'order',
            eventId: hash('sha256', $notification->getContent()),
            providerReference: $token,
            ourReference: $values['merchantOrderId'] ?? null,
            says: $says,
        );
    }

    protected function gapIn(AccountInUse $account): ?string
    {
        return match (true) {
            !$account->isTest() => 'live_server_is_in_no_document',
            !self::areFilled($account, [self::CLIENT, self::CLIENT_SECRET, self::USER, self::PASSWORD, GatewayAccountSecrets::WEBHOOK_SECRET]) => 'keys_missing',
            default => null,
        };
    }

    protected function send(AccountInUse $account, Attempt $attempt, ExactAmount $amount, BnplPurchase $purchase, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $customer = $purchase->customer;
        $country = $purchase->deliveryAddress?->country ?? $attempt->route->market;
        $phone = MarketPhone::nationalNumberAfterItsCode(country: $country, raw: $customer->phone);
        $missing = match (true) {
            blank($customer->name) => 'customer_name_missing',
            blank($customer->email) => 'customer_email_missing',
            $phone === null => 'customer_phone_missing',
            default => null,
        };
        if ($missing !== null) {
            return self::notSent($missing);
        }
        $session = $this->session(account: $account);
        if (!$session->isGood()) {
            return self::notSent('keys_' . $session->said());
        }

        $name = Str::squish($customer->name);
        $reply = $this->call($session, static fn (PendingRequest $taly): Response => $taly->post('/accounts/payment/v2/initiate', [
            'merchantOrderId' => $attempt->id,
            'language' => AppLanguageCode::of(app()->getLocale()) === 'ar' ? 'ar' : 'en',
            'totalAmount' => (float) $amount->amount,
            'currency' => $amount->currency,
            'merchantRedirectUrl' => $returnTo,
            'postBackUrl' => $notifyAt,
            'customerDetails' => [
                'firstName' => Str::before($name, ' '),
                'lastName' => Str::contains($name, ' ') ? Str::after($name, ' ') : '',
                'phoneNumber' => $phone,
                'customerEmail' => $customer->email,
            ],
            // The basket keeps the one name the customer saw, so Taly is given it in both places.
            'orderItems' => array_map(static fn (BnplPurchaseLine $line): array => [
                'sku' => $line->reference,
                'name' => $line->name,
                'nameArabic' => $line->name,
                'quantity' => $line->quantity,
                'itemPrice' => (float) $line->unitAmount,
            ], $purchase->lines),
        ]));
        if (!$reply->isGood()) {
            return $reply->text('errorCode') === self::ALREADY_THERE
                ? new ProviderAnswer(state: PaymentState::UNKNOWN, said: 'an_order_of_this_reference_is_there_already')
                : self::notStarted($reply);
        }
        $page = self::page($reply->text('secureCheckoutUrl'));

        return new ProviderAnswer(
            state: $page === null ? PaymentState::UNKNOWN : PaymentState::WAITING,
            reference: $reply->text('orderToken'),
            redirectTo: $page,
            said: $reply->text('orderStatus'),
            keep: array_filter([self::KEPT_ORDER => $reply->text('talyOrderId')]),
        );
    }

    protected function ask(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $session = $this->session(account: $account);
        $reply = $session->isGood()
            ? $this->call($session, static fn (PendingRequest $taly): Response => $taly->get('/accounts/merchant/orders', ['merchantOrderId' => $attempt->id]))
            : $session;

        return $reply->isGood() && $reply->text('merchantOrderId') === $attempt->id
            ? $this->told(
                word: $reply->text('orderStatus'),
                reference: $reply->text('orderToken') ?? $attempt->providerReference,
                ours: $attempt->id,
                amount: $reply->text('totalAmount'),
                currency: $reply->text('currency'),
            )
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $reply->isGood() ? 'answer_is_in_no_document' : $reply->said());
    }

    /** A confirmed order is refused here, so an order it accepts to end was not paid. */
    protected function endsIt(AccountInUse $account, Attempt $attempt): bool
    {
        $session = $attempt->providerReference === null ? null : $this->session(account: $account);

        return $session?->isGood() === true
            && $this->call($session, static fn (PendingRequest $taly): Response => $taly->post('/accounts/payment/cancel/' . rawurlencode($attempt->providerReference)))->isGood();
    }

    protected function knowsTheKeysOf(AccountInUse $account): ProviderReply
    {
        return $this->session(account: $account);
    }

    private function told(?string $word, ?string $reference, ?string $ours, ?string $amount, ?string $currency): ProviderAnswer
    {
        return new ProviderAnswer(
            state: self::STATES[strtoupper((string) $word)] ?? PaymentState::UNKNOWN,
            reference: $reference,
            units: $this->unitsOf(amount: $amount, currency: $currency),
            currency: $currency,
            ourReference: $ours,
            said: $word,
        );
    }

    /** A session of its own for each request: the word that opens it lasts a day and is a key, so it is kept nowhere. */
    private function session(AccountInUse $account): ProviderReply
    {
        $reply = ProviderCall::to(
            host: self::SANDBOX,
            headers: ['Authorization' => 'Basic ' . base64_encode($account->secret(self::CLIENT) . ':' . $account->secret(self::CLIENT_SECRET))],
            call: static fn (PendingRequest $taly): Response => $taly->asForm()->post('/uaa/oauth/token', [
                'username' => $account->secret(self::USER),
                'password' => $account->secret(self::PASSWORD),
                'grant_type' => 'password',
                'scope' => 'api',
            ]),
        );

        return $reply->isGood() && blank($reply->text('access_token')) ? new ProviderReply(status: null) : $reply;
    }

    /** @param callable(PendingRequest): Response $call */
    private function call(ProviderReply $session, callable $call): ProviderReply
    {
        return ProviderCall::to(host: self::SANDBOX, headers: ['Authorization' => 'Bearer ' . $session->text('access_token')], call: $call);
    }

    /** @return array<string, string> the values of the delivery as text, a number in the very digits it was sent in; none where it is not a flat list */
    private static function valuesAsWritten(Request $notification): array
    {
        $quoted = preg_replace('/(:\s*)(-?\d+(?:\.\d+)?)(?=\s*[,}])/', '$1"$2"', $notification->getContent());
        $values = json_decode((string) $quoted, true);

        return is_array($values) && array_filter($values, is_string(...)) === $values ? $values : [];
    }
}
