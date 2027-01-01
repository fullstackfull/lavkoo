<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Utils\OrderManager;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OpensOdooScopes;

/** The checkout of the shop as it stands, with an outbox for Odoo that cannot be written to. */
class ASaleGoesOnWithoutItsNoteTest extends ApiAddressTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    private int $notes = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        if (!Schema::hasColumn('carts', 'variations')) {
            Schema::table('carts', static fn (Blueprint $table) => $table->text('variations')->nullable());
        }
        $this->buildOdooEngine();
        $this->assertTrue(app(Installation::class)->isOn());
    }

    /** @return iterable<string, array{0: string}> */
    public static function whatBreaks(): iterable
    {
        yield 'a table that is not there' => ["SQLSTATE[42S02]: Base table or view not found: 1146 Table 'shop.odoo_events' doesn't exist"];
        yield 'a column that is too short' => ["SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'local_version'"];
        yield 'not of the database at all' => [''];
    }

    #[DataProvider('whatBreaks')]
    public function test_the_order_is_placed_when_its_note_fails(string $words): void
    {
        $this->theNoteFailsWith($words);
        Exceptions::fake();

        $this->assertCount(1, $this->placeAnOrder());

        $this->assertGreaterThan(0, $this->notes, 'the note was tried');
        $this->assertSame([1, 1, 7], [DB::table('orders')->count(), DB::table('order_details')->count(), (int) DB::table('products')->where('id', 1)->value('current_stock')]);
        $this->assertNotSame([], Exceptions::reported());
    }

    /** @return iterable<string, array{0: string}> */
    public static function whatTakesTheTransactionAlong(): iterable
    {
        yield 'a deadlock' => ['SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'];
        yield 'a lost connection' => ['SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'];
    }

    #[DataProvider('whatTakesTheTransactionAlong')]
    public function test_what_has_taken_the_order_back_already_is_said_to_whoever_places_it(string $words): void
    {
        $this->placeAnOrder();
        $orderId = (int) DB::table('orders')->value('id');
        $this->theNoteFailsWith($words);
        Exceptions::fake();

        app(RecordsSales::class)->orderMoved(orderId: $orderId);
        $this->assertSame(1, $this->notes);
        $this->assertCount(1, Exceptions::reported());

        $this->expectException(QueryException::class);
        DB::transaction(static fn () => app(RecordsSales::class)->orderMoved(orderId: $orderId));
    }

    private function theNoteFailsWith(string $words): void
    {
        $tried = function () use ($words): never {
            $this->notes++;
            throw $words === '' ? new LogicException('The note could not be made.') : new QueryException('mysql', 'insert ignore into `odoo_events`', [], new PDOException($words));
        };
        $this->app->instance(ShopOutbox::class, new class ($tried) implements ShopOutbox {
            public function __construct(private readonly Closure $tried)
            {
            }

            public function record(ShopEvent $event): void
            {
                ($this->tried)();
            }
        });
    }

    /** @return list<int|string> */
    private function placeAnOrder(): array
    {
        $customer = $this->makeCustomer();
        DB::table('products')->insert(['id' => 1, 'name' => 'Goods', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 10, 'variation' => '[]']);
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => false, 'cart_group_id' => 'group-' . $customer->id . 'c', 'product_id' => 1, 'variations' => '[]', 'quantity' => 3, 'price' => 100,
            'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
        request()->merge(['user' => $customer]);
        request()->setUserResolver(static fn () => $customer);

        return OrderManager::generateOrder(data: [
            'is_guest' => 0, 'customer_id' => $customer->id, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'transaction_ref' => '',
            'requestObj' => request(), 'address_id' => $this->makeLegacyAddress($customer->id)->id,
        ]);
    }
}
