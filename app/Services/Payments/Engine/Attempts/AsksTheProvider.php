<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use Closure;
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
        $attempt = PaymentAttempt::query()->findOrFail($attemptId)->toAttempt();
        if ($attempt->state === PaymentState::CREATED && $this->accounts->ofAttempt(attempt: $attempt) === null) {
            Log::critical('payments.the_account_of_an_attempt_cannot_be_opened', ['attempt' => $attemptId, 'gateway' => $attempt->route->gateway]);

            return $attempt;
        }
        if (!$this->attempts->claimToSend(attemptId: $attemptId)) {
            return $this->attempts->whatStandsFor(attemptId: $attemptId);
        }

        return $this->ask(
            attemptId: $attemptId,
            kind: 'start',
            question: static function (PaymentConnector $connector, AccountInUse $account, Attempt $attempt) use ($returnTo, $notifyAt): ProviderAnswer {
                $answer = $connector->start(account: $account, attempt: $attempt, returnTo: $returnTo, notifyAt: $notifyAt);

                return $answer->redirectTo === null ? $answer : $answer->keeping([self::PAGE => $answer->redirectTo]);
            },
        );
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

    public function pageOf(Attempt $attempt): ?string
    {
        $page = $attempt->kept[self::PAGE] ?? null;

        return is_string($page) && in_array($attempt->state, [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN], true) ? $page : null;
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
