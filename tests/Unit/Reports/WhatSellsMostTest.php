<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\WhatSellsMost;
use PHPUnit\Framework\TestCase;

class WhatSellsMostTest extends TestCase
{
    public function test_the_pieces_of_all_currencies_are_one_count_and_the_first_is_the_measure(): void
    {
        $goods = collect([
            $this->sold(id: 1, pieces: [3, 2]),
            $this->sold(id: 2, pieces: [20]),
            $this->sold(id: 3, pieces: [0]),
            $this->sold(id: 4, pieces: []),
            $this->sold(id: 5, pieces: [10]),
        ]);

        $most = WhatSellsMost::of(products: $goods, many: 2);

        $this->assertSame([2, 5], array_map(static fn (array $line): int => $line['product']['id'], $most));
        $this->assertSame([20, 10], array_column($most, 'pieces'));
        $this->assertSame([100.0, 50.0], array_column($most, 'share'));
        $this->assertSame([2, 5, 1], array_map(static fn (array $line): int => $line['product']['id'], WhatSellsMost::of(products: $goods)));
        $this->assertSame([], WhatSellsMost::of(products: collect()));
    }

    /** @param list<int> $pieces */
    private function sold(int $id, array $pieces): array
    {
        return ['id' => $id, 'orderDetails' => array_map(static fn (int $piece): array => ['delivered_quantity' => $piece], $pieces)];
    }
}
