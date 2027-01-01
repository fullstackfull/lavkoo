<?php

namespace App\Services\Marketplace\Buying;

use App\Services\Platform\Policy;

/** The rule the suggested orders follow, as it is set in the stock policy of the panel. */
final class BuyingRule
{
    public const SWITCH = 'the_shop_suggests_what_to_order';

    public const SWITCH_FOR_SELLERS = 'sellers_see_what_to_order';

    /** The page of the panel, which the search leads nobody to while the switch is off. */
    public const PAGE = 'admin/marketplace/purchase-orders/suggested';

    public function __construct(private readonly Policy $policy)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->policy->get(self::SWITCH);
    }

    public function isOnForSellers(): bool
    {
        return $this->isOn() && (bool) $this->policy->get(self::SWITCH_FOR_SELLERS);
    }

    public function coverDays(): int
    {
        return $this->policy->int('buying_cover_days');
    }

    public function deliveryDays(): int
    {
        return $this->policy->int('buying_delivery_days');
    }

    public function reserveDays(): int
    {
        return $this->policy->int('buying_reserve_days');
    }

    /** How fast one kind sells, or null while too little is known of it. The last month speaks before the last three, as soon as it says enough by itself. */
    public function paceOf(int $soldLately, int $daysLately, int $sold, int $days): ?float
    {
        return match (true) {
            $this->saysEnough(sold: $soldLately, days: $daysLately) => $soldLately / $daysLately,
            $this->saysEnough(sold: $sold, days: $days) => $sold / $days,
            default => null,
        };
    }

    public function saysEnough(int $sold, int $days): bool
    {
        return $sold >= $this->policy->int('buying_least_sold') && $days >= $this->policy->int('buying_least_days');
    }
}
