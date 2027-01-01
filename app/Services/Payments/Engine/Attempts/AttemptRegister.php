<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Models\PaymentAttemptEvent;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\FindsAttempts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Contracts\SettlementProfiles;
use App\Services\Payments\Engine\CountsTheUnits;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\PaysFrom;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\GatewayStops;
use App\Services\Payments\Engine\Routing\WhatAnAccountOpens;
use App\Services\Payments\NumberOfASettledPayment;
use App\Services\Payments\PaymentFollowUps;
use App\Services\Payments\SettlesAConfirmedPayment;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Stores every attempt before its provider is called and is the only place its state changes (docs/payments/PROGRAM.md, rules 5 to 8).
 *
 * What a provider says is compared with the route the attempt was frozen with, and with nothing the settings say today. What agrees settles once; what
 * does not waits for a person, and the money it speaks of is on the list of payments to look at.
 */
final class AttemptRegister implements FindsAttempts, PaymentAttempts
{
    private const DEADLOCKS_TRIED_AGAIN = 5;

    /** Kept with an attempt as it is written: what the contract says later changes no payment that was begun. */
    private const MEANS_ITS_CURRENCY = 'an_answer_without_a_currency_means_this_one';

    /** States an answer may still move away from without anybody looking. */
    private const OPEN = [PaymentState::CREATED, PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN, PaymentState::AUTHORISED];

    /** Until the provider says more, nobody pays a second time: the first may have taken the money. */
    private const NOBODY_PAYS_AGAIN = [PaymentState::SENT, PaymentState::UNKNOWN, PaymentState::AUTHORISED, PaymentState::IN_REVIEW, PaymentState::COLLECTED];

    public function __construct(
        private readonly RoutesPayments $routes,
        private readonly PaymentConnectors $connectors,
        private readonly MerchantAccounts $accounts,
        private readonly WhatIsPaidFor $paidFor,
        private readonly SettlesAConfirmedPayment $settlement,
        private readonly CollectedMoney $collected,
        private readonly CarriesOutAPayment $carriesOut,
        private readonly PaymentFollowUps $followUps,
        private readonly EngineTables $tables,
        private readonly GatewayStops $stops,
        private readonly CountsTheUnits $units,
        private readonly TellsOfMoney $tells,
        private readonly WhatAnAccountOpens $accountOpens,
        private readonly KeepsTheGoodsForACode $goods,
    ) {
    }

