<?php

namespace App\Services\Reports;

use App\Models\OrderTransaction;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Dashboard\DashboardPeriod;
use Illuminate\Support\Collection;

/**
 * How what a shop keeps of its settled orders came to be: what its customers paid, what the platform and the riders took of it, and what the platform
 * added for the discounts it bears itself. What stays is the shop's net income as the lines of the report say it ({@see TransactionReportService::getNetIncomes()});
 * the part the platform made up is what lies between the two, so the parts always come to that figure. Once for each currency, never one sum of several.
 */
final class WhatStaysWithAShop
{
    private const PARTS = ['paid', 'made_up', 'commission', 'delivery', 'riders', 'stays', 'tax'];

    public function __construct(
        private readonly TransactionReportService $lines,
        private readonly TotalsInCurrencyBlocks   $totals,
        private readonly WhatWasSoldOverTime      $overTime,
    )
    {
    }

    /**
     * @param Collection<int, OrderTransaction> $settlements those of the report, already narrowed to the shop that reads it
     * @return array{blocks: list<array{currency_code: ?string, currency_rate: float|int|string|null, sums: array<string, float>, settled: int}>, overTime: array}
     */
    public function of(Collection $settlements, DashboardPeriod $period): array
    {
        $kept = $this->each(settlements: $settlements);

        return [
            'blocks' => $this->inBlocks(kept: $kept),
            'overTime' => $this->overTime->ofRead(
                orders: array_map(static fn (array $one): object => (object) $one, $kept),
                period: $period,
                amountOf: static fn (object $one): float => $one->stays,
            ),
        ];
    }

    private function inBlocks(array $kept): array
    {
        $groups = $this->totals->areKeptApartIn(table: 'orders')
            ? TotalsInCurrencyBlocks::groupsOf(rows: $kept)
            : [['currency_code' => null, 'currency_rate' => null, 'rows' => $kept]];

        return array_values(array_map(static fn (array $sameMoney): array => [
            'currency_code' => $sameMoney['currency_code'],
            'currency_rate' => $sameMoney['currency_rate'],
            'sums' => array_combine(self::PARTS, array_map(static fn (string $part): float => round((float) collect($sameMoney['rows'])->sum($part), 4), self::PARTS)),
            'settled' => count($sameMoney['rows']),
        ], $groups ?: [['currency_code' => null, 'currency_rate' => null, 'rows' => []]]));
    }

    /** @return list<array<string, mixed>> */
    private function each(Collection $settlements): array
    {
        $settlements = $settlements->filter(static fn (OrderTransaction $settlement): bool => $settlement->order !== null)->values();
        $lines = array_values($this->lines->getOrderTransactionListFormatedData($settlements));

        return $settlements->map(static function (OrderTransaction $settlement, int $place) use ($lines): array {
            $order = $settlement->order;
            $line = $lines[$place];
            $isCarriedByThePlatform = $order->shipping_responsibility === 'inhouse_shipping' && !($order->is_shipping_free && $order->free_delivery_bearer === 'admin');
            $isCarriedByItsOwnRider = $order->shipping_responsibility === 'sellerwise_shipping' && (empty($order->delivery_type) || $order->delivery_type === 'self_delivery');
            $taken = [
                'commission' => (float) $line['admin_commission'],
                'delivery' => $isCarriedByThePlatform ? (float) $order->shipping_cost : 0.0,
                'riders' => $isCarriedByItsOwnRider ? (float) $order->deliveryman_charge : 0.0,
            ];
            $paid = (float) $settlement->order_amount;
            $stays = (float) $line['vendor_net_income'];

            return [
                'currency_code' => $order->currency_code,
                'currency_rate' => $order->currency_rate,
                'created_at' => $settlement->created_at,
                'paid' => $paid,
                ...$taken,
                'made_up' => $stays - $paid + array_sum($taken),
                'stays' => $stays,
                'tax' => (float) $line['tax'],
            ];
        })->all();
    }
}
