<?php

namespace App\Services\Wholesale;

use App\Contracts\Repositories\WholesaleRepositoryInterface;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\RowsByCurrency;
use App\Services\Staff\StaffCountryScope;

/** What was sold to each group and what the same goods would have come to at the prices of everybody, in the money the orders were sold in and never added across two. */
final readonly class WholesaleReport
{
    public function __construct(private WholesaleRepositoryInterface $wholesale, private StaffCountryScope $staff)
    {
    }

    /**
     * @return list<array{currency_code: ?string, currency_rate: mixed, paid: float, at_public_prices: float, less: float, orders: int, units: int, groups: list<array{name: string, orders: int, units: int, paid: float, at_public_prices: float, less: float, part: float|int}>}>
     */
    public function of(ReportWindow $window, ?int $sellerId = null): array
    {
        $rows = $this->wholesale->sold(from: $window->from->toDateTimeString(), until: $window->to->toDateTimeString(), countries: $this->staff->boundCountries(), sellerId: $sellerId)->get();

        return $rows->isEmpty() ? [] : array_map(static function (array $money): array {
            $groups = collect($money['rows'])->map(static fn (object $row): array => [
                'name' => (string) $row->group_name,
                'orders' => (int) $row->orders,
                'units' => (int) $row->units,
                'paid' => (float) $row->paid,
                'at_public_prices' => (float) $row->at_public_prices,
                'less' => (float) $row->at_public_prices - (float) $row->paid,
                'part' => $row->at_public_prices > 0 ? round($row->paid / $row->at_public_prices * 100, 1) : 0,
            ])->sortByDesc('paid')->values();

            return [
                'currency_code' => $money['currency_code'],
                'currency_rate' => $money['currency_rate'],
                'groups' => $groups->all(),
            ] + collect(['paid', 'at_public_prices', 'less', 'orders', 'units'])->mapWithKeys(static fn (string $figure): array => [$figure => $groups->sum($figure)])->all();
        }, RowsByCurrency::groupsOf(rows: $rows));
    }
}
