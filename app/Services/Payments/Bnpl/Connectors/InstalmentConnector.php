<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use App\Services\Payments\Bnpl\BnplStoredPayment;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;

/**
 * A provider of instalments that takes the whole amount for the shop when the customer agrees: there is no promise to keep in a ledger, so the engine alone
 * keeps the payment and its refunds. What the customer pays the provider afterwards is between those two and is written nowhere here.
 *
 * Only an order is paid this way: a wallet filled on credit would be a loan with nothing bought.
 */
abstract class InstalmentConnector implements EndsWhatWaits, PaymentConnector
{
    use CountsInTheCoinOfItsCurrency;

    public function __construct(private readonly BnplPurchaseReader $purchases)
    {
    }

    /** What is missing on this account or cannot be done with it, in one word. Null where nothing is. */
    abstract protected function gapIn(AccountInUse $account): ?string;

    abstract protected function send(AccountInUse $account, Attempt $attempt, ExactAmount $amount, BnplPurchase $purchase, string $returnTo, string $notifyAt): ProviderAnswer;

    /** Asked only about a payment of this very account. */
    abstract protected function ask(AccountInUse $account, Attempt $attempt): ProviderAnswer;

    /** Asks it to end a purchase nobody made yet. True only where it says itself that this very one is ended. */
    abstract protected function endsIt(AccountInUse $account, Attempt $attempt): bool;

    /** What its server answers to these keys, asked for something that changes nothing. */
    abstract protected function knowsTheKeysOf(AccountInUse $account): ProviderReply;

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        if ($attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $payment = PaymentRequest::query()->find($attempt->paymentRequestId);
        $refusal = $payment === null || $payment->attribute !== BnplMode::PAYS_FOR
            ? 'only_an_order_is_paid_later'
            : TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);
        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }

        $purchase = $this->purchases->of(payment: $payment, asked: new BnplStoredPayment($payment));

        return $purchase instanceof BnplPurchase
            ? $this->send(account: $account, attempt: $attempt, amount: $amount, purchase: $purchase, returnTo: $returnTo, notifyAt: $notifyAt)
            : self::notSent($purchase);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $difference = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);

        return $difference === null
            ? $this->ask(account: $account, attempt: $attempt)
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $difference);
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /** Anything else than its own word that it ended is no end: then it is asked how the purchase stands, which may be paid by now. */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $mayBeAsked = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) === null && $this->gapIn(account: $account) === null;

        return $mayBeAsked && $this->endsIt(account: $account, attempt: $attempt)
            ? new ProviderAnswer(state: PaymentState::CANCELLED, reference: $attempt->providerReference, said: 'ended_before_payment')
            : $this->read(account: $account, attempt: $attempt);
    }

    /** None of these providers documents a question about one refund. */
    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'a_refund_cannot_be_asked_about');
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'paying_later_check_' . $gap);
        }
        $reply = $this->knowsTheKeysOf(account: $account);

        return match (true) {
            $reply->isGood() => new ConnectionCheck(asked: true, passed: true, words: 'paying_later_check_passed_the_merchant_is_proven_by_the_first_payment'),
            $reply->isTurnedDown() => new ConnectionCheck(asked: true, passed: false, words: 'paying_later_check_keys_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'paying_later_check_no_answer'),
        };
    }

    /** What a provider says an amount is, in the smallest coin. Null where it cannot be read exactly, which settles nothing. */
    protected function unitsOf(?string $amount, ?string $currency): ?int
    {
        if (!is_numeric($amount) || $currency === null) {
            return null;
        }
        try {
            return $this->amount(amount: $amount, currency: $currency)->units;
        } catch (AmountNotExact) {
            return null;
        }
    }

    /** @param list<string> $names */
    protected static function areFilled(AccountInUse $account, array $names): bool
    {
        return array_filter($names, static fn (string $name): bool => blank($account->secret($name))) === [];
    }

    protected static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }

    /** A start that was not answered well: refused, or nobody knows, and then nothing is sent a second time. */
    protected static function notStarted(ProviderReply $reply): ProviderAnswer
    {
        return new ProviderAnswer(state: $reply->isTurnedDown() ? PaymentState::FAILED : PaymentState::UNKNOWN, said: $reply->said());
    }

    /** The page of the provider, which is a safe address or none. */
    protected static function page(?string $address): ?string
    {
        return $address !== null && str_starts_with($address, 'https://') ? $address : null;
    }
}
