<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\StandingOfAPayment;
use App\Services\Payments\Settlements\Enums\Fact;
use Illuminate\Support\Collection;

/** Reads where payments stand, many at a time. It works nothing out from an amount alone and writes nothing. */
final class StandingOfPayments
{
    public function __construct(private readonly OdooOfAPayment $odoo)
    {
    }

    /** @param Collection<int, PaymentSettlementItem> $items @return array<int, StandingOfAPayment> by the id of the payment */
    public function of(Collection $items): array
    {
        $items->loadMissing(['ties', 'shares']);

        return $items->mapWithKeys(fn (PaymentSettlementItem $item): array => [$item->id => $this->standing($item)])->all();
    }

    private function standing(PaymentSettlementItem $item): StandingOfAPayment
    {
        $lines = $item->ties->filter(static fn (PaymentSettlementTie $tie): bool => $tie->in_force !== null && $tie->repeats === null && $tie->currency === ($item->settled_currency ?? $item->paid_currency));
        $isStated = $lines->contains('kind', $item->kind->mainLine());
        $real = $isStated ? Money::sum($lines->pluck('amount')) : null;
        $transferred = Money::sum($item->shares->pluck('amount'));
        $received = $item->shares->contains('arrived', null) ? null : Money::sum($item->shares->pluck('arrived'));
        [$isInOdoo, $reference] = $this->odoo->of($item);

        return new StandingOfAPayment(
            item: $item,
            expected: Money::ofNullable($item->expected_net),
            real: $real,
            held: Money::sum($lines->filter(static fn (PaymentSettlementTie $tie): bool => $tie->kind->isHeldMoney())->pluck('amount'))->negated(),
            transferred: $transferred,
            received: $received,
            isPaid: Fact::Yes,
            isTransferred: $this->howMuch(part: $transferred, whole: $real),
            isReceived: $received === null ? Fact::Part : $this->howMuch(part: $received, whole: $real),
            isInOdoo: $isInOdoo,
            odooReference: $reference,
        );
    }

    private function howMuch(Money $part, ?Money $whole): Fact
    {
        return match (true) {
            $part->isZero() => Fact::NotYet,
            $whole !== null && $part->equals($whole) => Fact::Yes,
            default => Fact::Part,
        };
    }
}
