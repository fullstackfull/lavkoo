<?php

namespace App\Services\Fulfillment\Stock;

use App\Models\InventoryLocation;
use App\Models\StockPlaceRule;
use Carbon\CarbonInterface;

/**
 * The units of one thing that stand in one place, each in one state: together they are what stands there. What is arriving stands nowhere yet and is beside it.
 * Null is "not known", and never zero.
 */
final readonly class GoodsAtAPlace
{
    public ?int $available;
    public int $held;
    public int $returned;
    public int $damaged;
    public int $expired;
    public int $stopped;

    public function __construct(
        public InventoryLocation $place,
        public ?StockPlaceRule $rule,
        public ?int $standing,
        int $held,
        int $returned,
        int $damaged,
        int $expired,
        int $calledBackOrTooShort,
        public int $arriving,
        public ?CarbonInterface $readAt,
        public bool $isOld,
    ) {
        $left = $standing ?? 0;
        $take = static function (int $units) use (&$left): int {
            $taken = min($left, max(0, $units));
            $left -= $taken;

            return $taken;
        };
        $this->held = $standing === null ? $held : $take($held);
        $this->returned = $standing === null ? $returned : $take($returned);
        $this->damaged = $standing === null ? $damaged : $take($damaged);
        $this->expired = $standing === null ? $expired : $take($expired);
        $this->stopped = $take($this->stopsTheSale() ? $left : $calledBackOrTooShort);
        $this->available = $standing === null ? null : $left;
    }

    /** The count is older than the shop trusts it, and the shop said that the sale then stops. */
    public function stopsTheSale(): bool
    {
        return $this->isOld && (bool) $this->rule?->stops_when_old;
    }

    public function isAnImage(): bool
    {
        return $this->rule?->image_of_location_id !== null;
    }

    public function goodsOf(): string
    {
        return (string) $this->rule?->goods_of;
    }
}
