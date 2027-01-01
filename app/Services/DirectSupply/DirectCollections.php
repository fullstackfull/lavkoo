<?php

namespace App\Services\DirectSupply;

use App\Models\DirectCollection;
use App\Models\DirectOrder;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/** What a customer paid for goods that a supplier sent, who took it and whether it was handed over. It is told apart from what we owe the supplier and never lowers it by itself. */
class DirectCollections
{
    public const COLLECTED = 'collected';
    public const HANDED_OVER = 'handed_over';
    public const KINDS = [self::COLLECTED, self::HANDED_OVER];
    public const BY = ['shop', 'supplier', 'courier', 'channel'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function tell(DirectOrder $order, string $kind, string $collectedBy, string $amount, string $currency, string $happenedOn, string $reference, ?int $adminId): DirectCollection
    {
        $figure = Money::of($amount);
        if (!in_array($kind, self::KINDS, true) || !in_array($collectedBy, self::BY, true) || trim($reference) === '' || !$figure->isPositive()) {
            throw new SupplyRefusal('money_not_understood');
        }

        return DB::transaction(function () use ($order, $kind, $collectedBy, $figure, $currency, $happenedOn, $reference, $adminId): DirectCollection {
            DirectOrder::query()->lockForUpdate()->findOrFail($order->id);
            $onceKey = OnceKey::of('collection', $order->id, $kind, $collectedBy, $reference);
            $kept = DirectCollection::query()->where('once_key', $onceKey)->first();
            if ($kept !== null) {
                return $figure->equals($kept->amount) ? $kept : throw new SupplyRefusal('reference_holds_another_amount');
            }
            if ($kind === self::HANDED_OVER && $figure->compareTo($this->notHandedOver($order, strtoupper($currency), $collectedBy)) > 0) {
                throw new SupplyRefusal('more_than_was_collected');
            }
            $collection = DirectCollection::create([
                'direct_order_id' => $order->id, 'once_key' => $onceKey, 'kind' => $kind, 'collected_by' => $collectedBy, 'reference' => trim($reference), 'amount' => $figure->toStorage(),
                'currency' => strtoupper($currency), 'happened_on' => $happenedOn, 'created_by' => $adminId,
            ]);
            $this->audit->record(action: 'direct_supply.' . $kind, subject: $collection, context: ['direct_order_id' => $order->id, 'amount' => $collection->amount, 'by' => $adminId]);

            return $collection;
        }, attempts: 3);
    }

    /** What the one who collected still holds. */
    public function notHandedOver(DirectOrder $order, string $currency, string $collectedBy): Money
    {
        $rows = DirectCollection::query()->where('direct_order_id', $order->id)->where('currency', $currency)->where('collected_by', $collectedBy)->get();

        return Money::sum($rows->where('kind', self::COLLECTED)->pluck('amount'))->minus(Money::sum($rows->where('kind', self::HANDED_OVER)->pluck('amount')));
    }
}
