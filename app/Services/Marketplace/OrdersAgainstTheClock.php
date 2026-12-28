<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * The orders that still wait for their shop, by what is left of the time the marketplace gives: enough, little, or none. It asks the clock the shops
 * themselves see, so the marketplace and a shop never disagree about what is late, and it counts the orders of the countries of the employee who reads.
 */
final class OrdersAgainstTheClock
{
    public function __construct(private readonly SlaService $sla, private readonly StaffCountryScope $scope, private readonly Request $request)
    {
    }

    /** @return array{kept: int, close: int, missed: int}|null null where no time is set */
    public function standing(int $minutesCalledSoon): ?array
    {
        $lateBefore = $this->sla->placedUntilForMinutesLeft(minutes: 0);
        $soonBefore = $this->sla->placedUntilForMinutesLeft(minutes: $minutesCalledSoon);
        if ($lateBefore === null || $soonBefore === null || ! Schema::hasTable('orders')) {
            return null;
        }

        $this->scope->readAsTheEmployee(request: $this->request, admin: auth('admin')->user(), subjects: [StaffCountryScope::SUBJECT_ORDERS]);
        $waiting = Order::query()->withOnly([])->where('seller_is', 'seller')->whereIn('order_status', SlaService::AWAITING_SELLER_STATUSES);
        $missed = (clone $waiting)->where('created_at', '<=', $lateBefore)->count();
        $little = (clone $waiting)->where('created_at', '<=', $soonBefore)->count();

        return ['kept' => $waiting->count() - $little, 'close' => $little - $missed, 'missed' => $missed];
    }
}
