<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\CountsTheUnits;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Storefront\RefundPayout;
use Brick\Math\BigDecimal;
use Closure;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gives money of an attempt back through the account that took it, whatever became of that account since.
 *
 * It is stored before it is asked for, and from then on counted against what is left until the provider refuses it: what waits and what nobody knows is not
 * free to be given again. A refund is sent to the provider once. One whose answer was lost is read where it can be, and otherwise a person who looked at the
 * provider says what became of it; it is never sent a second time.
 */
#[Singleton]
final class GivesMoneyBack
{
    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly OpensAccounts $accounts,
        private readonly RefundPayout $payout,
        private readonly CountsTheUnits $units,
        private readonly TellsOfMoney $tells,
        private readonly SettingsInForce $ways,
    ) {
    }

    /** What may still be given back of it, in its own currency. Nothing of an attempt whose money nobody has proved. */
    public function left(PaymentAttempt $attempt): string
    {
        if (!$attempt->state->isMoneyTaken()) {
            return '0';
        }
        $paymentId = (string) $attempt->payment_request_id;
        $left = WhatAnOrderGaveBack::sentThroughAGateway([$paymentId])->reduce(
            static fn (BigDecimal $left, object $refund): BigDecimal => $left->minus(BigDecimal::of((string) $refund->amount)),
            BigDecimal::of($attempt->amount),
        );
        // What the desk gave back of this payment in another way is not left either, where the shop keeps that account.
        $known = $this->payout->leftToSendOf(paymentId: $paymentId, currency: $attempt->currency);
        $left = $known === null ? $left : BigDecimal::min($left, BigDecimal::of((string) $known));

        return (string) BigDecimal::max($left, 0)->strippedOfTrailingZeros();
    }

    /**
     * @throws DomainException where it cannot be given back this way or is more than what is left
     * @throws AmountNotExact where the provider has no unit for it
     */
    public function ask(RefundAsked $asked): PaymentAttemptRefund
    {
        if (!$asked->attempt->state->isMoneyTaken()) {
            throw new DomainException('only_money_that_was_collected_is_given_back');
        }
        $gateway = $this->connectors->describe($asked->attempt->gateway);
        $connector = $this->connectors->connector($asked->attempt->gateway);
        if ($connector === null || $gateway === null || !$gateway->can(PaymentCapability::REFUND) || $asked->attempt->provider_reference === null) {
            throw new DomainException('this_gateway_gives_money_back_on_its_own_site_only');
        }
        $this->refuseByItsWay(attempt: $asked->attempt, gateway: $gateway);
        if ($this->accounts->ofAttempt(attempt: $asked->attempt->toAttempt()) === null) {
            throw new DomainException('a_payment_needs_keys_this_account_does_not_hold');
        }

        $units = $this->units->of(
            gateway: $asked->attempt->gateway,
            amount: $asked->amount,
            currency: $asked->attempt->currency,
            account: PaymentGatewayAccount::query()->find($asked->attempt->account_id),
        );
        $refund = $this->reserve(asked: $asked, state: RefundState::ASKED, more: ['units' => $units->units], gateway: $gateway);

        return $this->claimToSend(refund: $refund) ? $this->send(refund: $refund, amount: $units) : $refund->refresh();
    }

    /**
     * A person gave it back on the provider's own site, or in another way, and names the paper that shows it.
     *
     * @throws DomainException
     */
    public function byHand(RefundAsked $asked, string $evidence): PaymentAttemptRefund
    {
        self::refuseNoEvidence(evidence: $evidence);

        return $this->reserve(asked: $asked, state: RefundState::BY_HAND, more: ['evidence' => $evidence, 'confirmed_by' => $asked->by, 'heard_at' => now()]);
    }

    /**
     * Writes down what the gateway cannot do for a person to see to: part of a payment whose way goes back whole only, or money of a way that does not go
     * back at all. Nothing is sent, nothing counts as given back, and the whole payment is never given back in its place. {@see settleClaim()} closes it.
     *
     * @throws DomainException
     */
    public function claim(RefundAsked $asked): PaymentAttemptRefund
    {
        return $this->reserve(asked: $asked, state: RefundState::CLAIMED, more: []);
    }

    /** @throws DomainException where it is closed already, names nothing that shows it, or is more than what is left by now */
    public function settleClaim(PaymentAttemptRefund $refund, bool $wasGivenBack, string $evidence, int $by): PaymentAttemptRefund
    {
        self::refuseNoEvidence(evidence: $evidence);

        // Read before the transaction: under REPEATABLE READ the first plain read fixes what it can see, and what stands behind the lock has to be newer.
        $paymentId = PaymentAttempt::query()->whereKey($refund->attempt_id)->value('payment_request_id');

        return DB::transaction(function () use ($refund, $wasGivenBack, $evidence, $by, $paymentId): PaymentAttemptRefund {
            PaymentRequest::query()->whereKey($paymentId)->lockForUpdate()->first();
            $stored = PaymentAttemptRefund::query()->lockForUpdate()->findOrFail($refund->id);
            $attempt = PaymentAttempt::query()->findOrFail($refund->attempt_id);
            $why = match (true) {
                $stored->state !== RefundState::CLAIMED => 'what_became_of_this_refund_is_known',
                $wasGivenBack && BigDecimal::of($stored->amount)->isGreaterThan($this->left(attempt: $attempt)) => 'this_is_more_than_what_is_left_to_give_back',
                default => null,
            };
            if ($why !== null) {
                throw new DomainException($why);
            }
            $stored->update(['state' => $wasGivenBack ? RefundState::BY_HAND : RefundState::REFUSED, 'evidence' => $evidence, 'confirmed_by' => $by, 'heard_at' => now()]);
            $this->tellWhereItWent(refund: $stored);

            return $stored;
        });
    }

    /** Reads at the provider what became of one that waits or that nobody knows. */
    public function read(PaymentAttemptRefund $refund): PaymentAttemptRefund
    {
        $can = $this->connectors->describe($refund->attempt->gateway)?->can(PaymentCapability::READ_REFUND) === true;
        if (!$can || $refund->provider_reference === null || !$this->isOpen(refund: $refund)) {
            return $refund;
        }

        return $this->heard(refund: $refund, answer: $this->answerOf(
            refund: $refund,
            question: static fn ($connector, $account, $attempt): RefundAnswer => $connector->readRefund(account: $account, attempt: $attempt, refundReference: $refund->provider_reference),
        ));
    }

    /**
     * A person looked at the provider and says what became of one whose answer was lost.
     *
     * @throws DomainException where it is known already, or nothing is named that shows it
     */
    public function say(PaymentAttemptRefund $refund, bool $wasGivenBack, string $evidence, int $by): PaymentAttemptRefund
    {
        self::refuseNoEvidence(evidence: $evidence);

        return DB::transaction(function () use ($refund, $wasGivenBack, $evidence, $by): PaymentAttemptRefund {
            $stored = PaymentAttemptRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($stored->state !== RefundState::UNKNOWN) {
                throw new DomainException('what_became_of_this_refund_is_known');
            }
            $stored->update(['state' => $wasGivenBack ? RefundState::GIVEN_BACK : RefundState::REFUSED, 'evidence' => $evidence, 'confirmed_by' => $by, 'heard_at' => now()]);
            $this->tellWhereItWent(refund: $stored);

            return $stored;
        });
    }

    /** @throws DomainException where the way it was paid with does not go back through the gateway, or the shop switched that off */
    private function refuseByItsWay(PaymentAttempt $attempt, GatewayDescription $gateway): void
    {
        $way = $attempt->chosenWay();
        if ($gateway->isAmong(way: $way, ways: $gateway->givesNothingBack)) {
            throw new DomainException('money_paid_this_way_does_not_go_back_through_the_gateway');
        }
        if ($way !== null && !$this->ways->ofAttempt(attempt: $attempt)->givesBack(way: $way)) {
            throw new DomainException('giving_back_is_switched_off_for_this_way_to_pay');
        }
    }

    private function goesBackInParts(PaymentAttempt $attempt, GatewayDescription $gateway): bool
    {
        return $gateway->can(PaymentCapability::PARTIAL_REFUND) && !$gateway->isAmong(way: $attempt->chosenWay(), ways: $gateway->givesBackWhole);
    }

    /** @param array<string, mixed> $more */
    private function reserve(RefundAsked $asked, RefundState $state, array $more, ?GatewayDescription $gateway = null): PaymentAttemptRefund
    {
        return DB::transaction(function () use ($asked, $state, $more, $gateway): PaymentAttemptRefund {
            $asked->isStillDue?->__invoke();
            // The payment is the lock of everything that gives its money back, whichever door it goes through.
            PaymentRequest::query()->whereKey($asked->attempt->payment_request_id)->lockForUpdate()->first();
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($asked->attempt->id);
            $same = PaymentAttemptRefund::query()->where(['attempt_id' => $attempt->id, 'asked_as' => $asked->askedAs])->lockForUpdate()->first();
            $amount = BigDecimal::of($asked->amount);
            if ($same !== null) {
                return $amount->isEqualTo($same->amount) ? $same : throw new DomainException('this_refund_was_asked_for_with_another_amount');
            }
            $left = BigDecimal::of($this->left(attempt: $attempt));
            $why = match (true) {
                !$attempt->state->isMoneyTaken() => 'only_money_that_was_collected_is_given_back',
                !$amount->isPositive() => 'write_an_amount_above_zero',
                $amount->isGreaterThan($left) => 'this_is_more_than_what_is_left_to_give_back',
                $gateway !== null && !$this->goesBackInParts(attempt: $attempt, gateway: $gateway) && !$amount->isEqualTo($attempt->amount) => 'this_gateway_gives_back_the_whole_payment_only',
                default => null,
            };
            if ($why !== null) {
                throw new DomainException($why);
            }

            $refund = PaymentAttemptRefund::query()->create([
                'attempt_id' => $attempt->id, 'asked_as' => $asked->askedAs, 'amount' => (string) $amount->strippedOfTrailingZeros(), 'currency' => $attempt->currency,
                'state' => $state, 'order_id' => $asked->orderId ?? $attempt->order_id, 'refund_request_id' => $asked->refundRequestId,
                'reason' => $asked->reason, 'asked_by' => $asked->by, ...$more,
            ]);
            $this->tellWhereItWent(refund: $refund);

            return $refund;
        });
    }

    /** One of two who ask at one moment sends it. From here on it may have arrived, so until an answer is written it counts as not known. */
    private function claimToSend(PaymentAttemptRefund $refund): bool
    {
        return PaymentAttemptRefund::query()->whereKey($refund->id)->where('state', RefundState::ASKED)->update(['state' => RefundState::UNKNOWN]) === 1;
    }

    private function send(PaymentAttemptRefund $refund, ExactAmount $amount): PaymentAttemptRefund
    {
        return $this->heard(refund: $refund, answer: $this->answerOf(
            refund: $refund,
            // What a person wrote stays here: it may name the customer.
            question: static fn ($connector, $account, $attempt): RefundAnswer => $connector->refund(
                account: $account,
                attempt: $attempt,
                amount: $amount,
                idempotencyKey: (string) $refund->id,
            ),
        ));
    }

    private function answerOf(PaymentAttemptRefund $refund, Closure $question): RefundAnswer
    {
        $attempt = PaymentAttempt::query()->findOrFail($refund->attempt_id);
        try {
            return $question(
                $this->connectors->connector($attempt->gateway),
                $this->accounts->ofAttempt(attempt: $attempt->toAttempt()) ?? throw new DomainException('a_payment_needs_keys_this_account_does_not_hold'),
                $attempt->toAttempt(),
            );
        } catch (Throwable $failure) {
            Log::warning('payments.provider_did_not_answer', ['attempt' => $attempt->id, 'gateway' => $attempt->gateway, 'asked' => 'refund', 'failure' => $failure::class]);

            return new RefundAnswer(state: RefundState::UNKNOWN, said: class_basename($failure));
        }
    }

    /** What is known is not unlearnt by a later answer that says less, and an answer of another amount or currency is no answer to this one. */
    public function heard(PaymentAttemptRefund $refund, RefundAnswer $answer): PaymentAttemptRefund
    {
        return DB::transaction(function () use ($refund, $answer): PaymentAttemptRefund {
            $stored = PaymentAttemptRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if (!$this->isOpen(refund: $stored)) {
                return $stored;
            }
            $isOfThisOne = ($answer->units === null || $answer->units === $stored->units) && ($answer->currency === null || strtoupper($answer->currency) === $stored->currency);
            $isNews = $isOfThisOne && !($stored->state === RefundState::WAITING && $answer->state === RefundState::UNKNOWN);
            $stored->update([
                'state' => $isNews ? $answer->state : ($isOfThisOne ? $stored->state : RefundState::UNKNOWN),
                'provider_reference' => $stored->provider_reference ?? $answer->reference,
                'said' => $isOfThisOne ? ($answer->said ?? $stored->said) : 'another_amount_or_currency',
                'heard_at' => now(),
            ]);
            $this->tellWhereItWent(refund: $stored);

            return $stored;
        });
    }

    private function tellWhereItWent(PaymentAttemptRefund $refund): void
    {
        if (in_array($refund->state, [RefundState::GIVEN_BACK, RefundState::BY_HAND], true)) {
            $this->tells->givenBack(refund: $refund);
        }
    }

    private function isOpen(PaymentAttemptRefund $refund): bool
    {
        return in_array($refund->state, [RefundState::ASKED, RefundState::WAITING, RefundState::UNKNOWN], true);
    }

    private static function refuseNoEvidence(string $evidence): void
    {
        if (trim($evidence) === '') {
            throw new DomainException('name_what_shows_that_the_money_went_back');
        }
    }
}
