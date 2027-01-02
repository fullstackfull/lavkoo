<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementTie;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what does not agree. One person says why, another agrees to it, and neither step books an entry or moves the figure: a difference that was agreed to
 * is still shown. When the figures change afterwards the agreement was about something else, so a new row is opened beside it.
 */
final class DifferenceBook
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param array<string, mixed> $of whose it is: account, profile, market, company, payment, the day it began */
    public function see(string $about, string $key, DifferenceKind $kind, string $currency, ?Money $expected, ?Money $real, Money $difference, DifferenceState $state, array $of): void
    {
        $inForce = implode(':', [$about, $key, $kind->value]);
        $figures = ['currency' => $currency, 'expected' => $expected?->toStorage(), 'real' => $real?->toStorage(), 'difference' => $difference->toStorage()];
        $row = PaymentSettlementDifference::query()->where('in_force', $inForce)->lockForUpdate()->first();
        if ($row !== null && $this->saysTheSame(row: $row, figures: $figures)) {
            if (in_array($row->state, [DifferenceState::Waiting, DifferenceState::Open, DifferenceState::WithinRounding], true) && $row->state !== $state) {
                $row->update(['state' => $state]);
            }

            return;
        }
        if ($row !== null && in_array($row->state, [DifferenceState::Explained, DifferenceState::Agreed], true)) {
            $row->update(['in_force' => null, 'ended_at' => now()]);
            $row = null;
        }

        $row === null
            ? PaymentSettlementDifference::create($figures + $of + ['about' => $about, 'about_key' => $key, 'kind' => $kind, 'in_force' => $inForce, 'state' => $state])
            : $row->update($figures + ['state' => $state]);
    }

    /** What is there now agrees, so what differed is over. It stays readable. @param list<DifferenceKind> $still kinds that differ even now */
    public function agreeing(string $about, string $key, array $still = []): void
    {
        PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', $about)->where('about_key', $key)
            ->whereNotIn('kind', array_map(static fn (DifferenceKind $kind): string => $kind->value, $still))->get()
            ->each(static fn (PaymentSettlementDifference $row) => $row->update([
                'in_force' => null, 'ended_at' => now(), 'state' => $row->state === DifferenceState::Agreed ? DifferenceState::Agreed : DifferenceState::EndedByEvidence,
            ]));
    }

    /** @throws NotSettled */
    public function explain(PaymentSettlementDifference $difference, DifferenceReason $reason, string $note, ?int $responsible, int $by): void
    {
        $this->move(difference: $difference, from: [DifferenceState::Waiting, DifferenceState::Open, DifferenceState::Explained], action: 'payment_settlement.difference_explained', says: static fn (PaymentSettlementDifference $row): array => [
            'state' => DifferenceState::Explained, 'reason' => $reason, 'note' => mb_substr($note, 0, 500), 'responsible_id' => $responsible ?? $row->responsible_id ?? $by, 'proposed_by' => $by, 'proposed_at' => now(),
        ]);
    }

    /** @throws NotSettled */
    public function follow(PaymentSettlementDifference $difference, int $by): void
    {
        $this->move(difference: $difference, from: [DifferenceState::Waiting, DifferenceState::Open, DifferenceState::Explained], action: 'payment_settlement.difference_followed', says: static fn (): array => ['responsible_id' => $by]);
    }

    /** @throws NotSettled where the same person explained it */
    public function agree(PaymentSettlementDifference $difference, int $by): void
    {
        $this->move(difference: $difference, from: [DifferenceState::Explained], action: 'payment_settlement.difference_agreed', says: static function (PaymentSettlementDifference $row) use ($by): array {
            if (!AnotherPerson::mayApprove(writtenBy: $row->proposed_by, approvedBy: $by)) {
                throw new NotSettled(translate(AnotherPerson::REFUSED));
            }
            if ($row->kind === DifferenceKind::ToldTwice && $row->reason === DifferenceReason::TwoMovements) {
                PaymentSettlementTie::query()->where('item_id', $row->item_id)->whereNotNull('in_force')->whereNotNull('repeats')->update(['repeats' => null]);
            }

            return ['state' => DifferenceState::Agreed, 'approved_by' => $by, 'approved_at' => now()];
        });
    }

    /** @throws NotSettled */
    public function doubt(PaymentSettlementDifference $difference, int $by): void
    {
        $this->move(difference: $difference, from: [DifferenceState::Explained], action: 'payment_settlement.difference_doubted', says: static fn (): array => [
            'state' => DifferenceState::Open, 'reason' => null, 'proposed_by' => null, 'proposed_at' => null,
        ]);
    }

    /** @param list<DifferenceState> $from @param callable(PaymentSettlementDifference): array<string, mixed> $says */
    private function move(PaymentSettlementDifference $difference, array $from, string $action, callable $says): void
    {
        DB::transaction(function () use ($difference, $from, $action, $says): void {
            $row = PaymentSettlementDifference::query()->lockForUpdate()->findOrFail($difference->id);
            if (!in_array($row->state, $from, true) || $row->in_force === null) {
                throw new NotSettled(translate('somebody_was_quicker_look_at_it_again'));
            }
            $row->update($says($row));
            $this->audit->record(action: $action, subject: $row, context: ['difference' => $row->id, 'amount' => $row->difference, 'currency' => $row->currency, 'reason' => $row->reason?->value]
                + ($row->state === DifferenceState::Agreed ? AnotherPerson::inTheAudit(writtenBy: $row->proposed_by, approvedBy: $row->approved_by) : []));
        });
        $difference->refresh();
    }

    /** @param array<string, string|null> $figures */
    private function saysTheSame(PaymentSettlementDifference $row, array $figures): bool
    {
        return $row->currency === $figures['currency'] && collect(['expected', 'real', 'difference'])->every(
            static fn (string $name): bool => ($row->{$name} === null) === ($figures[$name] === null) && ($figures[$name] === null || Money::of($row->{$name})->equals($figures[$name])),
        );
    }
}
