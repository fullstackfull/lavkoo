<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\WhatNobodyCanEnd;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Pages;

/**
 * The payments a gateway gave no clear answer to. Each holds back another payment for the same basket until an answer comes, or until a person who looked at
 * the gateway ends it. Beside them stand the numbers a customer holds and has not paid. An employee who is kept to some markets sees and ends those of theirs.
 */
final class PaymentsWithoutAnAnswer
{
    /** What the engine says where the gateway did not end it and nobody said that they know. */
    public const STILL_OPEN = 'the_gateway_did_not_end_this_payment_so_it_can_still_be_paid_there';

    public function __construct(
        private readonly EndsAnAttempt $ends,
        private readonly WhatNobodyCanEnd $nobodyEnds,
        private readonly EngineTables $tables,
        private readonly AuditLogger $audit,
    ) {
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

    /** @return LengthAwarePaginator<PaymentAttempt> a number, a picture or a request the customer may still pay, the oldest first */
    public function heldByCustomers(int $perPage): LengthAwarePaginator
    {
        return $this->tables->hasColumn('payment_attempts', 'shown_until')
            ? $this->ofTheMarketsHeld()->where('state', PaymentState::WAITING)->whereNotNull('shown')
                ->where(static fn (Builder $attempts): Builder => $attempts->whereNull('shown_until')->orWhere('shown_until', '>', now()))
                ->orderBy('sent_at')->orderBy('id')->paginate($perPage)
            : new Pages(items: [], total: 0, perPage: $perPage);
    }

    /** The customer holds a number that stays open at the gateway until its own end, whoever asks. */
    public function canNobodyEnd(PaymentAttempt $attempt): bool
    {
        return $this->nobodyEnds->isHeld(attempt: $attempt);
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
     * @param bool $knowingItIsOpen the employee was told that it can still be paid at the gateway
     * @return bool false where it answered now, and nothing had to be ended
     * @throws DomainException with a key to translate
     */
    public function end(PaymentAttempt $attempt, string $because, int $adminId, bool $knowingItIsOpen): bool
    {
        try {
            $this->ends->end(attemptId: $attempt->id, because: $because, by: $adminId, knowingItIsOpen: $knowingItIsOpen);
        } catch (DomainException $refused) {
            if ($refused->getMessage() !== self::STILL_OPEN && $attempt->fresh()->state !== $attempt->state) {
                return false;
            }
            throw $refused;
        }
        $this->audit->record(
            action: 'payments.attempt_ended_by_hand',
            subject: ['type' => 'payment_attempt', 'id' => $attempt->id],
            before: ['state' => $attempt->state->value],
            after: ['state' => PaymentState::CANCELLED->value, 'because' => $because, 'knowing_it_is_open' => $knowingItIsOpen],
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
