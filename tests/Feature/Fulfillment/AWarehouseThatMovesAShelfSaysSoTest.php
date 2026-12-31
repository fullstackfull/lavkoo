<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Events\ProductStockMoved;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\InventorySyncService;
use App\Services\Fulfillment\ProductProviderAssignmentService;
use App\Services\Marketplace\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

/** A figure of a warehouse and a sheet of goods are written without the model, and are told like every other movement of a shelf: once it stands, and only when it is another. */
class AWarehouseThatMovesAShelfSaysSoTest extends FulfillmentTestCase
{
    /** @var list<array{0: int, 1: int, 2: int}> */
    private array $heard = [];

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(ProductStockMoved::class, function (ProductStockMoved $moved): void {
            $this->heard[] = [$moved->productId, $moved->before, $moved->after];
        });
    }

    public function test_a_figure_of_the_warehouse_is_told_only_when_it_is_another(): void
    {
        $this->mapped(product: 1, stock: 5, provider: ProviderCode::M5azn);
        $this->mapped(product: 2, stock: 5, provider: ProviderCode::TorodPoint);
        $sync = app(InventorySyncService::class);

        foreach ([9, 9] as $figure) {
            $sync->apply(ProviderCode::M5azn, ['EXT-1' => $figure]);
            $sync->applyToAssignedProducts(ProviderCode::TorodPoint, ['EXT-2' => $figure - 6]);
        }

        $this->assertSame([[1, 5, 9], [2, 5, 3]], $this->heard);
    }

    public function test_a_product_that_leaves_its_warehouse_is_told_to_be_empty(): void
    {
        $this->mapped(product: 3, stock: 12, provider: ProviderCode::TorodPoint);

        app(ProductProviderAssignmentService::class)->assign(3, 'default', 'admin', 1);

        $this->assertSame([[3, 12, 0]], $this->heard);
    }

    public function test_a_write_that_is_taken_back_tells_nothing(): void
    {
        $this->mapped(product: 4, stock: 5, provider: ProviderCode::M5azn);

        try {
            DB::transaction(function (): void {
                app(InventorySyncService::class)->apply(ProviderCode::M5azn, ['EXT-4' => 1]);
                throw new RuntimeException('the round failed');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->heard);
    }

    public function test_a_sheet_of_goods_tells_what_it_put_on_the_shelf(): void
    {
        $this->makeProduct(5, overrides: ['current_stock' => 40]);
        $this->makeProduct(6, overrides: ['current_stock' => 0]);

        app(InventoryService::class)->recordWhatAnImportBrought(productIds: [5, 6]);

        $this->assertSame([[5, 0, 40]], $this->heard);
    }

    private function mapped(int $product, int $stock, ProviderCode $provider): void
    {
        $this->makeProduct($product, $provider, ['current_stock' => $stock]);
        ProviderProductMapping::create([
            'provider' => $provider->value, 'product_id' => $product, 'variant_key' => '', 'external_id' => 'EXT-' . $product, 'external_variant_id' => '', 'status' => MappingStatus::Approved,
        ]);
    }
}
