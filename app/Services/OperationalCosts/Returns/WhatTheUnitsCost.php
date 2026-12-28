<?php

namespace App\Services\OperationalCosts\Returns;

use App\Models\ExternalOrderLine;
use App\Models\InventoryCostConsumption;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/**
 * What the units of the lines had cost when they left the stock, read from what was taken from the cost layers for them. It is what a unit put back brings back with it, and what a
 * unit written off leaves in the profit. The cost of ONE unit is told only when every unit of the line left at the same one: units of two purchases have two, and no mean is made.
 */
class WhatTheUnitsCost
{
    /**
     * @param Collection<int, ExternalOrderLine> $lines
     * @return array<int, array{units: int, total: Money, each: ?Money, currency: string}> by line id; a line whose cost was never recognised is not among them
     */
    public function of(Collection $lines): array
    {
        return InventoryCostConsumption::query()->where('consumer_type', 'channel_order_line')->whereIn('consumer_id', $lines->modelKeys())->whereNull('reversed_at')->get()
            ->groupBy('consumer_id')
            ->filter(static fn (Collection $taken): bool => $taken->pluck('currency')->unique()->count() === 1)
            ->map(static function (Collection $taken): array {
                $costs = $taken->map(static fn (InventoryCostConsumption $one): string => Money::of($one->unit_cost)->plus($one->landed_unit_cost ?? 0)->toScale(6))->unique();

                return [
                    'units' => (int) $taken->sum('quantity'),
                    'total' => Money::sum($taken->map(static fn (InventoryCostConsumption $one): Money => Money::of($one->total_cost))),
                    'each' => $costs->count() === 1 ? Money::of($costs->first()) : null,
                    'currency' => (string) $taken->first()->currency,
                ];
            })->all();
    }
}
