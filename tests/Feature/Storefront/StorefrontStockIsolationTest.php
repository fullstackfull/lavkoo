<?php

namespace Tests\Feature\Storefront;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\Order;
use App\Models\User;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * C-16 and H1-07: a real checkout takes its units off the product row of the market it was placed in, and a foreign delivery address
 * moves none of that.
 *
 * Why a new file for something the design appears to give for free: each country has its own product row (GCC-02/03), so separate
 * figures follow from the row — but only as long as every writer keys on the product's ID. Two copies of one product SHARE a code and
 * a barcode, which is exactly what a writer that reached for the SKU would find, and an unqualified `where('code', ...)` updates both
 * rows at once. {@see StorefrontInventoryIsolationTest} already drives the provider sync, the channel hold, the pool, the reservation
 * and the outbox row across such a pair; what it does not do is PLACE AN ORDER — its `storeOrder()` inserts the rows a checkout would
 * have written. So the one writer that takes stock from a customer, {@see OrderManager::generateOrder}, had no twin test at all, and
 * neither did the writer that gives it back on a return
 * ({@see OrderManager::getStockUpdateOnOrderStatusChange}).
 *
 * The world here is the real one: the real pipeline tables, the real `products.storefront_country` migration, the real order writer,
 * the real restock path and the real ownership snapshotter. Only the courier is absent, because no snapshot needs one to be written.
 *
 * The foreign-destination half (H1-07) asks the same question from the other end. A cross-border order is SOLD in its source market
 * and merely DELIVERED abroad, so the destination country must not reach back into which row was debited, who sold the line, or what
 * the line's frozen ownership says. {@see CrossBorderOwnershipTest} pins the order's market and selling company for such an order;
 * these cases pin the three facts underneath it, against a real placement rather than an inserted order.
 *
 * TEETH, each measured on MariaDB 10.11.14 by breaking the writer and restoring it:
 *
 *   - keying the checkout's two decrements in `OrderManager::addOrderDetailsData` on `code` instead of `id` -> 4 red (both twins
 *     lose the units, and the conditional decrement's affected-row count stops meaning what it says);
 *   - keying the restock in `OrderManager::getStockUpdateOnOrderStatusChange` on `code` -> 2 red;
 *   - making `OrderItemOwnershipSnapshotter::marketOf()` answer the destination country instead of the product's market -> 1 red.
 *
 * ENGINES: 6 tests / 22 assertions green on SQLite and on MariaDB 10.11.14 (`-c phpunit.mysql.xml`), which is where the market
 * column's `ascii_bin` collation and the conditional decrement's affected-row count are real.
 */
class StorefrontStockIsolationTest extends ApiAddressTestCase
{
    /** The two copies of one product. Same code, same barcode, different markets: what a SKU-keyed writer would join back together. */
    private const SOURCE_MARKET_PRODUCT = 601;

    private const OTHER_MARKET_PRODUCT = 602;

    private const SOURCE_MARKET = 'SA';

    private const OTHER_MARKET = 'KW';

    private const SHARED_CODE = 'SKU-TWIN';

    private const SHARED_BARCODE = 'BC-TWIN';

    private const STOCK = 12;

    private const SELLER = 7;

    /** The order writer's own price, so the money of the order is not what these cases are about. */
    private const PRICE = 100.0;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->runTheMarketAndFulfilmentMigrations();

        if (!Schema::hasColumn('carts', 'variations')) {
            Schema::table('carts', static function (Blueprint $table): void {
                $table->longText('variations')->nullable();
            });
        }

