<?php

namespace App\Services\Payments\Bnpl;

use App\Models\AuditLog;
use App\Models\BnplPaymentAttempt;
use App\Services\AuditLogger;
use App\Services\Refund\NotHandedOver;
use App\Services\Staff\SensitiveAdminAction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The buy-now-pay-later payments nothing here settles by itself, and what a person can do about each (D2-09).
 *
 * {@see BnplOrderDesk} works from the order, and these are the payments that have none to work from: the customer signed and the order could not be
 * built, what they signed is not what was asked for, their order was paid by something else. The order page never shows them, so they have a list of
 * their own ({@see BnplPaymentAttempt::scopeNeedsAPerson()}), and a payment leaves it when it is settled and not before.
 *
 * Every movement of money is {@see BnplSettlement}'s, with the holds, the refusals and the audit line it gives any other.
 */
final class BnplPromiseDesk
{
    private const AT_THE_LIST = 'promise-list-';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplOrderRelease $release,
        private readonly BnplSettlement $settlement,
        private readonly BnplOrderDesk $orders,
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->mode->isOn();
    }

    public function waiting(int $perPage): LengthAwarePaginator
    {
        return BnplPaymentAttempt::query()->needsAPerson()->orderByDesc('id')->paginate($perPage);
    }

    /** One of those that wait. A payment that needs nobody has no address here: what is done with it is done at its order. */
    public function find(int $attempt): ?BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->needsAPerson()->find($attempt);
    }

    /**
     * Ask the provider once more, and where it confirms the payment have its order built: also after the runs the sweep has for it are used up,
     * because whoever presses this has put right what stopped them. True when the payment has its order.
     */
    public function askAgain(BnplPaymentAttempt $attempt): bool
    {
        $before = ['status' => $attempt->status, 'runs' => $attempt->hook_attempts];
        $adapter = $this->adapters->of($attempt);
        $answered = $adapter === null ? null : $this->authorisation->askAgain($attempt, $adapter);

        if ($answered?->statusEnum()->mayReleaseAnOrder()) {
            $this->buildItsOrder($attempt);
        }

        $attempt->refresh();
        $this->sensitive->performMoneyAction(fn (): ?AuditLog => $this->audit->record(
            action: 'order.pay_later_asked_again',
            subject: ['type' => 'bnpl_payment_attempt', 'id' => $attempt->getKey()],
            before: $before,
            after: ['status' => $attempt->status, 'runs' => $attempt->hook_attempts, 'answered' => $answered !== null],
            context: ['provider' => $attempt->provider, 'reference' => $attempt->provider_reference],
            country: $attempt->storefront_country,
        ));

        return $attempt->statusEnum()->mayReleaseAnOrder() && $attempt->hook_completed_at !== null;
    }

    private function buildItsOrder(BnplPaymentAttempt $attempt): void
    {
        $runs = $attempt->hook_attempts;
        $this->release->release($attempt);

        if ($attempt->refresh()->hook_attempts === $runs) {
            $this->release->runOnceMore($attempt);
        }
    }

    /** Give up what is left of it, unless an order it pays for still goes out: that is decided at the order, where it can be seen. */
    public function giveUp(BnplPaymentAttempt $attempt, string $requestKey, int $by): BnplOperationResult
    {
        if ($this->orders->anOrderStandsOn($attempt)) {
            return BnplOperationResult::refused(BnplOperationResult::AN_ORDER_STANDS);
        }

        $provider = $this->adapters->of($attempt);

        return $provider === null ? BnplOperationResult::refused(BnplEligibility::NO_ADAPTER) : $this->settlement->cancel(
            attempt: $attempt,
            provider: $provider,
            idempotencyKey: self::AT_THE_LIST . $requestKey,
            requestedBy: $by,
            requestedByType: 'admin',
        );
    }

    /** Would {@see refund()} ask the provider now? See {@see BnplOrderDesk::wouldAskForTheRefund()}. */
    public function wouldAskForTheRefund(BnplPaymentAttempt $attempt, string $amount, string $requestKey): bool
    {
        return $this->settlement->wouldAskForTheRefund(attempt: $attempt, amount: $amount, idempotencyKey: self::AT_THE_LIST . $requestKey);
    }

    /** Send some or all of what was taken back to the customer, through the provider. */
    public function refund(BnplPaymentAttempt $attempt, string $amount, ?string $reason, string $requestKey, int $by, ?NotHandedOver $said = null): BnplOperationResult
    {
        $provider = $this->adapters->of($attempt);

        return $provider === null ? BnplOperationResult::refused(BnplEligibility::NO_ADAPTER) : $this->settlement->refund(
            attempt: $attempt,
            provider: $provider,
            amount: $amount,
            idempotencyKey: self::AT_THE_LIST . $requestKey,
            reason: $reason,
            requestedBy: $by,
            requestedByType: 'admin',
            said: $said,
        );
    }
}
