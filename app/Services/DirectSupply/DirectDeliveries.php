<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Models\DirectDelivery;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** The way of the goods from the supplier to the customer and back, with their cost. It is added to and never changed, and no unit of it ever enters our stock or a cost layer. */
class DirectDeliveries
{
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const RETURNED = 'returned';

    /** What can only happen to units another thing happened to before. */
    private const COMES_AFTER = [self::DELIVERED => self::SHIPPED, self::RETURNED => self::DELIVERED];

    public function __construct(
        private readonly SupplierClaims $claims,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param string $reference names this one happening (a parcel, a return): told again under the same name, it changes nothing */
    public function tell(DirectOrderLine $line, string $kind, string $quantity, string $reference, string $toldBy, ?int $adminId, ?CarbonInterface $happenedAt = null, ?string $trackingNumber = null, ?string $carrier = null): DirectDelivery
    {
        $units = Money::of($quantity);
        if (!in_array($kind, [self::SHIPPED, self::DELIVERED, self::RETURNED], true) || !$units->isPositive() || trim($reference) === '') {
            throw new SupplyRefusal('delivery_not_understood');
        }
        $onceKey = OnceKey::of('direct-delivery', $line->id, $kind, $reference);

        return DB::transaction(function () use ($line, $kind, $units, $reference, $toldBy, $adminId, $happenedAt, $trackingNumber, $carrier, $onceKey): DirectDelivery {
            $order = DirectOrder::query()->lockForUpdate()->findOrFail($line->direct_order_id);
            $told = DirectDelivery::query()->where('once_key', $onceKey)->first();
            if ($told !== null) {
                return $told;
            }
            if (DirectOrderState::from($order->state)->isBeforeTheRequest() || $order->state === DirectOrderState::CalledOff->value) {
                throw new SupplyRefusal('not_at_this_stage');
            }
            $held = DirectOrderLine::query()->lockForUpdate()->findOrFail($line->id);
            $most = isset(self::COMES_AFTER[$kind]) ? self::unitsOf($held, self::COMES_AFTER[$kind]) : Money::of($held->quantity)->minus($held->quantity_called_off);
            if (self::unitsOf($held, $kind)->plus($units)->compareTo($most) > 0) {
                throw new SupplyRefusal('more_units_than_there_are');
            }
            $delivery = DirectDelivery::create([
                'direct_order_line_id' => $held->id, 'once_key' => $onceKey, 'kind' => $kind, 'quantity' => $units->toStorage(), 'unit_cost' => $held->unit_cost, 'currency' => $held->currency,
                'tracking_number' => $trackingNumber, 'reference' => trim($reference), 'told_by' => $toldBy, 'happened_at' => $happenedAt ?? now(), 'created_by' => $adminId,
            ]);
            if ($kind === self::RETURNED) {
                $this->claims->open(line: $held, reason: SupplierClaims::RETURNED, quantity: $units->toStorage(), reference: $reference, adminId: $adminId);
            }
            $order->forceFill(array_filter(['tracking_number' => $trackingNumber, 'carrier' => $carrier]) + ['state' => $this->stateOf($order)->value])->save();
            $this->audit->record(action: 'direct_supply.goods_' . $kind, subject: $order, context: ['direct_order_line_id' => $held->id, 'quantity' => $units->toStorage(), 'reference' => $reference, 'told_by' => $toldBy]);

            return $delivery;
        }, attempts: 3);
    }

    public static function unitsOf(DirectOrderLine $line, string $kind): Money
    {
        return Money::sum(DirectDelivery::query()->where('direct_order_line_id', $line->id)->where('kind', $kind)->pluck('quantity'));
    }

    private function stateOf(DirectOrder $order): DirectOrderState
    {
        $open = $shipped = $delivered = Money::zero();
        foreach ($order->lines()->get() as $line) {
            $open = $open->plus($line->quantity)->minus($line->quantity_called_off);
            $shipped = $shipped->plus(self::unitsOf($line, self::SHIPPED));
            $delivered = $delivered->plus(self::unitsOf($line, self::DELIVERED));
        }

        return match (true) {
            $open->isPositive() && $delivered->compareTo($open) >= 0 => DirectOrderState::Delivered,
            $open->isPositive() && $shipped->compareTo($open) >= 0 => DirectOrderState::Shipped,
            default => DirectOrderState::from($order->state),
        };
    }
}