        $this->giveTheProductsTheirSharedCodes();
        $this->giveTheLinesTheirStockClaim();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries.' . self::OTHER_MARKET . '.active' => true,
            ProductCodeScope::FLAG => true,
        ]);

        $this->customer = $this->makeCustomer();
        $this->twoCopiesOfOneProduct();
    }

    /**
     * The real migrations, not an inferred table: the market column's collation is the whole point of it on a real engine, and the
     * ownership snapshot's own market column is dormant until its own migration runs.
     */
    private function runTheMarketAndFulfilmentMigrations(): void
    {
        FulfillmentSchema::flush();

        foreach ([
            '2026_11_25_100000_add_storefront_country_to_products.php',
            '2026_11_05_100000_create_provider_fulfillment_tables.php',
            '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
            '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        config([
            'fulfillment.enabled' => true,
            'fulfillment.external_writes_enabled' => false,
            'fulfillment.currency' => 'SAR',
        ]);
    }

    /**
     * `code` and `barcode` are the two columns these cases turn on, and the checkout harness's inferred `products` table omits both.
     * They are added here rather than to the shared harness: a twin pair that does NOT share a SKU would make every case below pass
     * for the wrong reason, so the columns belong with the test that needs them to mean something.
     */
    private function giveTheProductsTheirSharedCodes(): void
    {
        foreach (['code', 'barcode'] as $column) {
            if (!Schema::hasColumn('products', $column)) {
                Schema::table('products', static function (Blueprint $table) use ($column): void {
                    $table->string($column)->nullable();
                });
            }
        }
    }

    /**
     * `order_details.is_stock_decreased` is the claim on a line's units and the idempotency guard of the restock path, so the return
     * cases cannot run without it. Spelled as `2021_04_17_134848_add_column_to_order_details_stock` declares it — one boolean
     * defaulting to 1 — rather than required from the file, which declares a NAMED class and cannot be loaded twice in one process.
     */
    private function giveTheLinesTheirStockClaim(): void
    {
        if (!Schema::hasColumn('order_details', 'is_stock_decreased')) {
            Schema::table('order_details', static function (Blueprint $table): void {
                $table->boolean('is_stock_decreased')->default(1);
            });
        }
    }

    private function twoCopiesOfOneProduct(): void
    {
        DB::table('sellers')->insertOrIgnore(['id' => self::SELLER, 'f_name' => 'Hana', 'status' => 'approved']);

        foreach ([self::SOURCE_MARKET_PRODUCT => self::SOURCE_MARKET, self::OTHER_MARKET_PRODUCT => self::OTHER_MARKET] as $id => $market) {
            DB::table('products')->insert([
                'id' => $id, 'name' => 'Paracetamol', 'added_by' => 'seller', 'user_id' => self::SELLER, 'variation' => '[]',
                'code' => self::SHARED_CODE, 'barcode' => self::SHARED_BARCODE, 'unit_price' => self::PRICE,
                'current_stock' => self::STOCK, 'storefront_country' => $market,
            ]);
        }
    }

    private function stockOf(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('current_stock');
    }

    private function addCartLine(int $productId, int $quantity): void
    {
        DB::table('carts')->insert([
            'customer_id' => $this->customer->id, 'is_guest' => false, 'cart_group_id' => 'twin-' . $this->customer->id,
            'product_id' => $productId, 'quantity' => $quantity, 'price' => self::PRICE, 'seller_id' => self::SELLER,
            'seller_is' => 'seller', 'variations' => json_encode([]), 'is_checked' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The order as the customer checkout writes it, delivered to `$destination` as the address book spells a country. */
    private function placeOrderDeliveredTo(string $destination): int
    {
        request()->merge(['user' => $this->customer]);
        request()->setUserResolver(fn () => $this->customer);
        $address = $this->makeLegacyAddress($this->customer->id, overrides: ['country' => $destination]);

        $orderIds = OrderManager::generateOrder(data: [
            'is_guest' => 0, 'customer_id' => $this->customer->id, 'order_status' => 'confirmed', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'transaction_ref' => '', 'requestObj' => request(), 'address_id' => $address->id,
            'enforce_address_rules' => false,
        ]);

        $this->assertCount(1, $orderIds, 'the checkout wrote one order');

        return (int) $orderIds[0];
    }

    // ------------------------------------------------------------------ C-16: the checkout and the return

    public function test_an_order_placed_in_one_market_takes_its_units_off_that_markets_row_only(): void
    {
        $this->addCartLine(productId: self::OTHER_MARKET_PRODUCT, quantity: 3);

        $this->placeOrderDeliveredTo('Kuwait');

        $this->assertSame(self::STOCK - 3, $this->stockOf(self::OTHER_MARKET_PRODUCT), 'the market that sold it paid for it');
        $this->assertSame(
            self::STOCK,
            $this->stockOf(self::SOURCE_MARKET_PRODUCT),
            'the twin shares the code and the barcode and sold nothing: its shelf is untouched',
        );
    }

    public function test_returning_that_order_puts_the_units_back_on_the_same_row_only(): void
    {
        $this->addCartLine(productId: self::OTHER_MARKET_PRODUCT, quantity: 3);
        $orderId = $this->placeOrderDeliveredTo('Kuwait');

        OrderManager::getStockUpdateOnOrderStatusChange(Order::with('details')->findOrFail($orderId), 'returned');

        $this->assertSame(self::STOCK, $this->stockOf(self::OTHER_MARKET_PRODUCT), 'what left the shelf came back to it');
        $this->assertSame(self::STOCK, $this->stockOf(self::SOURCE_MARKET_PRODUCT), 'and the twin was given nothing it never lost');
    }

    public function test_a_cancellation_and_a_reopening_move_one_markets_shelf_and_never_the_twins(): void
    {
        $this->addCartLine(productId: self::OTHER_MARKET_PRODUCT, quantity: 2);
        $orderId = $this->placeOrderDeliveredTo('Kuwait');
        $order = Order::with('details')->findOrFail($orderId);

        OrderManager::getStockUpdateOnOrderStatusChange($order, 'canceled');
        OrderManager::getStockUpdateOnOrderStatusChange($order->fresh('details'), 'confirmed');

        $this->assertSame(self::STOCK - 2, $this->stockOf(self::OTHER_MARKET_PRODUCT), 'put back and taken again, on one row');
        $this->assertSame(self::STOCK, $this->stockOf(self::SOURCE_MARKET_PRODUCT));
    }

    // ------------------------------------------------------------------ H1-07: the foreign destination

    public function test_a_foreign_destination_address_does_not_move_which_row_is_debited(): void
    {
        $this->addCartLine(productId: self::SOURCE_MARKET_PRODUCT, quantity: 4);

        $this->placeOrderDeliveredTo('Kuwait');

        $this->assertSame(
            self::STOCK - 4,
            $this->stockOf(self::SOURCE_MARKET_PRODUCT),
            'the source market sold it, so the source market\'s shelf pays for it however far the parcel goes',
        );
        $this->assertSame(
            self::STOCK,
            $this->stockOf(self::OTHER_MARKET_PRODUCT),
            'the destination country has its own copy of this product and the order did not reach for it',
        );
    }

    public function test_a_foreign_destination_address_leaves_the_line_with_the_sellers_own_product(): void
    {
        $this->addCartLine(productId: self::SOURCE_MARKET_PRODUCT, quantity: 1);

        $orderId = $this->placeOrderDeliveredTo('Kuwait');

        $line = DB::table('order_details')->where('order_id', $orderId)->first();

        $this->assertSame(self::SOURCE_MARKET_PRODUCT, (int) $line->product_id, 'the line names the row that was debited');
        $this->assertSame(self::SELLER, (int) $line->seller_id, 'and the seller of the source market\'s product, not one of the destination');
        $this->assertSame(
            self::SOURCE_MARKET_PRODUCT,
            (int) (json_decode((string) $line->product_details, true)['id'] ?? 0),
            'the frozen copy of the product on the line is the source market\'s row and not its twin',
        );
        $this->assertArrayNotHasKey(
            'storefront_country',
            json_decode((string) $line->product_details, true),
            'said out loud rather than asserted the other way round: `Product::$hidden` keeps the market out of every array form of a '
            . 'product, so a line is tied to its market through `product_id` and nothing else — which is exactly why the id is the only '
            . 'safe key for a stock writer',
        );
    }

    public function test_a_foreign_destination_address_leaves_the_provider_snapshot_naming_the_source_markets_product(): void
    {
        DB::table('products')->where('id', self::SOURCE_MARKET_PRODUCT)->update(['fulfillment_provider' => ProviderCode::TorodPoint->value]);
        $this->addCartLine(productId: self::SOURCE_MARKET_PRODUCT, quantity: 1);

        $orderId = $this->placeOrderDeliveredTo('Kuwait');

        $snapshots = DB::table('provider_fulfillment_items')->where('order_id', $orderId)->get();

        $this->assertCount(1, $snapshots, 'the provider-owned line froze one snapshot');
        $this->assertSame(self::SOURCE_MARKET_PRODUCT, (int) $snapshots[0]->product_id);
        $this->assertSame(
            self::SOURCE_MARKET,
            (string) $snapshots[0]->storefront_country,
            'the frozen record says where the line was SOLD; the destination is the order\'s own address copy and stays there',
        );
        $this->assertSame(
            self::SHARED_CODE,
            (string) (json_decode((string) $snapshots[0]->snapshot, true)['product']['code'] ?? ''),
            'the shared code is recorded as the product\'s own, which is why the id is what every writer must key on',
        );
    }
}
