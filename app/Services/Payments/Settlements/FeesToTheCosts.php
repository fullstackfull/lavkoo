<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementItem;
use App\Services\OperationalCosts\Contributors\PaymentFeeContributor;
use App\Services\OperationalCosts\Support\OperationalCostsSwitch;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;

/** Brings the running costs of an order up to date when a statement said what its payment really cost. Days whose books are closed are left as they are. */
final class FeesToTheCosts
{
    public function __construct(
        private readonly SettlementSwitches $switches,
        private readonly OrdersOfAPayment $orders,
        private readonly SaleDocumentReader $documents,
        private readonly PaymentFeeContributor $contributor,
        private readonly MoneyOfPayments $money,
    ) {
    }

    /** @param list<int> $items */
    public function refresh(array $items): void
    {
        if ($items === [] || !$this->switches->tellTheCosts() || !OperationalCostsSwitch::enabled()) {
            return;
        }
        $orders = PaymentSettlementItem::query()->ofLiveMoney()->with(['profile', 'parent'])->whereIn('id', $items)->lazyById()
            ->reject(fn (PaymentSettlementItem $item): bool => $this->money->isClosed(profile: $item->profile, day: $item->happened_on->toDateString()))
            ->flatMap(fn (PaymentSettlementItem $item): array => $this->orders->of($item)->keys()->all())->unique();

        foreach ($orders as $order) {
            $document = $this->documents->forOrder((int) $order);
            if ($document !== null) {
                $this->contributor->contribute($document);
            }
        }
    }
}