    /**
     * @throws PaymentWayNotOfferedException where it is not offered now, whatever a page showed a minute ago
     * @throws PaymentIsStillDecidedException where another payment for the same thing was taken or may have been
     */
    public function open(PaymentContext $context, string $gateway, string $paymentRequestId): Attempt
    {
        if (!$context->isEnoughToStart()) {
            throw new PaymentWayNotOfferedException(gateway: $gateway, reason: $context->company === null ? ExclusionReason::NO_SELLING_COMPANY : null);
        }

        return DB::transaction(function () use ($context, $gateway, $paymentRequestId): Attempt {
            // The payment is held, so that a start sent twice opens one attempt.
            $payment = PaymentRequest::query()->whereKey($paymentRequestId)->lockForUpdate()->firstOrFail();
            $known = PaymentAttempt::query()->where('payment_request_id', $payment->id)->first();
            if ($known !== null) {
                return $known->toAttempt();
            }
            $this->refuseAnotherFigure(payment: $payment, context: $context);
            $subject = $this->paidFor->subjectOf(payment: $payment);
            $this->refuseASecondPayment(subject: $subject);
            $offer = $this->offerNow(context: $context, gateway: $gateway, decision: $decision = $this->routes->decide($context->forGateway($gateway)));

            return $this->store(payment: $payment, context: $context, offer: $offer, version: $decision->version, subject: $subject)->toAttempt();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    public function ofPayment(string $paymentRequestId): ?Attempt
    {
        return $this->tables->has('payment_attempts')
            ? PaymentAttempt::query()->where('payment_request_id', $paymentRequestId)->first()?->toAttempt()
            : null;
    }

    public function ofId(string $id): ?Attempt
    {
        return $this->tables->has('payment_attempts') ? PaymentAttempt::query()->find($id)?->toAttempt() : null;
    }

    public function ofReference(string $gateway, string $environment, ?string $externalMerchant, string $reference): ?Attempt
    {
        if (!$this->tables->has('payment_attempts') || $reference === '') {
            return null;
        }

        $found = PaymentAttempt::query()
            ->where(['gateway' => $gateway, 'environment' => $environment, 'provider_reference' => $reference])
            ->when($externalMerchant !== null, static fn ($attempts) => $attempts->where('external_merchant', $externalMerchant))
            ->limit(2)->get();
        if ($found->count() > 1) {
            Log::warning('payments.a_reference_names_two_payments', ['gateway' => $gateway, 'environment' => $environment, 'attempts' => $found->pluck('id')->all()]);
        }

        return $found->count() === 1 ? $found->first()->toAttempt() : null;
    }

    public function ofOrder(int $orderId): array
    {
        if (!$this->tables->has('payment_attempts')) {
            return [];
        }
        $group = DB::table('orders')->where('id', $orderId)->value('order_group_id');
        $direct = PaymentAttempt::query()->where('order_id', $orderId)
            ->when($group !== null && $group !== '', static fn ($attempts) => $attempts->orWhere('order_group_id', $group))
            ->get();
        $subjects = $direct->pluck('subject')->filter()->unique()->values()->all();

        return PaymentAttempt::query()->whereIn('id', $direct->pluck('id'))->when($subjects !== [], static fn ($attempts) => $attempts->orWhereIn('subject', $subjects))
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (PaymentAttempt $attempt): Attempt => $attempt->toAttempt())->all();
    }

    public function hear(Attempt $attempt, ProviderAnswer $answer): Attempt
    {
        return $this->heard(attemptId: $attempt->id, answer: $answer, kind: 'answer');
    }

    /** @param string $kind where the news came from: the start, a reading, a notification, the customer who came back */
    public function heard(string $attemptId, ProviderAnswer $answer, string $kind): Attempt
    {
        try {
            $this->write(attemptId: $attemptId, answer: $answer, kind: $kind);
        } catch (UniqueConstraintViolationException) {
            // Another attempt was given this reference at the same moment. Read again, it is seen and this one waits for a person.
            $this->write(attemptId: $attemptId, answer: $answer, kind: $kind);
        }
        $this->carriesOut->whatWaits(attemptId: $attemptId);
        $attempt = PaymentAttempt::query()->findOrFail($attemptId);
        $this->goods->letGoWhenOver(attempt: $attempt);

        return $attempt->toAttempt();
    }

    /**
     * Marks it sent, once: whoever gets a yes calls the provider, and nobody else does. Two pages opened for one thing wait for each other here, and the
     * second is not sent while the first may take the money. Nor is one whose goods were let go of, or whose gateway was stopped, since it was written.
     */
    public function claimToSend(string $attemptId): bool
    {
        $about = PaymentAttempt::query()->findOrFail($attemptId, ['id', 'subject']);

        return DB::transaction(function () use ($attemptId, $about): bool {
            $others = $this->collected->hold(attempt: $about);
            $attempt = $others->firstWhere('id', $attemptId);
            if ($attempt->state !== PaymentState::CREATED
                || $attempt->held_until?->isPast()
                || $this->inTheWayOf(attempt: $attempt, others: $others) !== null
                || $this->collected->isForNothing(attempt: $attempt)
                || isset($this->stops->standingIn(market: $attempt->market)[$attempt->gateway])) {
                return false;
            }

            $this->goods->keep(attempt: $attempt);

            return $attempt->forceFill(['state' => PaymentState::SENT, 'sent_at' => now()])->save();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    /** What is known of the payment of an attempt: itself, or the other one for the same thing that it has to wait for. */
    public function whatStandsFor(string $attemptId): Attempt
    {
        $attempt = PaymentAttempt::query()->findOrFail($attemptId);
        $others = $attempt->subject === null ? collect() : PaymentAttempt::query()->where('subject', $attempt->subject)->get();

        return (($attempt->state === PaymentState::CREATED ? $this->inTheWayOf(attempt: $attempt, others: $others) : null) ?? $attempt)->toAttempt();
    }

    /** @param Collection<int, PaymentAttempt> $others */
    private function inTheWayOf(PaymentAttempt $attempt, Collection $others): ?PaymentAttempt
    {
        return $others->first(static fn (PaymentAttempt $other): bool => $other->id !== $attempt->id
            && $other->carried_out_at === null
            && self::holdsOthersBack(attempt: $other));
    }

    /** Either it may have taken the money, or the customer still holds something that will take it. */
    private static function holdsOthersBack(PaymentAttempt $attempt): bool
    {
        return in_array($attempt->state, self::NOBODY_PAYS_AGAIN, true) || $attempt->mayBePaidElsewhere();
    }

    /** The customer was sent to a gateway that runs on a controller of its own, and which says what became of the payment by its own door. */
    public function handOver(string $attemptId): void
    {
        PaymentAttempt::query()->whereKey($attemptId)->where('state', PaymentState::CREATED)->update(['state' => PaymentState::WAITING, 'sent_at' => now()]);
    }

    /**
     * The order was let go of on a promise of the provider, and its money comes later. The ledger that keeps the promise settled the payment first; here it
     * only stops holding back another payment. Answers whether that is so now.
     */
    public function carriedOutOnAPromise(string $attemptId, ?string $orderGroupId = null): bool
    {
        return DB::transaction(function () use ($attemptId, $orderGroupId): bool {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            if ($attempt->carried_out_at !== null) {
                return true;
            }
            if ($attempt->state !== PaymentState::AUTHORISED || !PaymentRequest::query()->whereKey($attempt->payment_request_id)->where('is_paid', 1)->exists()) {
                return false;
            }

            return $attempt->forceFill(['carried_out_at' => now(), 'order_group_id' => $attempt->order_group_id ?? $orderGroupId])->save();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    private function write(string $attemptId, ProviderAnswer $answer, string $kind): void
    {
        $about = PaymentAttempt::query()->findOrFail($attemptId, ['id', 'subject']);
        DB::transaction(function () use ($attemptId, $answer, $kind, $about): void {
            $others = $this->collected->hold(attempt: $about);
            $attempt = $others->firstWhere('id', $attemptId);
            $this->note(attempt: $attempt, answer: $answer, kind: $kind);
            $attempt->heard_at = now();
            $attempt->kept = [...($attempt->kept ?? []), ...$answer->keep];
            $this->keepWhatIsShown(attempt: $attempt, shown: $answer->shown);
            $this->goods->notLongerThanTheCode(attempt: $attempt);
            $this->forgetThePayer(attempt: $attempt);
            if ($attempt->state->isMoneyTaken()) {
                $this->lookAtMoneyAfterMoney(attempt: $attempt, answer: $answer);
                $attempt->save();

                return;
            }
            if ($this->wasSaidNotToBeItsMoney(attempt: $attempt)) {
                $this->listWhatCameAfterTheEnd(attempt: $attempt, answer: $answer);

                return;
            }
            $against = $this->whatDoesNotAgree(attempt: $attempt, answer: $answer);
            if ($against !== null) {
                $this->setAside(attempt: $attempt, answer: $answer, why: $against);

                return;
            }
            $attempt->provider_reference ??= $answer->reference;
            if ($answer->state->isMoneyTaken()) {
                $this->settle(attempt: $attempt, others: $others);

                return;
            }
            if ($answer->state === PaymentState::IN_REVIEW) {
                $this->showAPerson(attempt: $attempt);

                return;
            }
            $attempt->state = $this->after(attempt: $attempt, said: $answer->state);
            $this->closeWhatStayedOpen(attempt: $attempt);
            $attempt->save();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    /**
     * Its order was cancelled, and the provider did not end it or nobody knows whether it did. It stays open and goes on being asked about, and a person is
     * told once that the customer can still pay.
     */
    public function stayedOpen(string $attemptId): void
    {
        DB::transaction(function () use ($attemptId): void {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            if ($attempt->raised !== null || !in_array($attempt->state, self::OPEN, true)) {
                return;
            }
            $attempt->forceFill(['raised' => AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED])->save();
            $this->followUps->orderWasNotBuilt(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id), why: PaymentFollowUps::STILL_OPEN_AT_THE_GATEWAY);
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    /** The first one stays: what the customer may have written down is not exchanged for another while it can still be paid. */
    private function keepWhatIsShown(PaymentAttempt $attempt, ?ShownToPay $shown): void
    {
        if ($shown === null || $attempt->shown !== null || !$this->tables->hasColumn('payment_attempts', 'shown')) {
            return;
        }
        $paysFrom = $attempt->paysFrom();
        $attempt->shown = [
            ...get_object_vars($shown),
            'text' => $paysFrom === null || $shown->text === null ? $shown->text : str_replace($paysFrom->address, $paysFrom->masked(), $shown->text),
        ];
        $attempt->shown_until = self::moment($shown->endsAt);
    }

    private function forgetThePayer(PaymentAttempt $attempt): void
    {
        if ($attempt->pays_from !== null) {
            $attempt->pays_from = null;
        }
    }

    /** One that was to ask the customer on their phone, and lost where, is not turned into something else: it ends, and the customer chooses again. */
    public function stillHoldsThePayer(string $attemptId): bool
    {
        $attempt = PaymentAttempt::query()->findOrFail($attemptId);
        if ($attempt->state !== PaymentState::CREATED || $attempt->payer_mark === null || $attempt->pays_from !== null) {
            return true;
        }
        $this->heard(attemptId: $attemptId, answer: new ProviderAnswer(state: PaymentState::FAILED, said: ExclusionReason::PAYER_NOT_NAMED->value), kind: 'payer');

        return false;
    }

    /** Addresses of payments nobody went on with. */
    public function forgetPayersOfBefore(CarbonInterface $moment): int
    {
        return $this->tables->hasColumn('payment_attempts', 'pays_from')
            ? PaymentAttempt::query()->whereNotNull('pays_from')->where('created_at', '<', $moment)->update(['pays_from' => null])
            : 0;
    }

    /** A date nobody can read is no end: the answer it came with counts all the same. */
    private static function moment(?string $written): ?CarbonInterface
    {
        try {
            return blank($written) ? null : Carbon::parse($written)->setTimezone(config('app.timezone'));
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * Two people read the money at the provider and agree that it is the money of this payment ({@see DecidesMoneyPutAside}). Inside their transaction, which
     * holds every attempt for the same thing. It is settled under the number they read, and where that number settled another payment it stays in review.
     *
     * @param Collection<int, PaymentAttempt> $others
     */
    public function settleByTheWordOfPeople(PaymentAttempt $attempt, Collection $others, string $reference): void
    {
        $attempt->forceFill(['provider_reference' => $reference, 'raised' => null]);
        $this->settle(attempt: $attempt, others: $others);
    }

    private function wasSaidNotToBeItsMoney(PaymentAttempt $attempt): bool
    {
        return $attempt->ended_at !== null && $this->tables->has('payment_attempt_decisions')
            && PaymentAttemptDecision::query()->where(['attempt_id' => $attempt->id, 'is_its_money' => false, 'is_approved' => true])->exists();
    }

    /** The order is free since, and stays free: news of money changes nothing and stands in the list. */
    private function listWhatCameAfterTheEnd(PaymentAttempt $attempt, ProviderAnswer $answer): void
    {
        $isNews = $answer->state->isMoneyTaken() && $attempt->raised !== AttemptRaised::AFTER_A_PERSON_ENDED_IT;
        $attempt->raised = $isNews ? AttemptRaised::AFTER_A_PERSON_ENDED_IT : $attempt->raised;
        $attempt->save();
        if ($isNews) {
            $this->followUps->orderWasNotBuilt(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id), why: PaymentFollowUps::ENDED_BY_A_PERSON);
        }
    }

    /** @param Collection<int, PaymentAttempt> $others */
    private function settle(PaymentAttempt $attempt, Collection $others): void
    {
        $payment = $this->settlement->settleWhatWasProved(
            gateway: $attempt->gateway,
            paymentId: $attempt->payment_request_id,
            reference: $attempt->provider_reference,
            environment: $attempt->environment,
            merchant: $attempt->reference_scope,
        );
        if ($payment !== null) {
            $this->collected->record(attempt: $attempt, others: $others, reference: $attempt->provider_reference, payment: $payment, carriesOut: true);

            return;
        }
        $stored = PaymentRequest::query()->findOrFail($attempt->payment_request_id);
        if ($stored->is_paid && NumberOfASettledPayment::isOf(payment: $stored, reference: (string) $attempt->provider_reference)) {
            // Another door settled it with this very reference, and carried out what it paid for.
            $attempt->forceFill(['state' => PaymentState::COLLECTED, 'collected_at' => now(), 'carried_out_at' => $attempt->carried_out_at ?? now()])->save();
            $this->tells->collected(attempt: $attempt);

            return;
        }
        $attempt->forceFill(['state' => PaymentState::IN_REVIEW, 'raised' => AttemptRaised::REFERENCE_SETTLED_ANOTHER])->save();
        $this->followUps->orderWasNotBuilt(payment: $stored, why: PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED);
    }

    /** The first thing that is not as the attempt was started. A figure the provider did not give is no agreement, only the lack of a contradiction. */
    private function whatDoesNotAgree(PaymentAttempt $attempt, ProviderAnswer $answer): ?AttemptRaised
    {
        return match (true) {
            $answer->ourReference !== null && strcasecmp($answer->ourReference, (string) $attempt->id) !== 0 => AttemptRaised::ANOTHER_REFERENCE,
            $answer->reference !== null && $attempt->provider_reference !== null && $answer->reference !== $attempt->provider_reference => AttemptRaised::ANOTHER_REFERENCE,
            $answer->externalMerchant !== null && $attempt->external_merchant !== null && $answer->externalMerchant !== $attempt->external_merchant => AttemptRaised::ANOTHER_MERCHANT,
            $answer->environment !== null && $answer->environment !== $attempt->environment => AttemptRaised::ANOTHER_ENVIRONMENT,
            $answer->currency !== null && strcasecmp($answer->currency, $attempt->currency) !== 0 => AttemptRaised::ANOTHER_CURRENCY,
            $answer->units !== null && $attempt->units !== null && $answer->units !== $attempt->units => AttemptRaised::ANOTHER_AMOUNT,
            $answer->reference !== null && $this->isOfAnotherAttempt(attempt: $attempt, reference: $answer->reference) => AttemptRaised::REFERENCE_SETTLED_ANOTHER,
            $answer->state->isMoneyTaken() && $this->isNotToldInFull(attempt: $attempt, answer: $answer) => AttemptRaised::AMOUNT_NOT_TOLD,
            default => null,
        };
    }

    /** Money needs a name, an amount and a currency; only a provider that promised it in writing may leave the last two out. */
    private function isNotToldInFull(PaymentAttempt $attempt, ProviderAnswer $answer): bool
    {
        if ($answer->reference === null && $attempt->provider_reference === null) {
            return true;
        }
        $gateway = $this->connectors->describe($attempt->gateway);
        $namesItsCurrency = $answer->currency !== null || ($attempt->kept[self::MEANS_ITS_CURRENCY] ?? null) === $attempt->currency
            || ($gateway?->onlyCurrency !== null && $gateway->onlyCurrency === $attempt->currency);

        return $gateway?->fixesTheAmount !== true && ($answer->units === null || $attempt->units === null || !$namesItsCurrency);
    }

    public function isOfAnotherAttempt(PaymentAttempt $attempt, string $reference): bool
    {
        return PaymentAttempt::query()
            ->where(['gateway' => $attempt->gateway, 'environment' => $attempt->environment, 'reference_scope' => $attempt->reference_scope, 'provider_reference' => $reference])
            ->whereKeyNot($attempt->id)->exists();
    }

    /** Only an answer that speaks of money stops an attempt: a refusal that does not agree is written down and changes nothing. */
    private function setAside(PaymentAttempt $attempt, ProviderAnswer $answer, AttemptRaised $why): void
    {
        $isNews = $attempt->raised !== $why;
        $speaksOfMoney = in_array($answer->state, [PaymentState::COLLECTED, PaymentState::AUTHORISED, PaymentState::IN_REVIEW], true);
        if ($speaksOfMoney) {
            $attempt->raised = $why;
            $attempt->state = PaymentState::IN_REVIEW;
        }
        $attempt->save();
        if ($answer->state->isMoneyTaken()) {
            $this->followUps->orderWasNotBuilt(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id), why: PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED);
        } elseif ($speaksOfMoney && $isNews) {
            $this->list(attempt: $attempt);
        }
    }

    /** The connector has an answer it could not compare, and says why. It may be money, so an attempt that ended is shown as well and stays ended. */
    private function showAPerson(PaymentAttempt $attempt): void
    {
        $isNews = in_array($attempt->raised, [null, AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED], true);
        $attempt->raised = $isNews ? AttemptRaised::IN_REVIEW_AT_THE_GATEWAY : $attempt->raised;
        $attempt->state = in_array($attempt->state, self::OPEN, true) ? PaymentState::IN_REVIEW : $attempt->state;
        $attempt->save();
        if ($isNews) {
            $this->list(attempt: $attempt);
        }
    }

    private function closeWhatStayedOpen(PaymentAttempt $attempt): void
    {
        if ($attempt->raised === AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED && !in_array($attempt->state, self::OPEN, true)) {
            $attempt->raised = null;
            $this->followUps->closeWhatIsCarriedOut(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
        }
    }

    private function list(PaymentAttempt $attempt): void
    {
        $this->followUps->orderWasNotBuilt(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id), why: PaymentFollowUps::ANSWER_TO_BE_READ);
    }

    /** Money came for it already. The same news again is no news; another reference is a second payment under one attempt. */
    private function lookAtMoneyAfterMoney(PaymentAttempt $attempt, ProviderAnswer $answer): void
    {
        if (!$answer->state->isMoneyTaken() || $answer->reference === null || $answer->reference === $attempt->provider_reference) {
            return;
        }
        $attempt->raised = AttemptRaised::COLLECTED_TWICE;
        $this->followUps->wasPaidTwice(
            payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id),
            reference: $answer->reference,
            amount: null,
            currency: $answer->currency,
        );
    }

    /** News arrives late and in any order: what is known is never made less known by it, and only money moves an attempt that ended. */
    private function after(PaymentAttempt $attempt, PaymentState $said): PaymentState
    {
        $now = $attempt->state;
        $isDoubted = $now === PaymentState::IN_REVIEW && $attempt->raised === AttemptRaised::IN_REVIEW_AT_THE_GATEWAY;
        if ($isDoubted && in_array($said, [PaymentState::FAILED, PaymentState::CANCELLED, PaymentState::EXPIRED], true)) {
            $attempt->raised = null;
            $this->followUps->closeWhatIsCarriedOut(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));

            return $said;
        }

        return match (true) {
            !in_array($now, self::OPEN, true) => $now,
            in_array($said, [PaymentState::CREATED, PaymentState::SENT], true) => $now,
            $said === PaymentState::UNKNOWN => in_array($now, [PaymentState::CREATED, PaymentState::SENT], true) ? $said : $now,
            $now === PaymentState::AUTHORISED && $said === PaymentState::WAITING => $now,
            default => $said,
        };
    }

    private function note(PaymentAttempt $attempt, ProviderAnswer $answer, string $kind): void
    {
        $facts = ['state' => $answer->state->value, 'reference' => $answer->reference, 'units' => $answer->units, 'currency' => $answer->currency];
        PaymentAttemptEvent::query()->insertOrIgnore([
            ...$facts,
            'attempt_id' => $attempt->id,
            'kind' => $kind,
            'said' => $answer->said === null ? null : mb_substr($answer->said, 0, 191),
            'fingerprint' => hash('sha256', json_encode([$facts, $answer->externalMerchant, $answer->ourReference, $answer->environment])),
            'created_at' => now(),
        ]);
    }

    private function refuseAnotherFigure(PaymentRequest $payment, PaymentContext $context): void
    {
        $isTheSame = BigDecimal::of((string) $payment->payment_amount)->isEqualTo($context->amount) && strcasecmp((string) $payment->currency_code, $context->currency) === 0;
        if (!$isTheSame) {
            throw new InvalidArgumentException('An attempt is for the amount and the currency of its payment.');
        }
    }

    private function refuseASecondPayment(?string $subject): void
    {
        $other = $subject === null ? null : PaymentAttempt::query()->where('subject', $subject)->whereNull('carried_out_at')->orderByDesc('created_at')->get()
            ->first(static fn (PaymentAttempt $one): bool => self::holdsOthersBack(attempt: $one));
        if ($other !== null) {
            throw new PaymentIsStillDecidedException(attemptId: (string) $other->id, isTaken: $other->state->isMoneyTaken());
        }
    }

    /** @return array<string, mixed> what the contract said at this moment; it may say something else tomorrow */
    private function underWhichContract(PaymentGatewayAccount $account, RoutingOffer $offer, PaymentContext $context): array
    {
        if (!$this->tables->hasColumn('payment_attempts', 'contract_country')) {
            return [];
        }
        $assignment = PaymentAccountAssignment::query()->find($offer->assignmentId)?->setRelation('account', $account);

        return [
            'contract_country' => $account->contract_country,
            'merchant_country' => $account->merchant_country,
            'contract_reference' => $assignment?->contract_reference ?? $account->contract_reference,
            'branch_code' => $assignment?->branch(),
            'order_country' => $context->orderCountry(),
            'products' => $offer->products ?: null,
            'ability' => $offer->ability,
        ];
    }

    private function isMeantBySilence(PaymentGatewayAccount $account, string $currency): bool
    {
        $one = [strtoupper($currency)];

        return $this->connectors->describe($account->gateway)?->namesNoCurrency === true
            && $account->contract()->silentCurrencies === $one && array_keys($account->agreed_currencies ?? []) === $one;
    }

    /** @return array<string, mixed> */
    private function byWhichWay(?ChosenWay $way, ?PaysFrom $paysFrom): array
    {
        return $way === null || !$this->tables->hasColumn('payment_attempts', 'way') ? [] : [
            'way' => $way->kind->value,
            'programme' => $way->programme,
            'plan' => $way->plan,
            'integration' => $way->integration,
            'pays_from' => $paysFrom === null ? null : get_object_vars($paysFrom),
            'payer_mark' => $paysFrom?->mark(),
        ];
    }

    /** @throws PaymentWayNotOfferedException where the account lost the number of this way since it was published */
    private function withItsNumber(RoutingOffer $offer, PaymentGatewayAccount $account, PaymentContext $context): ?ChosenWay
    {
        return $offer->way === null ? null : $this->accountOpens->filledIn(way: $offer->way, account: $account, currency: $context->currency)
            ?? throw new PaymentWayNotOfferedException(gateway: $offer->gateway, reason: ExclusionReason::WAY_OFF);
    }

    private function offerNow(PaymentContext $context, string $gateway, RoutingDecision $decision): RoutingOffer
    {
        $offer = $decision->offers[0] ?? null;
        if ($offer === null || $offer->accountId === null) {
            throw new PaymentWayNotOfferedException(gateway: $gateway, reason: $decision->excluded[0]->reason ?? ExclusionReason::NO_ASSIGNMENT);
        }
        if ($offer->asksForAWay) {
            throw new PaymentWayNotOfferedException(gateway: $gateway, reason: ExclusionReason::WAY_OFF);
        }

        return $offer;
    }

    private function store(PaymentRequest $payment, PaymentContext $context, RoutingOffer $offer, int $version, ?string $subject): PaymentAttempt
    {
        $account = PaymentGatewayAccount::query()->findOrFail($offer->accountId);
        $attempt = new PaymentAttempt();
        $attempt->id = $attempt->newUniqueId();
        $attempt->forceFill([
            'payment_request_id' => $payment->id,
            'subject' => $subject,
            'order_id' => $this->paidFor->orderOf(payment: $payment),
            'market' => $context->market,
            'company_id' => $context->company,
            'gateway' => $offer->gateway,
            'account_id' => $account->id,
            'assignment_id' => $offer->assignmentId,
            'external_merchant' => $account->external_merchant,
            'region' => $account->region,
            'environment' => $account->environment,
            'credentials_version' => $account->credentials_version,
            'settlement_profile_id' => app()->bound(SettlementProfiles::class) ? app(SettlementProfiles::class)->inForce($offer->assignmentId, $context->by(way: $offer->way)) : null,
            'settings_version' => $version,
            'amount' => $context->amount,
            'currency' => strtoupper($context->currency),
            'units' => $this->units->of(gateway: $offer->gateway, amount: $context->amount, currency: $context->currency, account: $account)?->units,
            'channel' => $context->channel->value,
            'state' => PaymentState::CREATED,
            'kept' => $this->isMeantBySilence(account: $account, currency: $context->currency) ? [self::MEANS_ITS_CURRENCY => strtoupper($context->currency)] : null,
            'reference_scope' => $this->accounts->referenceScope(account: $account),
            'idempotency_key' => $attempt->id,
            'held_until' => $this->paidFor->heldUntil(payment: $payment),
            ...$this->underWhichContract(account: $account, offer: $offer, context: $context),
            ...$this->byWhichWay(way: $this->withItsNumber(offer: $offer, account: $account, context: $context), paysFrom: $context->paysFrom),
        ])->save();

        return $attempt;
    }
}
