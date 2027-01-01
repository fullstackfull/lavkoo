<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierCashMovement;
use App\Services\AuditLogger;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\OperationalCosts\Support\Money;

/**
 * The cash a shipping company says it collected and paid over, beside what the parcels were to collect and what the bank of the shop received.
 *
 * Taking the cash of a customer is one thing and paying it to the shop another: neither settles the other, and the cash of a single order is settled only on
 * the sheets of the couriers. A difference stays open until a person writes what proves it.
 */
class CashPaidOver
{
    public function __construct(private readonly AuditLogger $audit, private readonly ChannelMoney $bank)
    {
    }

    /** What should have been there: the cash of the parcels delivered in the period of a report, or the amount that was asked to be paid out. */
    public function due(CarrierCashMovement $movement): ?Money
    {
        if ($movement->kind !== CarrierCashMovement::REPORT) {
            return Money::of($movement->asked ?? $movement->amount);
        }
        if ($movement->period_from === null || $movement->period_until === null) {
            return null;
        }

        return Money::sum(CarrierDesks::parcelsOf($movement->provider, $movement->account_key)->where('payment_mode', 'cod')
            ->when($movement->currency !== null, static fn ($query) => $query->where('currency', $movement->currency))
            ->whereBetween('delivered_at', [$movement->period_from, $movement->period_until])->pluck('cod_amount')->all());
    }

    /** What is missing, or is too much: null while there is nothing to compare with yet. */
    public function difference(CarrierCashMovement $movement): ?Money
    {
        $due = $this->due($movement);
        $came = match (true) {
            $movement->kind === CarrierCashMovement::TRANSFER => $movement->received_amount,
            default => $movement->amount,
        };

        return $due === null || $came === null ? null : $due->minus($came);
    }

    public function isOpen(CarrierCashMovement $movement): bool
    {
        if ($movement->difference_closed_at !== null) {
            return false;
        }
        $difference = $this->difference($movement);

        return $difference === null || !$difference->isZero();
    }

    /** What the company still holds by its own words: what it reported as collected without what it paid over or moved to its credit. Null where it has reported nothing collected: a transfer alone does not say what is left. */
    public function stillHeld(string $provider, string $accountKey, ?string $currency = null): ?Money
    {
        $sums = CarrierCashMovement::query()->ofAccount($provider, $accountKey)
            ->when($currency !== null, static fn ($query) => $query->where(static fn ($same) => $same->whereNull('currency')->orWhere('currency', $currency)))->get()
            ->filter(static fn (CarrierCashMovement $movement): bool => $movement->kind === CarrierCashMovement::REPORT || $movement->status === CarrierCashMovement::COMPLETED)
            ->groupBy('kind')->map(static fn ($same): Money => Money::sum($same->pluck('amount')->all()));

        return ($sums[CarrierCashMovement::REPORT] ?? null)?->minus($sums[CarrierCashMovement::TRANSFER] ?? Money::zero())->minus($sums[CarrierCashMovement::TO_CREDIT] ?? Money::zero());
    }

    /** One line of the bank's own statement, of one transfer. */
    public function writeBankLine(CarrierCashMovement $movement, string $reference, string $amount, string $day, ?int $by): void
    {
        if ($movement->kind !== CarrierCashMovement::TRANSFER) {
            throw new NotDone(translate('only_a_transfer_to_the_bank_has_a_line_there'));
        }
        if ($this->bank->readsTheBank()) {
            throw new NotDone(translate('say_on_the_page_of_the_bank_which_line_was_this_transfer'));
        }
        $isOfAnother = CarrierCashMovement::query()->whereKeyNot($movement->id)->where('received_reference', $reference)->exists();
        if ($isOfAnother) {
            throw new NotDone(translate('this_line_of_the_bank_is_matched_to_another_transfer'));
        }
        $this->received($movement, ['received_reference' => $reference, 'received_amount' => $amount, 'received_day' => $day], $by);
    }

    /** What the lines of the bank show of a transfer now. A transfer no line stands for any more has not arrived. */
    public function readFromTheBank(int $transfer): void
    {
        $movement = CarrierCashMovement::query()->find($transfer);
        if ($movement === null) {
            return;
        }
        $uses = $movement->bankUses()->standing()->with('bankLine')->orderBy('id')->get();
        $last = $uses->pluck('bankLine')->sortBy('booked_on')->last();
        $this->received($movement, [
            'received_reference' => $last === null ? null : mb_substr(($last->reference ?? '') !== '' ? $last->reference : '#' . $last->id, 0, 120),
            'received_amount' => $uses->isEmpty() ? null : Money::sum($uses->pluck('settled')->all())->toStorage(),
            'received_day' => $last?->booked_on,
        ], $uses->last()?->admin_id);
    }

    /** @param array{received_reference: ?string, received_amount: ?string, received_day: mixed} $shown */
    private function received(CarrierCashMovement $movement, array $shown, ?int $by): void
    {
        $before = $movement->only(array_keys($shown));
        $movement->fill($shown + ['difference_proof' => null, 'difference_closed_at' => null, 'difference_closed_by' => null])->save();
        $this->audit->record(action: 'carrier_cash.bank_line', subject: $movement, before: $before, after: $movement->only(array_keys($before)) + ['by' => $by]);
    }

    public function closeDifference(CarrierCashMovement $movement, string $proof, ?int $by): void
    {
        if ($this->difference($movement)?->isZero() ?? true) {
            throw new NotDone(translate('there_is_no_difference_to_close'));
        }
        $movement->fill(['difference_proof' => $proof, 'difference_closed_at' => now(), 'difference_closed_by' => $by])->save();
        $this->audit->record(action: 'carrier_cash.difference_closed', subject: $movement, after: ['proof' => $proof, 'difference' => $this->difference($movement)?->toStorage()]);
    }
}
