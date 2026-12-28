<?php

namespace Tests\Feature\OperationalCosts;

use App\Models\InventoryCostLayer;
use App\Services\OperationalCosts\Data\LayerReceipt;
use App\Services\OperationalCosts\InventoryCostLayerService;
use App\Services\OperationalCosts\Reports\CostBesidePrice;
use App\Services\OperationalCosts\Reports\GoodsAtCost;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\CreatesOperationalCostData;

/** What a unit cost beside what it sells for (prices are stored in the platform's own unit, 3.75 riyals each here), and the goods in stock nobody told the cost of. */
class GoodsAtCostTest extends AdminPagesTestCase
{
    use CreatesOperationalCostData;

    private function product(int $id, array $more = []): void
    {
        DB::table('products')->insert($more + ['id' => $id, 'name' => 'Test goods ' . $id, 'code' => 'T-' . $id, 'added_by' => 'admin', 'product_type' => 'physical', 'unit_price' => 10, 'purchase_price' => 0, 'current_stock' => 5]);
    }

    private function layer(int $product, string $cost, string $landed = '0', string $variant = ''): InventoryCostLayer
    {
        return app(InventoryCostLayerService::class)->receive(new LayerReceipt(
            locationId: $this->warehouse ??= $this->stockLocation()->id, productId: $product, quantity: 4, unitCost: Money::of($cost), currency: 'SAR', receivedAt: CarbonImmutable::parse('2026-11-01'),
            sourceType: 'purchase_invoice', identity: 'T-' . $product . $variant, sourceRef: 'T', variantKey: $variant, landedUnitCost: Money::of($landed),
        ));
    }

    private ?int $warehouse = null;

    private function beside(InventoryCostLayer $layer): CostBesidePrice
    {
        $goods = app(GoodsAtCost::class);

        return $goods->besideThePrice(layer: $layer, product: $goods->of([$layer])->get($layer->product_id));
    }

    public function test_what_is_left_of_the_price_is_what_the_cost_and_the_way_in_did_not_take(): void
    {
        $this->product(50, ['unit_price' => 8]);

        $beside = $this->beside($this->layer(product: 50, cost: '15', landed: '3'));

        $this->assertSame('12.00', $beside->between()->toScale(2));
        $this->assertSame(['paid' => '50.00', 'way_in' => '10.00', 'asked' => '100.00'], $beside->shares());
        $this->assertFalse($beside->isUnderItsCost());
    }

    public function test_a_price_under_the_cost_is_said_and_the_line_is_as_long_as_the_cost(): void
    {
        $this->product(50, ['unit_price' => 2.4]);

        $beside = $this->beside($this->layer(product: 50, cost: '10', landed: '2'));

        $this->assertTrue($beside->isUnderItsCost());
        $this->assertSame('-3.00', $beside->between()->toScale(2));
        $this->assertSame('75.00', $beside->shares()['asked']);
    }

    public function test_a_variant_is_set_beside_its_own_price_and_without_one_beside_none(): void
    {
        $this->product(50, ['unit_price' => 4, 'variation' => json_encode([['type' => '100ml', 'price' => 8, 'sku' => 'T', 'qty' => 1]])]);

        $this->assertSame('30.00', $this->beside($this->layer(product: 50, cost: '10', variant: '100ml'))->price->toScale(2));
        $this->assertNull($this->beside($this->layer(product: 50, cost: '10', variant: '50ml'))->price);
        $this->assertNull($this->beside($this->layer(product: 51, cost: '10'))->price, 'A product that is gone has no price.');
    }

    public function test_goods_without_a_cost_are_our_own_in_stock_with_no_open_layer_and_no_purchase_price(): void
    {
        $this->product(50);
        $this->product(51, ['current_stock' => 9]);
        $this->product(52, ['purchase_price' => 4]);
        $this->product(53, ['current_stock' => 0]);
        $this->product(54, ['added_by' => 'seller']);
        $this->product(55, ['product_type' => 'digital']);
        $this->product(56);
        $this->layer(product: 56, cost: '3');

        $without = app(GoodsAtCost::class)->withoutACost(first: 1);

        $this->assertSame(2, $without['count']);
        $this->assertSame([51], $without['first']->pluck('id')->all(), 'The one with the most units comes first.');
    }
}
