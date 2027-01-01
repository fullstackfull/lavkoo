<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\EngineTables;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Pages;

/**
 * Money to give back that a gateway cannot send, or of which it never said what became. Nothing is sent from here: a person gives it back elsewhere, or looks
 * at the gateway, and writes down what happened. An employee who is kept to some markets sees and closes those of theirs.
 */
final class RefundsForAPerson
{
    private const WAITING = [RefundState::CLAIMED, RefundState::UNKNOWN];

    public function __construct(private readonly GivesMoneyBack $gives, private readonly EngineTables $tables, private readonly AuditLogger $audit)
    {
    }

    /** @return LengthAwarePaginator<PaymentAttemptRefund> those that wait longest first */
    public function inSight(int $perPage): LengthAwarePaginator
    {
        return $this->tables->has('payment_attempt_refunds')
            ? $this->ofTheMarketsHeld()->whereIn('state', self::WAITING)->with('attempt')->orderBy('created_at')->orderBy('id')->paginate($perPage)
            : new Pages(items: [], total: 0, perPage: $perPage);
    }

    public function find(string $id): ?PaymentAttemptRefund
    {
        return $this->tables->has('payment_attempt_refunds') ? $this->ofTheMarketsHeld()->with('attempt')->find($id) : null;
    }

    public function mayClose(PaymentAttemptRefund $refund): bool
    {
        return PaymentPanelPermissionService::canIn(permission: PaymentPanelPermissionService::REFUND, markets: [$refund->attempt->market]);
    }

    /**
     * Where the gateway can be asked about one it left open, it is asked once more first.
     *
     * @return bool false where it answered now, and nothing had to be written
     * @throws DomainException with a key to translate
     */
    public function close(PaymentAttemptRefund $refund, bool $wasGivenBack, string $evidence, int $adminId): bool
    {
        $before = $refund->state;
        if ($before === RefundState::UNKNOWN && $this->gives->read(refund: $refund)->refresh()->state !== $before) {
            return false;
        }

        $closed = $before === RefundState::CLAIMED
            ? $this->gives->settleClaim(refund: $refund, wasGivenBack: $wasGivenBack, evidence: $evidence, by: $adminId)
            : $this->gives->say(refund: $refund, wasGivenBack: $wasGivenBack, evidence: $evidence, by: $adminId);
        $this->audit->record(
            action: 'payments.refund_closed_by_hand',
            subject: ['type' => 'payment_attempt_refund', 'id' => $refund->id],
            before: ['state' => $before->value],
            after: ['state' => $closed->state->value, 'evidence' => $evidence],
            country: $refund->attempt->market,
        );

        return true;
    }

    /** @return Builder<PaymentAttemptRefund> */
    private function ofTheMarketsHeld(): Builder
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return PaymentAttemptRefund::query()->when($held !== null, static fn (Builder $refunds): Builder => $refunds
            ->whereIn('attempt_id', PaymentAttempt::query()->whereIn('market', $held)->select('id')));
    }
}
