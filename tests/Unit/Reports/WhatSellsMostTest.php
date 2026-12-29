<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\WhatSellsMost;
use PHPUnit\Framework\TestCase;

class WhatSellsMostTest extends TestCase
{
    public function test_goods_that_sold_alike_stand_in_one_order_whatever_order_the_database_gave_them_in(): void
    {
        $sold = static fn (int $id, int $pieces): array => ['id' => $id, 'orderDetails' => [['delivered_quantity' => $pieces]]];
        $goods = collect([$sold(2, 1), $sold(9, 0), $sold(3, 1), $sold(1, 4)]);
        $order = static fn (iterable $lines): array => array_map(static fn (array $line): int => $line['product']['id'], WhatSellsMost::of(products: collect($lines)));

        $this->assertSame([1, 3, 2], $order($goods));
        $this->assertSame([1, 3, 2], $order($goods->reverse()));
        $this->assertSame([100.0, 25.0, 25.0], array_column(WhatSellsMost::of(products: $goods), 'share'));
    }
}
