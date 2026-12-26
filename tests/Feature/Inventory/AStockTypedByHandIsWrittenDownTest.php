<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryLocation;
use App\Models\Product;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\Marketplace\WarehouseService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Pos\PosTillTestCase;
use Tests\Support\BuildsInventoryHolds;

/**
 * A stock typed over the one that stands leaves a line in the ledger, whoever types it, and never goes below the units orders were promised.
 */
final class AStockTypedByHandIsWrittenDownTest extends PosTillTestCase
{
    use BuildsInventoryHolds;

    private const PRODUCT = 70;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInventoryTables();
        DB::table('inventory_locations')->updateOrInsert(['id' => 1], ['code' => 'OWN', 'name' => 'Shelf', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_PLATFORM, 'is_active' => 1]);
        if (!Schema::hasColumn('sellers', 'free_delivery_over_amount')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->double('free_delivery_over_amount')->default(0));
        }
        (require database_path('migrations/2025_06_26_233404_add_stock_limit_to_sellers_table.php'))->up();
        (require database_path('migrations/2024_10_01_131352_create_restock_products_table.php'))->up();
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['the platform' => [self::ADMIN_TILL], 'a seller' => [self::VENDOR_TILL]];
    }

    #[DataProvider('panels')]
    public function test_a_count_over_the_one_that_stands_is_a_movement_with_its_difference(string $panel): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $panel);

        $this->type(panel: $panel, stock: 4);
        $this->type(panel: $panel, stock: 4);

        $this->assertSame(4, $this->shelf());
        $line = DB::table('stock_movements')->sole();
        $this->assertSame(['adjustment', -6, 4, 'count_correction'], [$line->type, (int) $line->qty_change, (int) $line->balance_after, $line->reason]);
        $this->assertSame($panel === self::ADMIN_TILL ? ['admin', 1, null] : ['seller', self::SELLER_ID, self::SELLER_ID], [$line->created_by_type, (int) $line->created_by, $line->seller_id]);
    }

    #[DataProvider('panels')]
    public function test_a_count_below_what_is_promised_to_orders_is_refused(string $panel): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $panel);
        $this->hold(product: self::PRODUCT, quantity: 3);

        $this->type(panel: $panel, stock: 2);
        $this->assertSame(10, $this->shelf());
        $this->assertSame(0, DB::table('stock_movements')->count());

        $this->type(panel: $panel, stock: 3);
        $this->assertSame(3, $this->shelf());
    }

    public function test_a_variant_keeps_the_units_that_are_promised_of_it(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::VENDOR_TILL, variation: json_encode([['type' => 'S', 'price' => 5, 'sku' => 's', 'qty' => 5], ['type' => 'M', 'price' => 5, 'sku' => 'm', 'qty' => 5]]));
        $this->hold(product: self::PRODUCT, quantity: 2, variant: 'S');

        $counts = ['type' => ['S', 'M'], 'price_S' => 5, 'price_M' => 5, 'sku_S' => 's', 'sku_M' => 'm'];
        $this->type(panel: self::VENDOR_TILL, stock: 10, more: $counts + ['qty_S' => 1, 'qty_M' => 9]);
        $this->assertSame(5, json_decode(DB::table('products')->value('variation'), true)[0]['qty']);

        $this->type(panel: self::VENDOR_TILL, stock: 11, more: $counts + ['qty_S' => 2, 'qty_M' => 9]);
        $this->assertSame([11, 2], [$this->shelf(), json_decode(DB::table('products')->value('variation'), true)[0]['qty']]);
    }

    public function test_the_edit_form_of_a_product_is_judged_the_same(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10);
        $this->hold(product: self::PRODUCT, quantity: 3);
        $judge = fn (int $stock): ?string => app(ShelfCountedByHand::class)->refusalOfTheForm(product: Product::findOrFail(self::PRODUCT), form: request()->merge(['product_type' => 'physical', 'current_stock' => $stock]));

        $this->assertSame(ShelfCountedByHand::BELOW_WHAT_IS_HELD, $judge(2));
        $this->assertNull($judge(3));
        $this->assertNull($judge(40));
    }

    public function test_the_stock_a_product_is_listed_with_is_its_first_line(): void
    {
        $row = ['name' => 'New', 'slug' => 'new', 'added_by' => 'seller', 'user_id' => self::SELLER_ID, 'unit_price' => 5, 'variation' => '[]'];
        Product::query()->create($row + ['product_type' => 'physical', 'current_stock' => 12]);
        Product::query()->create(['slug' => 'file', 'product_type' => 'digital', 'current_stock' => 999999999] + $row);

        $line = DB::table('stock_movements')->sole();
        $this->assertSame(['receipt', 12, 12, self::SELLER_ID], [$line->type, (int) $line->qty_change, (int) $line->balance_after, (int) $line->seller_id]);
    }

    public function test_a_transfer_between_warehouses_is_a_line_that_moves_no_total(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10);
        Schema::create('warehouses', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('warehouse_stock', static function (Blueprint $table): void {
            $table->id();
            $table->integer('warehouse_id');
            $table->integer('product_id');
            $table->integer('quantity');
            $table->timestamps();
        });
        DB::table('warehouses')->insert([['id' => 1, 'name' => 'Riyadh'], ['id' => 2, 'name' => 'Jeddah']]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 1, 'product_id' => self::PRODUCT, 'quantity' => 6]);

        $this->assertTrue(app(WarehouseService::class)->transfer(fromWarehouseId: 1, toWarehouseId: 2, productId: self::PRODUCT, qty: 4, by: 1)['ok']);

        $line = DB::table('stock_movements')->sole();
        $this->assertSame(['transfer', 0, 10, '4: Riyadh > Jeddah'], [$line->type, (int) $line->qty_change, (int) $line->balance_after, $line->note]);
    }

    /** @param array<string, mixed> $more */
    private function type(string $panel, int $stock, array $more = []): TestResponse
    {
        return $this->actingAtTill($panel)->post("/{$panel}/products/update-quantity", ['product_id' => self::PRODUCT, 'current_stock' => $stock] + $more)->assertRedirect();
    }

    private function shelf(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock');
    }
}
