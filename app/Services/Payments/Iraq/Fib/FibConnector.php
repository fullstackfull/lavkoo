<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Fawry\KnowsTheHold;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * First Iraqi Bank, by its guide and its own packages for shops as they stood on 2027-01-01 (docs/payments/iraq-fastpay-fib.md says what each choice rests on
 * and what only the contract answers). The customer pays in the bank's app: by a QR or a code on another screen, by a link on the phone itself.
 *
 * Money is what the bank says of the payment when it is asked. Its notification is not signed, so it says only when to ask.
 */
final class FibConnector implements PaymentConnector, EndsWhatWaits
{
    public const KEY = 'fib';

    public const CURRENCY = 'IQD';

    /** The guide writes "500.00" and the status 500, and no fraction anywhere. One would have to be agreed on, so none is sent. */
    public const PLACES = 0;

    public function __construct(
        private readonly FibClient $fib,
        private readonly ReadsAFibPayment $payments,
        private readonly GivesBackThroughFib $refunds,
        private readonly KnowsTheHold $holds,
    ) {
    }

    /** It has no way to look a payment up by our reference, so one whose number was lost with the answer is for a person. */
    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'fib',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PROVIDER_APP],
            fields: FibAccount::fields(),
            currencies: [self::CURRENCY => ['places' => self::PLACES, 'step' => 1]],
            referenceScope: 'gateway',
            documentation: 'https://fib.iq/integrations/web-payments/',
            limit: 'fib_limits_in_words',
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        // Pressed twice, or tried again after an answer was lost: what was made is asked about and nothing is made beside it.
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }
        $secondsLeft = $this->secondsLeft(attempt: $attempt);
        $refusal = self::gapBetween(account: $account, attempt: $attempt) ?? match (true) {
            $attempt->route->way !== null && $attempt->route->way->kind !== PaymentMethodKind::PROVIDER_APP => 'way_is_not_carried',
            $attempt->paysFrom !== null => 'no_request_is_sent_to_a_customer',
            $secondsLeft !== null && $secondsLeft < 1 => 'goods_are_no_longer_held',
            default => null,
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }
        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }
        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }

        $refundableFor = FibAccount::refundableFor(account: $account);
        $reply = $this->fib->create(account: $account, payment: array_filter([
            'monetaryValue' => ['amount' => $amount->units . '.00', 'currency' => $amount->currency],
            'statusCallbackUrl' => $notifyAt,
            // The customer reads it in the app. What was bought is not the bank's to know.
            'description' => $attempt->id,
            'redirectUri' => $returnTo,
            'expiresIn' => $secondsLeft === null ? null : "PT{$secondsLeft}S",
            'refundableFor' => $refundableFor,
        ]));

        return $reply === null ? self::notSent('token_not_given') : $this->madeBy(reply: $reply, account: $account, attempt: $attempt, refundableFor: $refundableFor);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null ? $this->payments->read(account: $account, attempt: $attempt) : new ProviderAnswer(state: PaymentState::UNKNOWN, said: $gap);
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /** Asks the bank to cancel a payment nobody made yet, and answers what it says of it afterwards; WAITING means it can still be paid. */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $now = $this->read(account: $account, attempt: $attempt);
        if ($now->state !== PaymentState::WAITING || $attempt->providerReference === null) {
            return $now;
        }
        $this->fib->cancel(account: $account, paymentId: $attempt->providerReference);

        return $this->read(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->give(account: $account, attempt: $attempt, amount: $amount)
            : new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $gap);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->read(account: $account, paymentId: $refundReference)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $gap);
    }

    /**
     * FIB publishes no signature. What stands for one is the address, whose unguessable word goes to the bank alone, and that nothing of the delivery is
     * believed: it names a payment of this account, and the bank is then asked about it.
     */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $told = ProviderReply::holding(fields: self::toldBy(notification: $notification));

        return FibAccount::gapIn(account: $account) === null && $told->text('id') !== '' && $told->text('status') !== '';
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $paymentId = ProviderReply::holding(fields: self::toldBy(notification: $notification))->text('id');

        return $paymentId === '' ? null : new Notice(event: 'payment', eventId: null, providerReference: $paymentId, ourReference: null);
    }

    /** Asks to be let in, which makes nothing. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = FibAccount::gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'fib_check_' . $gap);
        }
        $reply = $this->fib->token(account: $account);

        return match (true) {
            $reply->isGood() && $reply->text('access_token') !== '' => new ConnectionCheck(asked: true, passed: true, words: 'fib_check_passed_the_first_payment_proves_the_rest', externalMerchant: FibAccount::clientOf(account: $account)),
            in_array($reply->status, [400, 401, 403], true) => new ConnectionCheck(asked: true, passed: false, words: 'fib_check_keys_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'fib_check_no_answer'),
        };
    }

    private function madeBy(ProviderReply $reply, AccountInUse $account, Attempt $attempt, string $refundableFor): ProviderAnswer
    {
        $paymentId = $reply->text('paymentId');
        if (!$reply->isGood() || $paymentId === '') {
            return new ProviderAnswer(state: $reply->isTurnedDown() ? PaymentState::FAILED : PaymentState::UNKNOWN, said: $reply->said('create'));
        }
        $shown = FibShown::in(made: $reply);
        $made = new ProviderAnswer(
            state: PaymentState::WAITING,
            reference: $paymentId,
            said: $shown === null ? 'made_and_cannot_be_shown' : 'made',
            keep: array_filter([GivesBackThroughFib::KEPT => $refundableFor]),
            shown: $shown,
        );
        if ($shown !== null) {
            return $made;
        }

        // Nobody can pay it, so it is ended rather than left open.
        $ended = $this->end(account: $account, attempt: new Attempt(...[...get_object_vars($attempt), 'providerReference' => $paymentId]));

        return $ended->state === PaymentState::UNKNOWN ? $made : $ended->keeping($made->keep);
    }

    /** As long as the goods are held for this payment, null where nothing is: the bank then sets the end itself. */
    private function secondsLeft(Attempt $attempt): ?int
    {
        $until = $this->holds->until(attempt: $attempt);

        return $until === null ? null : $until->getTimestamp() - CarbonImmutable::now()->getTimestamp();
    }

    private static function gapBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? FibAccount::gapIn(account: $account);
    }

    /** @return array<array-key, mixed> */
    private static function toldBy(Request $notification): array
    {
        $json = json_decode($notification->getContent(), true);

        return is_array($json) ? $json : [];
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }
}
