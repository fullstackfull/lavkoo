<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\EngineTables;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Pages;

/**
 * The payments a gateway gave no clear answer to. Each holds back another payment for the same basket until an answer comes, or until a person who looked at
 * the gateway ends it. An employee who is kept to some markets sees and ends those of theirs.
 */
final class PaymentsWithoutAnAnswer
{
    public function __construct(private readonly EndsAnAttempt $ends, private readonly EngineTables $tables, private readonly AuditLogger $audit)
    {
    }

    /** @return LengthAwarePaginator<PaymentAttempt> those that wait longest first */
    public function inSight(int $perPage): LengthAwarePaginator
    {
        return $this->tables->has('payment_attempts')
            ? $this->ofTheMarketsHeld()->where(static fn (Builder $attempts): Builder => $attempts
                ->whereIn('state', [PaymentState::SENT, PaymentState::UNKNOWN])
                ->orWhere(static fn (Builder $read): Builder => $read->where(['state' => PaymentState::IN_REVIEW, 'raised' => AttemptRaised::IN_REVIEW_AT_THE_GATEWAY])))
                ->orderBy('sent_at')->orderBy('id')->paginate($perPage)
            : new Pages(items: [], total: 0, perPage: $perPage);
    }

    public function find(string $id): ?PaymentAttempt
    {
        return $this->tables->has('payment_attempts') ? $this->ofTheMarketsHeld()->find($id) : null;
    }

    public function mayEnd(PaymentAttempt $attempt): bool
    {
        return PaymentPanelPermissionService::canIn(permission: PaymentPanelPermissionService::END_ATTEMPTS, markets: [$attempt->market]);
    }

    /** Why the button is not there yet, as a key to translate. */
    public function whyNot(PaymentAttempt $attempt): ?string
    {
        return $this->ends->whyNot(attempt: $attempt);
    }

    /**
     * The gateway is asked once more first.
     *
     * @return bool false where it answered now, and nothing had to be ended
     * @throws DomainException with a key to translate
     */
    public function end(PaymentAttempt $attempt, string $because, int $adminId): bool
    {
        try {
            $this->ends->end(attemptId: $attempt->id, because: $because, by: $adminId);
        } catch (DomainException $refused) {
            if ($attempt->fresh()->state !== $attempt->state) {
                return false;
            }
            throw $refused;
        }
        $this->audit->record(
            action: 'payments.attempt_ended_by_hand',
            subject: ['type' => 'payment_attempt', 'id' => $attempt->id],
            before: ['state' => $attempt->state->value],
            after: ['state' => PaymentState::CANCELLED->value, 'because' => $because],
            country: $attempt->market,
        );

        return true;
    }

    /** @return Builder<PaymentAttempt> */
    private function ofTheMarketsHeld(): Builder
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return PaymentAttempt::query()->when($held !== null, static fn (Builder $attempts): Builder => $attempts->whereIn('market', $held));
    }
}
