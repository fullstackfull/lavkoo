<?php

namespace App\Services\Payments\Kashier;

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
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;

/**
 * Kashier, by its documentation as it stood on 2027-01-01 (docs/payments/kashier.md says what each choice rests on and what only a contract answers).
 *
 * Cards, Apple Pay, instalments of a bank and lenders are paid on its page; InstaPay, a request to a wallet and a Basata code are asked for by the server.
 * Whatever a notification or a browser says, the state is read from the order Kashier keeps under our reference.
 */
final class KashierConnector implements PaymentConnector, EndsWhatWaits
{
    public const KEY = 'kashier';

    private const EVENTS = ['pay', 'authorize', 'capture', 'refund', 'partial_refund', 'void', 'reject', 'reversal'];

    private const REFUNDS = ['refund', 'partial_refund'];

    /** Looked for by the check alone. No payment has such a reference. */
    private const NOBODYS_REFERENCE = 'connection-check';

    public function __construct(
        private readonly KashierClient $kashier,
        private readonly ReadsAKashierPayment $payments,
        private readonly OpensAKashierPage $pages,
        private readonly AsksWithoutAPage $requests,
        private readonly GivesBackThroughKashier $refunds,
    ) {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'kashier',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [
                PaymentMethodKind::HOSTED_PAGE,
                PaymentMethodKind::CARD,
                PaymentMethodKind::APPLE_PAY,
                PaymentMethodKind::INSTAPAY,
                PaymentMethodKind::MOBILE_WALLET,
                PaymentMethodKind::PAY_CODE,
                PaymentMethodKind::BANK_INSTALMENTS,
                PaymentMethodKind::PAY_LATER,
            ],
            fields: KashierAccount::fields(),
            currencies: array_fill_keys(KashierMoney::CURRENCIES, ['places' => KashierMoney::PLACES, 'step' => 1]),
            referenceScope: 'merchant',
            documentation: 'https://developers.kashier.io',
            limit: 'kashier_limits_in_words',
            tellsOurReference: true,
            pageOpens: [PaymentMethodKind::CARD->value, PaymentMethodKind::APPLE_PAY->value],
            givesBackWhole: [
                PaymentMethodKind::INSTAPAY->value,
                PaymentMethodKind::MOBILE_WALLET->value,
                PaymentMethodKind::PAY_CODE->value,
                PaymentMethodKind::BANK_INSTALMENTS->value,
                PaymentMethodKind::PAY_LATER->value,
            ],
            givesNothingBack: [ChosenWay::nameOf(kind: PaymentMethodKind::PAY_LATER->value, programme: 'aman')],
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return KashierMoney::of(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        // Pressed twice, or tried again after an answer was lost: what was made is looked for and nothing is made beside it.
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $gap = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? KashierAccount::gapIn(account: $account);

        if ($gap !== null) {
            return self::notSent($gap);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }

        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }

        $way = KashierWay::of(way: $attempt->route->way, account: $account, currency: $amount->currency, namesAWallet: $attempt->paysFrom !== null);

        if (is_string($way)) {
            return self::notSent($way);
        }

        if ($way->flow === KashierFlow::PAGE) {
            return $this->pages->open(account: $account, attempt: $attempt, amount: $amount, way: $way, returnTo: $returnTo, notifyAt: $notifyAt);
        }

        $made = $this->requests->ask(account: $account, attempt: $attempt, amount: $amount, flow: $way->flow, returnTo: $returnTo, notifyAt: $notifyAt);

        return $made->state === PaymentState::WAITING && $made->shown === null ? $this->endedUnseen(account: $account, attempt: $attempt, made: $made) : $made;
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $gap = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? KashierAccount::gapIn(account: $account);

        return $gap === null ? $this->payments->read(account: $account, attempt: $attempt) : new ProviderAnswer(state: PaymentState::UNKNOWN, said: $gap);
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /**
     * Asks Kashier to end a collection nobody paid yet, and answers what the order says afterwards; WAITING means it is still open. Only InstaPay has a
     * documented way for it. Its shared operation takes the order in the address, and the name is the one on the page of InstaPay.
     */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $now = $this->read(account: $account, attempt: $attempt);

        if ($now->state !== PaymentState::WAITING || $now->reference === null || ReadsAKashierPayment::flowOf(attempt: $attempt) !== KashierFlow::INSTAPAY) {
            return $now;
        }

        $this->kashier->changeOrder(account: $account, orderId: $now->reference, operation: ['apiOperation' => 'CANCEL']);

        return $this->read(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $gap = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? KashierAccount::gapIn(account: $account);

        return $gap === null
            ? $this->refunds->give(account: $account, attempt: $attempt, amount: $amount, reason: $reason)
            : new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $gap);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $gap = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? KashierAccount::gapIn(account: $account);

        return $gap === null
            ? $this->refunds->read(account: $account, attempt: $attempt, refundReference: $refundReference)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $gap);
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return KashierSignature::holds(
            data: self::dataIn(notification: $notification),
            signature: $notification->headers->get('x-kashier-signature'),
            paymentKey: $account->secret(KashierAccount::PAYMENT_KEY),
        );
    }

    /** Names our reference and not the order of Kashier: one payment may have an order for each try, and the one of a declined try is not its name. */
    public function noticeOf(Request $notification): ?Notice
    {
        $event = json_decode($notification->getContent(), true)['event'] ?? null;
        $data = ProviderReply::holding(fields: self::dataIn(notification: $notification));
        $ours = $data->text('merchantOrderId');

        return in_array($event, self::EVENTS, true) && $ours !== '' ? new Notice(
            event: $event,
            eventId: hash('sha256', implode('|', [$event, $data->text('transactionId'), $data->text('status')])),
            providerReference: null,
            ourReference: $ours,
            refundReference: in_array($event, self::REFUNDS, true) ? $data->text('transactionId') ?: null : null,
        ) : null;
    }

    /** Lists the orders of a reference nobody has, which makes nothing. That proves the secret key; the number of the merchant and the other key are proved by the first payment. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = KashierAccount::gapIn(account: $account);

        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'kashier_check_' . $gap);
        }

        $reply = $this->kashier->orders(account: $account, search: self::NOBODYS_REFERENCE);

        return match (true) {
            $reply->isGood() && is_array($reply->field('data')) => new ConnectionCheck(asked: true, passed: true, words: 'kashier_check_passed_the_first_payment_proves_the_rest'),
            in_array($reply->status, [401, 403], true) => new ConnectionCheck(asked: true, passed: false, words: 'kashier_check_key_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'kashier_check_no_answer'),
        };
    }

    /** It was made and the answer does not carry what to show, so nobody can pay it: it is ended rather than left open. */
    private function endedUnseen(AccountInUse $account, Attempt $attempt, ProviderAnswer $made): ProviderAnswer
    {
        $known = new Attempt(...[...get_object_vars($attempt), 'providerReference' => $made->reference, 'kept' => [...$attempt->kept, ...$made->keep]]);
        $ended = $this->end(account: $account, attempt: $known);

        return $ended->state === PaymentState::UNKNOWN ? $made : $ended->keeping($made->keep);
    }

    /** @return array<string, mixed> */
    private static function dataIn(Request $notification): array
    {
        $sent = json_decode($notification->getContent(), true);

        return is_array($sent) && is_array($sent['data'] ?? null) ? $sent['data'] : [];
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }
}
