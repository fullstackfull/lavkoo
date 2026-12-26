<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PlatformAdmin\PlatformAdminTestCase;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\DoesDailyManagement;

/**
 * Two operators who saw the same price, or the same stock, and change it at the same moment (F-048): one of them does, and the other is told that it changed.
 *
 * The first is held right after their act has taken the product to write it, and the second sends theirs while the first is held there. Needs a real MySQL or MariaDB:
 * SQLite in memory is private to one process, so there is nobody to race.
 */
class PlatformProductFiguresConcurrencyTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    /** The processes of a race read the money of the market from the configuration of the application, which counts two decimals. */
    private const SEEN = ['price' => '5.00', 'discount' => '0.00', 'discount_type' => 'flat'];

    private const HOLD_MICROSECONDS = 900000;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two acts cannot race.');
        }

        Storage::fake('public');
        $this->buildDailyManagementWorld();
    }

    /** @return array<string, array{0: string, 1: list<array<string, mixed>>, 2: string, 3: string, 4: float}> */
    public static function changes(): array
    {
        return [
            'the price' => ['price', [['price' => '4.25', 'seen' => self::SEEN], ['price' => '3.50', 'seen' => self::SEEN]], 'product_price_changed', 'unit_price', 4.25],
            'the stock' => ['stock', [['stock' => 15], ['stock' => 30]], 'product_stock_changed', 'current_stock', 15.0],
        ];
    }

    /** @param list<array<string, mixed>> $changes */
    #[DataProvider('changes')]
    public function test_the_second_of_two_who_saw_the_same_is_told_that_it_changed(string $what, array $changes, string $refusal, string $column, float $left): void
    {
        $act = "own_products.{$what}";
        $body = $this->requestOfTheAct($act)['body'];
        $path = self::PREFIX . '/own-products/' . self::OWN_PRODUCT . "/{$what}?market=" . self::MANAGED_MARKET;

        $reports = ConcurrentRunner::run('platform_admin.act', [
            ['path' => $path, 'body' => $changes[0] + $body, 'token' => $this->operator()['token'], 'reads' => 'products', 'reads_to_write' => true, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['path' => $path, 'body' => $changes[1] + $body, 'token' => $this->operator()['token'], 'after' => 'the-first-act-has-read-what-it-replaces'],
        ]);

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
        $this->assertSame([200, 409], array_map(static fn (array $report): int => (int) ($report['result']['status'] ?? 0), $reports), json_encode($reports));
        $this->assertSame($refusal, $reports[1]['result']['body']['errors'][0]['code']);
        $this->assertSame($left, (float) DB::table('products')->where('id', self::OWN_PRODUCT)->value($column));
    }
}
