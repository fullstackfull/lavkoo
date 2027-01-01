<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Attempts\DecidesMoneyPutAside;
use App\Services\Payments\Engine\EngineTables;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Pages;
use Illuminate\Support\Collection;

/**
 * Money a gateway told of that did not fit its payment. One employee writes what the gateway's own page shows, another agrees. Where nobody else may agree, as
 * in a shop with one administrator, the one who wrote it does, and the audit says so. An employee who is kept to some markets sees and decides those of theirs.
 */
final class MoneyPutAside
{
    public function __construct(private readonly DecidesMoneyPutAside $decides, private readonly EngineTables $tables, private readonly AuditLogger $audit)
    {
    }

    /** @return LengthAwarePaginator<PaymentAttempt> those that wait longest first */
    public function inSight(int $perPage): LengthAwarePaginator
    {
        return $this->tables->has('payment_attempts')
            ? $this->ofTheMarketsHeld()->where(static fn (Builder $attempts): Builder => $attempts
                ->where('state', PaymentState::IN_REVIEW)
                ->orWhere(static fn (Builder $late): Builder => $late->where(['state' => PaymentState::CANCELLED, 'raised' => AttemptRaised::AFTER_A_PERSON_ENDED_IT])))
                ->orderBy('sent_at')->orderBy('id')->paginate($perPage)
            : new Pages(items: [], total: 0, perPage: $perPage);
    }

    /**
     * @param Collection<int, PaymentAttempt> $attempts
     * @return Collection<string, PaymentAttemptDecision> what waits for a second person, by the payment
     */
    public function waiting(Collection $attempts): Collection
    {
        $raised = $attempts->toBase()->mapWithKeys(static fn (PaymentAttempt $attempt): array => [$attempt->id => $attempt->raised?->value]);

        return $this->tables->has('payment_attempt_decisions')
            ? PaymentAttemptDecision::query()->thatWait()->whereIn('attempt_id', $raised->keys())->orderBy('id')->get()
                ->filter(static fn (PaymentAttemptDecision $one): bool => $raised[$one->attempt_id] === $one->based_on)->keyBy('attempt_id')
            : collect();
    }

    public function find(string $id): ?PaymentAttempt
    {
        return $this->tables->has('payment_attempts') ? $this->ofTheMarketsHeld()->find($id) : null;
    }

    public function decision(int $id): ?PaymentAttemptDecision
    {
        $decision = $this->tables->has('payment_attempt_decisions') ? PaymentAttemptDecision::query()->with('attempt')->find($id) : null;

        return $decision !== null && $this->find(id: $decision->attempt_id) !== null ? $decision : null;
    }

    public function mayDecide(PaymentAttempt $attempt): bool
    {
        return PaymentPanelPermissionService::canIn(permission: PaymentPanelPermissionService::END_ATTEMPTS, markets: [$attempt->market]);
    }

    public function mayAgree(PaymentAttemptDecision $decision, PaymentAttempt $attempt, int $adminId): bool
    {
        return AnotherPerson::mayApprove(
            writtenBy: $decision->written_by,
            approvedBy: $adminId,
            isTheOnlyOne: $decision->written_by === $adminId && !PaymentPanelPermissionService::somebodyElseCanIn(
                adminId: $adminId, permission: PaymentPanelPermissionService::END_ATTEMPTS, markets: [$attempt->market],
            ),
        );
    }

    /** As a key to translate. */
    public function whyNot(PaymentAttempt $attempt, bool $isItsMoney): ?string
    {
        return $this->decides->whyNot(attempt: $attempt, isItsMoney: $isItsMoney);
    }

    /** @throws DomainException with a key to translate */
    public function confirm(PaymentAttempt $attempt, string $reference, string $amount, string $currency, string $evidence, int $adminId): void
    {
        $decision = $this->decides->thatItIsItsMoney(attemptId: $attempt->id, reference: $reference, amount: $amount, currency: $currency, evidence: $evidence, by: $adminId);
        $this->record(action: 'payments.money_put_aside_proposed', attempt: $attempt, decision: $decision);
    }

    /** @throws DomainException with a key to translate */
    public function release(PaymentAttempt $attempt, string $because, int $adminId): void
    {
        $decision = $this->decides->thatItIsNot(attemptId: $attempt->id, because: $because, by: $adminId);
        $this->record(action: 'payments.money_put_aside_proposed', attempt: $attempt, decision: $decision);
    }

    /** @throws DomainException with a key to translate */
    public function agree(PaymentAttemptDecision $decision, int $adminId): PaymentAttempt
    {
        $before = $decision->attempt;
        if (!$this->mayAgree(decision: $decision, attempt: $before, adminId: $adminId)) {
            throw new DomainException(AnotherPerson::REFUSED);
        }
        $after = $this->decides->agree(decisionId: $decision->id, by: $adminId);
        $this->record(action: 'payments.money_put_aside_decided', attempt: $before, decision: $decision, more: [
            'state' => $after->state->value, 'raised' => $after->raised?->value, ...AnotherPerson::inTheAudit(writtenBy: $decision->written_by, approvedBy: $adminId),
        ]);

        return $after;
    }

    /** @throws DomainException with a key to translate */
    public function drop(PaymentAttemptDecision $decision, int $adminId): void
    {
        $this->decides->drop(decisionId: $decision->id, by: $adminId);
        $this->record(action: 'payments.money_put_aside_dropped', attempt: $decision->attempt, decision: $decision);
    }

    /** @param array<string, mixed> $more */
    private function record(string $action, PaymentAttempt $attempt, PaymentAttemptDecision $decision, array $more = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'payment_attempt', 'id' => $attempt->id],
            before: ['state' => $attempt->state->value, 'raised' => $attempt->raised?->value],
            after: [...$decision->only(['is_its_money', 'reference', 'amount', 'currency', 'evidence', 'written_by']), 'decision' => $decision->id, ...$more],
            country: $attempt->market,
        );
    }

    /** @return Builder<PaymentAttempt> */
    private function ofTheMarketsHeld(): Builder
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return PaymentAttempt::query()->when($held !== null, static fn (Builder $attempts): Builder => $attempts->whereIn('market', $held));
    }
}
