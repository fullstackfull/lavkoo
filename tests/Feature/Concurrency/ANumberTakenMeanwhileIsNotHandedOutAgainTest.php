<?php

namespace Tests\Feature\Concurrency;

use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsPosSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * The number of an order made after this checkout began is taken, though a plain read of this checkout does not see that order: handing it out again
 * ended the last step of a purchase in an error page.
 */
class ANumberTakenMeanwhileIsNotHandedOutAgainTest extends TestCase
{
    use BuildsPosSchema;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createPosStoreTables();
    }

    public function test_the_next_number_is_after_an_order_made_since_this_checkout_began(): void
    {
        config(['database.connections.another_checkout' => config('database.connections.' . config('database.default'))]);
        $this->placedBy(connection: config('database.default'), number: 100001);

        $number = DB::transaction(function (): int {
            DB::table('orders')->count();
            $this->placedBy(connection: 'another_checkout', number: 100002);

            return (int) OrderManager::generateNewOrderID();
        });
        DB::purge('another_checkout');

        $this->assertSame(100003, $number);
    }

    private function placedBy(string $connection, int $number): void
    {
        DB::connection($connection)->table('orders')->insert(['id' => $number]);
        DB::connection($connection)->table('order_details')->insert(['order_id' => $number]);
    }
}
