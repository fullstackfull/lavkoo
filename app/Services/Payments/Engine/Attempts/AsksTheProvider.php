<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\AsksAboutPlans;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\MakesPaymentLinks;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use Closure;
use DateTimeInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every call to a provider about an attempt goes through here: outside any transaction, through the account the attempt was started with whatever became
 * of it since, and with an answer that was cut off written down as not known.
 */
#[Singleton]
final class AsksTheProvider
{
    /** Where the address of the provider's page is kept with the attempt, so that a page opened twice leads to one payment. */
    private const PAGE = 'page_of_the_provider';

    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly OpensAccounts $accounts,
        private readonly AttemptRegister $attempts,
    ) {
    }

    /** Sends an attempt once. Called again it answers with what stands, which may be another attempt for the same thing, and sends nothing. */
    public function start(string $attemptId, string $returnTo, string $notifyAt): Attempt
    {
        return $this->sendOnce(
            attemptId: $attemptId,
            kind: 'start',
            question: static function (PaymentConnector $connector, AccountInUse $account, Attempt $attempt) use ($returnTo, $notifyAt): ProviderAnswer {
                $answer = $connector->start(account: $account, attempt: $attempt, returnTo: $returnTo, notifyAt: $notifyAt);

                return $answer->redirectTo === null ? $answer : $answer->keeping([self::PAGE => $answer->redirectTo]);
            },
        );
    }

    public function makesLinks(string $gateway): bool
    {
        return $this->connectors->connector($gateway) instanceof MakesPaymentLinks;
    }

    /**
     * Sends an attempt as a link of the provider, which is in `Attempt::$shown` afterwards. Once, like a start, and in place of it. It never lives longer
     * than what is paid for is held.
     *
     * @throws PaymentWayNotOfferedException where the gateway makes none
     */
    public function startAsALink(string $attemptId, DateTimeInterface $endsAt, string $notifyAt): Attempt
    {
        $row = PaymentAttempt::query()->findOrFail($attemptId);
        if (!$this->makesLinks(gateway: $row->gateway)) {
            throw new PaymentWayNotOfferedException(gateway: $row->gateway, reason: ExclusionReason::METHOD);
        }

        return $this->sendOnce(
            attemptId: $attemptId,
            kind: 'link',
            question: static function (PaymentConnector&MakesPaymentLinks $connector, AccountInUse $account, Attempt $attempt) use ($row, $endsAt, $notifyAt): ProviderAnswer {
                // Read again, because sending it may have kept the goods longer.
                $heldUntil = $row->refresh()->held_until;

                return $connector->link(account: $account, attempt: $attempt, endsAt: $heldUntil === null ? $endsAt : min($endsAt, $heldUntil), notifyAt: $notifyAt);
            },
        );
    }

    /** @param Closure(PaymentConnector, AccountInUse, Attempt): ProviderAnswer $question */
    private function sendOnce(string $attemptId, string $kind, Closure $question): Attempt
    {
        $attempt = PaymentAttempt::query()->findOrFail($attemptId)->toAttempt();
        if ($attempt->state === PaymentState::CREATED && $this->accounts->ofAttempt(attempt: $attempt) === null) {
            Log::critical('payments.the_account_of_an_attempt_cannot_be_opened', ['attempt' => $attemptId, 'gateway' => $attempt->route->gateway]);

            return $attempt;
        }
        if (!$this->attempts->stillHoldsThePayer(attemptId: $attemptId) || !$this->stillHasItsPlan(attempt: $attempt)) {
            return $this->attempts->ofId($attemptId);
        }
        if (!$this->attempts->claimToSend(attemptId: $attemptId)) {
            return $this->attempts->whatStandsFor(attemptId: $attemptId);
        }

        return $this->ask(attemptId: $attemptId, kind: $kind, question: $question);
    }

    /** What the provider says of it now: by its reference where there is one, and by ours where the answer to the start was lost. */
    public function read(string $attemptId, string $kind = 'read'): Attempt
    {
        return $this->ask(attemptId: $attemptId, kind: $kind, question: static function (PaymentConnector $connector, AccountInUse $account, Attempt $attempt): ?ProviderAnswer {
            $can = $connector->describe()->can(...);

            return match (true) {
                $attempt->providerReference !== null && $can(PaymentCapability::READ_STATE) => $connector->read(account: $account, attempt: $attempt),
                $attempt->providerReference === null && $can(PaymentCapability::FIND_BY_OUR_REFERENCE) => $connector->find(account: $account, attempt: $attempt),
                default => null,
            };
        });
    }

    /**
     * An authentic notification for this account. The state is read from the provider wherever it can be asked; what the notice itself says counts only
     * where it cannot.
     *
     * @return Attempt|null null where the account has no such attempt: it is another shop's, or of another way
     */
    public function hearANotice(PaymentGatewayAccount $account, Notice $notice): ?Attempt
    {
        $attempt = $this->attemptOf(account: $account, notice: $notice);
        if ($attempt === null) {
            return null;
        }
        if ($notice->ourReference !== null && $notice->providerReference !== null && $attempt->provider_reference === null) {
            $this->attempts->heard(attemptId: $attempt->id, kind: 'notice', answer: new ProviderAnswer(state: PaymentState::WAITING, reference: $notice->providerReference));
        }
        $canBeAsked = $this->connectors->describe($attempt->gateway)?->can(PaymentCapability::READ_STATE) === true;

        return match (true) {
            $canBeAsked => $this->read(attemptId: $attempt->id, kind: 'notice'),
            $notice->says !== null => $this->attempts->heard(attemptId: $attempt->id, answer: $notice->says, kind: 'notice'),
            default => $attempt->toAttempt(),
        };
    }

    public function canEnd(string $gateway): bool
    {
        return $this->connectors->connector($gateway) instanceof EndsWhatWaits;
    }

    /** Ends a payment nobody made yet, where the provider can. What it answers is what is known from then on. */
    public function end(string $attemptId, string $because = 'another_way'): Attempt
    {
        return $this->ask(attemptId: $attemptId, kind: $because, question: static fn (PaymentConnector $connector, AccountInUse $account, Attempt $attempt): ?ProviderAnswer
            => $connector instanceof EndsWhatWaits ? $connector->end(account: $account, attempt: $attempt) : null);
    }

    public function pageOf(Attempt $attempt): ?string
    {
        $page = $attempt->kept[self::PAGE] ?? null;

        return is_string($page) && in_array($attempt->state, [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN], true) ? $page : null;
    }

    /**
     * The plan is asked for once more before anything is sent. One that is gone ends the attempt, and the customer chooses again; where nobody answered,
     * nothing is sent and the attempt may be tried again.
     */
    private function stillHasItsPlan(Attempt $attempt): bool
    {
        if ($attempt->state !== PaymentState::CREATED || $attempt->route->way?->plan === null) {
            return true;
        }
        $connector = $this->connectors->connector($attempt->route->gateway);
        try {
            $stands = $connector instanceof AsksAboutPlans && $connector->stillOffers(account: $this->accounts->ofAttempt(attempt: $attempt), attempt: $attempt);
        } catch (Throwable $failure) {
            Log::warning('payments.provider_did_not_answer', ['attempt' => $attempt->id, 'gateway' => $attempt->route->gateway, 'asked' => 'plan', 'failure' => $failure::class]);

            return false;
        }
        if (!$stands) {
            $this->attempts->heard(attemptId: $attempt->id, answer: new ProviderAnswer(state: PaymentState::FAILED, said: ExclusionReason::PLAN_NOT_OFFERED->value), kind: 'plan');
        }

        return $stands;
    }

    /** @param Closure(PaymentConnector, AccountInUse, Attempt): ?ProviderAnswer $question */
    private function ask(string $attemptId, string $kind, Closure $question): Attempt
    {
        $row = PaymentAttempt::query()->findOrFail($attemptId);
        $attempt = $row->toAttempt();
        $connector = $this->connectors->connector($row->gateway);
        $account = $this->accounts->ofAttempt(attempt: $attempt);
        if ($connector === null || $account === null) {
            return $attempt;
        }
        try {
            $answer = $question($connector, $account, $attempt);
        } catch (Throwable $failure) {
            // Its words are not kept: they may quote the request, and the request carries a key.
            Log::warning('payments.provider_did_not_answer', ['attempt' => $attemptId, 'gateway' => $row->gateway, 'asked' => $kind, 'failure' => $failure::class]);
            $answer = new ProviderAnswer(state: PaymentState::UNKNOWN, said: class_basename($failure));
        }

        return $answer === null ? $attempt : $this->attempts->heard(attemptId: $attemptId, answer: $answer, kind: $kind);
    }

    /** Looked for only among the attempts of the merchant that signed the notice. */
    private function attemptOf(PaymentGatewayAccount $account, Notice $notice): ?PaymentAttempt
    {
        $ofTheAccount = static fn () => PaymentAttempt::query()->where(['account_id' => $account->id, 'gateway' => $account->gateway]);

        return ($notice->providerReference === null ? null : $ofTheAccount()->where('provider_reference', $notice->providerReference)->first())
            ?? ($notice->ourReference === null ? null : $ofTheAccount()->whereKey($notice->ourReference)->first());
    }
}
