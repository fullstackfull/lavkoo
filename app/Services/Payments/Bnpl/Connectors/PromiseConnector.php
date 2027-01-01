<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use App\Services\Payments\Bnpl\BnplStoredPayment;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\TheSameAccount;
use App\Services\Storefront\StorefrontCountry;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;

/**
 * A provider that promises first and is asked for the money when the goods go out: the engine's words on one side, and on the other the adapter that
 * already speaks to the provider ({@see BnplProvider}). Nothing of the provider is written here a second time.
 *
 * **A promise is told as `AUTHORISED`, however much of it was taken.** It settles nothing in the engine. {@see PromisesOfTheEngine} hears it, releases the
 * order on it and keeps what is taken, given up and given back in the ledger of promises, which is the one that says when the money is whole. For the same
 * reason nothing is given back through here: a refund written in two places would be counted twice.
 */
abstract class PromiseConnector implements PaymentConnector
{
    /** @var list<int> the statuses by which the provider's server shows that it knows these keys */
    protected const ANSWERS_TO_ITS_OWN = [200];

    public function __construct(private readonly BnplMode $mode, private readonly BnplPurchaseReader $purchases)
    {
    }

    /** The adapter that speaks through this account. Throws where the account cannot be used. */
    abstract protected function adapterOf(AccountInUse $account): BnplProvider;

    /** What is missing on this account or contradicts what it says it is, in one word. Null where nothing does. */
    abstract protected function gapIn(AccountInUse $account): ?string;

    /** Why an order of this country in this currency is not one the provider documents. Null where it is. */
    abstract protected function whyNotOf(AccountInUse $account, string $orderCountry, string $currency): ?string;

    /** What the provider's server answers to the keys of this account, asked for something that changes nothing. */
    abstract protected function statusForTheKeysOf(AccountInUse $account): ?int;

    /** With the switch off nothing may be started, and the engine offers no gateway that cannot start. */
    protected function isOpen(): bool
    {
        return $this->mode->isOn();
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        $takes = $this->describe()->currencies[strtoupper($currency)] ?? throw new AmountNotExact(amount: $amount, currency: $currency);

        return ExactAmount::of(amount: $amount, currency: $currency, places: $takes['places'], step: $takes['step']);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        if ($attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $payment = PaymentRequest::query()->find($attempt->paymentRequestId);
        $refusal = match (true) {
            !$this->mode->isOn() => 'paying_later_is_off',
            $payment === null || $payment->attribute !== BnplMode::PAYS_FOR => 'only_an_order_is_paid_later',
            default => TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account),
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        $route = $attempt->route;
        try {
            $exact = $this->amount(amount: $route->amount, currency: $route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }

        $purchase = $this->purchases->of(payment: $payment, asked: new BnplStoredPayment($payment));
        if (!$purchase instanceof BnplPurchase) {
            return self::notSent($purchase);
        }

        $country = $purchase->deliveryAddress?->country ?? StorefrontCountry::of($route->market);
        $whyNot = $this->whyNotOf(account: $account, orderCountry: $country, currency: $route->currency);
        if ($whyNot !== null) {
            return self::notSent($whyNot);
        }

        $outcome = $this->adapterOf(account: $account)->start(
            intent: new BnplPaymentIntent(
                paymentRequestId: $attempt->paymentRequestId,
                storefrontCountry: StorefrontCountry::of($route->market),
                amount: (string) BigDecimal::of($exact->amount)->toScale($this->describe()->currencies[$exact->currency]['places']),
                currency: $exact->currency,
                returnUrl: $returnTo,
                purchase: $purchase,
                isMadeInTheApp: in_array($route->channel, [PaymentChannel::ANDROID->value, PaymentChannel::IOS->value], true),
                orderCountry: $country,
                notifyAt: $notifyAt,
            ),
            externalIdentifier: $attempt->id,
        );

        return $this->told(outcome: $outcome, attempt: $attempt, page: str_starts_with((string) $outcome->redirectUrl, 'https://') ? $outcome->redirectUrl : null, isAStart: true);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $difference = TheSameAccount::differenceBetween(account: $account, attempt: $attempt);

        return match (true) {
            $difference !== null => new ProviderAnswer(state: PaymentState::UNKNOWN, said: $difference),
            $attempt->providerReference === null => $this->find(account: $account, attempt: $attempt),
            default => $this->told(outcome: $this->adapterOf(account: $account)->read($attempt->providerReference), attempt: $attempt),
        };
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $difference = TheSameAccount::differenceBetween(account: $account, attempt: $attempt);

        return $difference !== null
            ? new ProviderAnswer(state: PaymentState::UNKNOWN, said: $difference)
            : $this->told(outcome: $this->adapterOf(account: $account)->find($attempt->id), attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::REFUSED, said: 'given_back_at_the_order');
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'given_back_at_the_order');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return $this->gapIn(account: $account) === null && $this->adapterOf(account: $account)->vouchesFor($notification);
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'paying_later_check_' . $gap);
        }

        $status = $this->statusForTheKeysOf(account: $account);

        return match (true) {
            $status === null || $status >= 500 || $status === 429 => new ConnectionCheck(asked: true, passed: false, words: 'paying_later_check_no_answer'),
            in_array($status, static::ANSWERS_TO_ITS_OWN, true) => new ConnectionCheck(asked: true, passed: true, words: 'paying_later_check_passed_the_merchant_is_proven_by_the_first_payment'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'paying_later_check_keys_refused'),
        };
    }

    private function told(BnplProviderOutcome $outcome, Attempt $attempt, ?string $page = null, bool $isAStart = false): ProviderAnswer
    {
        $state = match ($outcome->status) {
            AttemptStatus::Created, AttemptStatus::Pending, AttemptStatus::Redirected => $isAStart && $page === null ? PaymentState::UNKNOWN : PaymentState::WAITING,
            AttemptStatus::Authorised, AttemptStatus::PartlyCaptured, AttemptStatus::Captured => PaymentState::AUTHORISED,
            AttemptStatus::Mismatch => PaymentState::IN_REVIEW,
            AttemptStatus::Cancelled => PaymentState::CANCELLED,
            AttemptStatus::Expired => PaymentState::EXPIRED,
            AttemptStatus::Failed => PaymentState::FAILED,
        };
        $currency = $outcome->currency ?? $attempt->route->currency;

        try {
            $units = $outcome->amount === null ? null : $this->amount(amount: $outcome->amount, currency: $currency)->units;
        } catch (AmountNotExact) {
            $units = null;
            $state = $state === PaymentState::AUTHORISED ? PaymentState::IN_REVIEW : $state;
        }

        return new ProviderAnswer(
            state: $state,
            reference: $outcome->providerReference,
            units: $units,
            currency: $outcome->currency === null ? null : strtoupper($outcome->currency),
            redirectTo: $page,
            said: $outcome->storableErrorCode(),
        );
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }
}
