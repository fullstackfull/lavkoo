<?php

namespace App\Services\Admin\Reports;

use Illuminate\Database\Eloquent\Builder;

/**
 * What the shop earned, totalled one currency at a time.
 *
 * The shop's earning is four sums over three tables: the delivered seller orders give `order_amount` and `shipping_cost`
 * and `admin_commission`, the delivered orders carried by a seller's own courier give a second `shipping_cost`, and the
 * paid refunds a seller bore give `amount`. Adding them across six markets adds riyals to dinars, which is the same defect
 * the order and expense summary documents had, and it is answered the same way: by the owner-register decision §3.7, A
 * BLOCK PER CURRENCY.
 *
 * The grouped answer and the ungrouped one are accumulated by the SAME four sums -- the only thing not shared is the
 * addition -- so the two cannot drift. On the default reading this returns exactly one block whose currency is null, with
 * the figure the card has always shown, so nothing moves until the setting does. Saudi has one currency and therefore one
 * block.
 *
 * It is handed builders that are already filtered by date and by seller and carry NO select of their own: the sums belong
 * here, in one place, rather than once in the caller for the plain total and again here for the grouped one.
 */
class WhatTheStoreEarnedInBlocks
{
    public function __construct(private readonly HowATotalOverManyCurrenciesIsPrinted $printing)
    {
    }

    /**
     * @return array<int, array{currency_code: ?string, currency_rate: float|string|null, total_store_earning: float}>
     */
    public function blocks(Builder $sellerOrders, Builder $courierOrders, Builder $sellerRefunds): array
    {
        if (!$this->printing->aBlockPerCurrency()) {
            return [[
                'currency_code' => null,
                'currency_rate' => null,
                'total_store_earning' => $this->earningFrom(
                    sellerOrders: $this->sellerOrderSums(builder: $sellerOrders)->first(),
                    courierOrders: $this->courierOrderSums(builder: $courierOrders)->first(),
                    sellerRefunds: $this->refundSums(builder: $sellerRefunds)->first(),
                ),
            ]];
        }

        return $this->blocksFromRows(
            sellerOrderRows: $this->sellerOrderSums(builder: $sellerOrders)->get()->all(),
            courierOrderRows: $this->courierOrderSums(builder: $courierOrders)->get()->all(),
            refundRows: $this->refundSums(builder: $sellerRefunds)->get()->all(),
        );
    }

    /**
     * The grouping and the arithmetic, with no database in them: three lists of summed rows, each row carrying its own
     * `currency_code` and `currency_rate`, become one block per currency. Separated from `blocks()` so that what can be
     * wrong -- which rows are added to which block, and in what order the blocks are read -- is provable on its own, while
     * `blocks()` is three `selectRaw` calls whose shape is visible at a glance.
     *
     * @param array<int, object> $sellerOrderRows
     * @param array<int, object> $courierOrderRows
     * @param array<int, object> $refundRows
     * @return array<int, array{currency_code: ?string, currency_rate: float|null, total_store_earning: float}>
     */
    public function blocksFromRows(array $sellerOrderRows, array $courierOrderRows, array $refundRows): array
    {
        $byBlock = [];
        foreach ($sellerOrderRows as $row) {
            $byBlock[$this->blockKeyOf(row: $row)]['seller_orders'] = $row;
        }
        foreach ($courierOrderRows as $row) {
            $byBlock[$this->blockKeyOf(row: $row)]['courier_orders'] = $row;
        }
        foreach ($refundRows as $row) {
            $byBlock[$this->blockKeyOf(row: $row)]['seller_refunds'] = $row;
        }
        ksort($byBlock);

        $blocks = [];
        foreach ($byBlock as $key => $parts) {
            [$code, $rate] = $this->codeAndRateOf(key: $key);
            $blocks[] = [
                'currency_code' => $code,
                'currency_rate' => $rate,
                'total_store_earning' => $this->earningFrom(
                    sellerOrders: $parts['seller_orders'] ?? null,
                    courierOrders: $parts['courier_orders'] ?? null,
                    sellerRefunds: $parts['seller_refunds'] ?? null,
                ),
            ];
        }

        return $blocks ?: [['currency_code' => null, 'currency_rate' => null, 'total_store_earning' => 0.0]];
    }

    private function sellerOrderSums(Builder $builder): Builder
    {
        return $this->grouped(builder: $builder)
            ->selectRaw('(sum(order_amount) - sum(shipping_cost)) as earn_from_order, sum(admin_commission) as admin_commission');
    }

    private function courierOrderSums(Builder $builder): Builder
    {
        return $this->grouped(builder: $builder)->selectRaw('sum(shipping_cost) as shipping_earn');
    }

    private function refundSums(Builder $builder): Builder
    {
        return $this->grouped(builder: $builder)->selectRaw('sum(amount) as refund_amount');
    }

    private function grouped(Builder $builder): Builder
    {
        if (!$this->printing->aBlockPerCurrency()) {
            return $builder;
        }

        return $builder->addSelect('currency_code', 'currency_rate')->groupBy('currency_code', 'currency_rate');
    }

    private function earningFrom(?object $sellerOrders, ?object $courierOrders, ?object $sellerRefunds): float
    {
        return (float) ($sellerOrders->earn_from_order ?? 0)
            + (float) ($courierOrders->shipping_earn ?? 0)
            - (float) ($sellerOrders->admin_commission ?? 0)
            - (float) ($sellerRefunds->refund_amount ?? 0);
    }

    private function blockKeyOf(object $row): string
    {
        $code = is_string($row->currency_code ?? null) && $row->currency_code !== '' ? $row->currency_code : null;
        $rate = $row->currency_rate ?? null;

        return $code === null ? '2|' : '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : '');
    }

    /** @return array{0: ?string, 1: float|null} */
    private function codeAndRateOf(string $key): array
    {
        if ($key === '2|') {
            return [null, null];
        }
        [, $code, $rate] = explode('|', $key, 3);

        return [$code, $rate === '' ? null : (float) $rate];
    }
}
