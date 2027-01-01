<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Enums\Odoo\TaxKind;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/** The tax that goes back with a refund that was paid, by the treatment its line was sold under. */
class RefundTaxes
{
    public const TYPE = 'refund';

    private const PAID = 'refunded';

    public function __construct(private readonly TaxDesk $desk, private readonly TaxDays $days)
    {
    }

    /** @return Collection<int, OdooTaxDecision> empty while the refund is not paid or its line was never asked about */
    public function correct(RefundRequest $refund): Collection
    {
        $order = Order::query()->find($refund->order_id);
        if ($order?->legal_entity_id === null || $refund->status !== self::PAID) {
            return collect();
        }
        $entityId = (int) $order->legal_entity_id;
        $line = (string) $refund->order_details_id;
        $sold = OdooTaxDecision::query()
            ->standing()
            ->ofDocument($entityId, OrderTaxes::TYPE, (string) $order->id)
            ->where('ref_line', $line)
            ->where('tax_kind', TaxKind::Consumption->value)
            ->whereNull('corrects_id')
            ->first();
        if ($sold === null) {
            return collect();
        }

        return $this->desk->giveBack(
            legalEntityId: $entityId,
            original: new LocalRef(type: OrderTaxes::TYPE, id: (string) $order->id, line: $line),
            correction: new LocalRef(type: self::TYPE, id: (string) $refund->id, line: $line),
            amount: $this->onTheSideItWasPricedOn(sold: $sold, given: Money::of(orderAmount(order: $order, amount: $refund->amount))),
            taxDate: (string) $this->days->inTheTimeOf(country: (string) LegalEntity::query()->whereKey($entityId)->value('country'), moment: $refund->updated_at),
        );
    }

    /**
     * A refund gives back money with its tax. A price written without tax is a part of that money, in the proportion the line was sold in: by the tax
     * the customer was charged, because that is what is in the money, and not by the tax that was decided.
     */
    private function onTheSideItWasPricedOn(OdooTaxDecision $sold, Money $given): string
    {
        $decimals = (int) $sold->decimals;
        $priced = Money::of((string) $sold->priced);
        $paid = $sold->price_includes_tax === false ? $priced->plus((string) ($sold->charged_tax ?? $sold->tax ?? '0')) : $priced;

        return ($paid->isZero() ? $given : $given->times($priced)->dividedBy($paid, scale: 24))->toScale($decimals);
    }
}
