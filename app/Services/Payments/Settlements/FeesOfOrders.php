<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\FeeOfAnOrder;
use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Support\Collection;

/**
 * What the gateways took for an order, from the settlement of its payments: the figure of the statement where there is one, and the estimate that was frozen
 * with the payment where there is none. The two are never added up for one payment. The tax on a fee is left out: what becomes of it is a decision of tax.
 */
class FeesOfOrders
{
    public function __construct(private readonly SettlementSwitches $switches, private readonly OrdersOfAPayment $orders)
    {
    }

    /** Null where this part has nothing to say of the order, and the contract of the gateway answers as it always did. */
    public function of(int $order): ?FeeOfAnOrder
    {
        $payments = $this->switches->tellTheCosts() ? $this->orders->collectedFor($order) : collect();
        $payments = $payments->filter(static fn (PaymentSettlementItem $item): bool => $item->profile_id !== null);
        $currencies = $payments->pluck('settled_currency')->unique();
        if ($payments->isEmpty() || $currencies->count() !== 1 || $currencies->first() === null) {
            return null;
        }

        $sum = Money::zero();
        $isReal = true;
        $inputs = [];
        foreach ($payments as $payment) {
            $movements = collect([$payment])->merge($payment->children);
            $fees = $movements->map(fn (PaymentSettlementItem $item): ?array => $this->feeOf($item));
            if ($fees->contains(null)) {
                return new FeeOfAnOrder(amount: null, currency: (string) $currencies->first(), isReal: false, inputs: ['payment' => $payment->id]);
            }
            $whole = Money::sum($fees->pluck('fee'));
            $amounts = $this->orders->of($payment);
            $sum = $sum->plus($amounts->count() > 1 ? $whole->allocate($amounts->all())[$order] : $whole);
            $isReal = $isReal && !$fees->contains('is_real', false);
            $inputs[] = ['payment' => $payment->id, 'whole_fee' => $whole->toStorage(), 'orders' => max(1, $amounts->count()), 'lines' => $fees->pluck('lines')->flatten()->all()];
        }

        return new FeeOfAnOrder(amount: $sum->round(), currency: (string) $currencies->first(), isReal: $isReal, inputs: ['payments' => $inputs]);
    }

    /** @return array{fee: Money, is_real: bool, lines: list<int>}|null */
    private function feeOf(PaymentSettlementItem $item): ?array
    {
        $stated = $item->ties->filter(static fn (PaymentSettlementTie $tie): bool => $tie->in_force !== null && $tie->repeats === null && $tie->currency === $item->settled_currency);
        if ($stated->contains('kind', $item->kind->mainLine()) && $this->hasAFee($stated)) {
            return ['fee' => Money::sum($stated->filter(static fn (PaymentSettlementTie $tie): bool => $tie->kind->isFee())->pluck('amount'))->negated(), 'is_real' => true, 'lines' => $stated->pluck('id')->all()];
        }

        return $item->expected_fee === null ? null : ['fee' => Money::of($item->expected_fee), 'is_real' => false, 'lines' => []];
    }

    /** @param Collection<int, PaymentSettlementTie> $stated */
    private function hasAFee(Collection $stated): bool
    {
        return $stated->contains(static fn (PaymentSettlementTie $tie): bool => $tie->kind->isFee() || $tie->kind === LineKind::FeeTax);
    }
}
