<?php

namespace Tests\Feature\Inventory;

use App\Events\ProductStockMoved;
use App\Models\Product;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\SellerWebhookDispatcher;
use App\Services\Refund\RefundClaims;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Pos\PosTillTestCase;

/** A sale, a correction or a status that is written without the model is told to the seller's own system like one that is saved on a form. */
final class TheSellersSystemHearsOfEveryWriterTest extends PosTillTestCase
{
    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', static fn (Blueprint $table) => $table->decimal('free_delivery_over_amount', 40, 20)->default(0));
        (require database_path('migrations/2025_06_26_233404_add_stock_limit_to_sellers_table.php'))->up();
        DB::table('sellers')->where('id', self::SELLER_ID)->update(['stock_limit' => 5]);
        $dispatcher = $this->mock(SellerWebhookDispatcher::class);
        $dispatcher->shouldReceive('isAwaited')->andReturn(true);
        $dispatcher->shouldReceive('dispatch')->andReturnUsing(function (mixed $seller, string $event, array $payload): void {
            $this->told[] = [$event, $payload];
        });
    }

    public function test_a_shelf_that_falls_below_its_line_is_told_once_whoever_took_the_units(): void
    {
        $this->shelfProduct(id: 70, stock: 8, till: self::VENDOR_TILL);

        app(InventoryService::class)->takeForSale(productId: 70, quantity: 4);
        app(InventoryService::class)->adjust(productId: 70, delta: -1, reason: 'loss');

        $this->assertSame([['product.stock_low', 4, 8]], array_map(static fn (array $one): array => [$one[0], $one[1]['current_stock'], $one[1]['previous_stock']], $this->told));
    }

    public function test_units_an_order_gives_back_or_an_edit_takes_are_told_as_one_movement(): void
    {
        $this->shelfProduct(id: 71, stock: 3, till: self::VENDOR_TILL);
        $before = Product::withoutGlobalScopes()->find(71);
        DB::table('products')->where('id', 71)->update(['current_stock' => 9]);
        $heard = [];
        Event::listen(ProductStockMoved::class, static function (ProductStockMoved $moved) use (&$heard): void {
            $heard[] = [$moved->before, $moved->after];
        });

        app(InventoryService::class)->recordWhatAStatusMoved(before: $before, orderId: 1, units: 6, status: 'canceled');
        DB::table('products')->where('id', 71)->update(['current_stock' => 4]);
        app(InventoryService::class)->recordWhatAnEditMoved(productId: 71, orderId: 1, units: -5);

        $this->assertSame([[3, 9], [9, 4]], $heard);
        $this->assertSame([4], array_column(array_column($this->told, 1), 'current_stock'));
    }

    public function test_an_order_that_is_claimed_for_a_status_is_told(): void
    {
        DB::table('orders')->insert(['id' => 100_001, 'order_status' => 'confirmed', 'seller_is' => 'seller', 'seller_id' => self::SELLER_ID]);

        app(RefundClaims::class)->claimOrderStatus(orderId: 100_001, status: 'delivered', readAs: 'confirmed');

        $this->assertSame([['order.status_changed', ['order_id' => 100_001, 'order_status' => 'delivered', 'previous_status' => 'confirmed']]], $this->told);
    }
}
