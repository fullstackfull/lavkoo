<?php

namespace App\Services\Staff;

use App\Exceptions\AuditLineNotWrittenException;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * An action that changes who may do what, carried out so that it cannot happen untraceably (G-14, third criterion).
 *
 * This writes NO line of its own. The platform already has one way of recording who changed a panel account or a role --
 * `AuditTrailObserver` on the model, and `AuditedBuilder` for the writes that raise no model event -- and a second line per action would
 * be noise in a trail somebody reads to answer a question. What was missing is not the line: it is that the line could silently fail.
 * `AuditLogger::record()` swallows a failure on purpose, because a missing note is better than a rolled-back payout. A permission change
 * runs the other way round.
 *
 * So this does two things and no more:
 *
 * - it opens a TRANSACTION, because Laravel fires `updated` after the row is written and not inside one, so a throw from the trail would
 *   otherwise leave the change standing;
 * - it marks the trail fail-closed for the length of the action (`AuditLogger::whileLinesAreRequired`), so a line that cannot be written
 *   throws `AuditLineNotWrittenException`, the transaction takes the change back, and the caller is told by name.
 *
 * Nothing here catches. An exception from the WRITE keeps its own name and still rolls the transaction back: calling a validation error or
 * a dead connection "the audit line could not be written" would send whoever reads it looking in the wrong place.
 *
 * While `gcc.staff.sensitive_actions.recorded` is off -- which is how it ships -- this is the write and nothing else: no transaction is
 * opened and the trail behaves exactly as it does today, swallowing a failure and recording what it already records.
 *
 * A MONEY action is the same mechanism with its own switch and its own reason, which {@see performMoneyAction()} sets out: there the line is
 * written whatever the switch says, and the switch decides only whether a line that failed may stop the money.
 */
final class SensitiveAdminAction
{
    public function isRecorded(): bool
    {
        return (bool) config('gcc.staff.sensitive_actions.recorded', false);
    }

    /** Whether a MONEY action may not proceed without its line. Its own switch, because it is its own decision: see {@see performMoneyAction()}. */
    public function isRequiredForMoney(): bool
    {
        return (bool) config('gcc.staff.sensitive_actions.money_required', false);
    }

    /**
     * @template TResult
     * @param callable(): TResult $write the change itself
     * @return TResult
     *
     * @throws AuditLineNotWrittenException when a line could not be written; the change is taken back first
     */
    public function perform(callable $write): mixed
    {
        return $this->carry(required: $this->isRecorded(), write: $write);
    }

    /**
     * A MONEY action -- a refund settled, a payout released, a seller's earnings adjusted -- carried out with its own switch.
     *
     * These are the actions `AuditLogger::record()` was written for: it swallows a failure because a missing note is better than a refund
     * rolled back for want of one, and **that trade is the operator's to make and not the code's.** So the LINE is unconditional -- a money
     * action that left no line at all is the gap, and a line written through `record()` costs nothing it could refuse -- and only the
     * REFUSAL sits behind `gcc.staff.sensitive_actions.money_required`, which ships off. With it on, the action and its line are one
     * transaction and a line that cannot be written takes the money movement back with it.
     *
     * @template TResult
     * @param callable(): TResult $write the money movement, which writes its own line inside
     * @return TResult
     *
     * @throws AuditLineNotWrittenException when the line could not be written and the switch says the action may not proceed without it
     */
    public function performMoneyAction(callable $write): mixed
    {
        return $this->carry(required: $this->isRequiredForMoney(), write: $write);
    }

    /**
     * The same, for a write that reaches an audited record from the panel AND from a customer's own path.
     *
     * A coupon is rewritten by an administrator and its usage counter is moved by a customer placing an order; both are
     * `Coupon::save()`. The trail is answering "who decided this" about the first and about nothing at all in the second, and refusing a
     * CHECKOUT because a line could not be written would turn a logging problem into lost sales. So the mark is taken only while a panel
     * account is signed in, and a customer's path keeps today's behaviour whatever the switch says.
     *
     * Asked of the guard rather than of the audit line, because the line is written after the decision to take the mark has been made.
     *
     * @template TResult
     * @param callable(): TResult $write the change itself
     * @return TResult
     *
     * @throws AuditLineNotWrittenException when an administrator's change could not be recorded; the change is taken back first
     */
    public function performWhenAnAdministratorIsActing(callable $write): mixed
    {
        return $this->carry(required: $this->isRecorded() && auth('admin')->check(), write: $write);
    }

    /**
     * @template TResult
     * @param callable(): TResult $write
     * @return TResult
     */
    private function carry(bool $required, callable $write): mixed
    {
        if (!$required) {
            return $write();
        }

        return DB::transaction(static fn (): mixed => AuditLogger::whileLinesAreRequired($write));
    }

    /**
     * The same, for an action the trail would otherwise say NOTHING about.
     *
     * `perform()` is enough where the platform already records the action -- a model write the observer watches -- and all that was missing
     * was that the line could fail silently. Some sensitive actions raise no model event at all: emptying a table is
     * `DB::table($name)->delete()`, so there is no model, no event, no line, and nothing for a fail-closed mark to fail about. Such a
     * caller hands its own line over and it is written INSIDE the transaction and inside the mark, so a line that cannot be written takes
     * the action back with it.
     *
     * `$record` is not called at all while the switch is off, which is what keeps a host that has never migrated `audit_logs` working
     * exactly as it does today -- `recordOrFail()` on such a host throws by design, and an action that started refusing because a note
     * could not be taken would be a switch that is not off.
     *
     * @template TResult
     * @param callable(): TResult $write the change itself
     * @param callable(TResult): void $record writes the line, through `AuditLogger::recordOrFail()`
     * @return TResult
     *
     * @throws AuditLineNotWrittenException|\RuntimeException when a line could not be written; the change is taken back first
     */
    public function performAndRecord(callable $write, callable $record): mixed
    {
        return $this->perform(function () use ($write, $record): mixed {
            $result = $write();

            if ($this->isRecorded()) {
                $record($result);
            }

            return $result;
        });
    }
}
