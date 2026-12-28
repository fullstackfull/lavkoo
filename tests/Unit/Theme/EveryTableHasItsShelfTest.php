<?php

namespace Tests\Unit\Theme;

use App\Services\Database\ShelvesOfTheDatabase;
use PHPUnit\Framework\TestCase;

/** The page that empties tables shows them by subject. What must not happen: that a table is shown twice, is missing, or stands with the count of another. */
class EveryTableHasItsShelfTest extends TestCase
{
    public function test_every_table_stands_once_with_its_own_count(): void
    {
        $tables = ['orders', 'analytics_events', 'products', 'something_new', 'carts', 'wishlists'];
        $rows = [5, 60, 7, 0, 2, 9];

        $found = [];
        foreach (ShelvesOfTheDatabase::of(tables: $tables, rows: $rows) as $shelf) {
            foreach ($shelf as $number => $one) {
                $this->assertArrayNotHasKey($number, $found);
                $found[$number] = $one;
            }
        }
        ksort($found);

        $this->assertSame($tables, array_column($found, 'table'));
        $this->assertSame($rows, array_column($found, 'rows'));
    }

    public function test_a_table_lies_on_the_shelf_of_its_subject_and_an_unknown_one_on_the_last(): void
    {
        $shelves = ShelvesOfTheDatabase::of(tables: ['order_details', 'seller_wallets', 'sellers', 'something_new'], rows: [1, 1, 1, 1]);

        $this->assertSame(['orders_and_returns', 'payments', 'vendors', 'the_rest'], array_keys($shelves));
    }

    public function test_an_empty_shelf_is_not_shown(): void
    {
        $this->assertSame([], ShelvesOfTheDatabase::of(tables: [], rows: []));
    }
}
