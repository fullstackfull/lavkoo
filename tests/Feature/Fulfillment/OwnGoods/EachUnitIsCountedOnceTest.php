<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Models\Cart;
use App\Models\InventoryLocation;
use App\Models\InventoryLocationBalance;
use App\Models\Product;
use App\Models\StockPlaceRule;
use App\Services\Fulfillment\Stock\GoodsAtAPlace;
use App\Services\Fulfillment\Stock\GoodsInEveryPlace;
use App\Utils\CartManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fulfillment\Oto\CarrierDeskTestCase;

/** A unit stands in one place and in one state; the image of a shelf adds nothing, and a count nobody trusts stops the sale only where the shop says so. */
class EachUnitIsCountedOnceTest extends CarrierDeskTestCase
{
    private InventoryLocation $own;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2027_09_14_100200_create_the_rules_of_the_places_stock_lives_in.php'))->up();
        $this->product(1);
        InventoryLocation::query()->delete();
        $this->own = $this->shelf('own-warehouse', InventoryLocation::TYPE_OWN, InventoryLocation::TRUTH_PLATFORM, sells: true);
    }

    public function test_the_image_of_a_shelf_adds_nothing_to_it(): void
    {
        $image = $this->shelf('odoo-main', InventoryLocation::TYPE_OTHER, InventoryLocation::TRUTH_MANUAL, units: 48);
        $this->assertSame(98, GoodsInEveryPlace::together($this->goods())['']['standing'], 'two shelves nobody called one');

        $this->rule($image, ['image_of_location_id' => $this->own->id]);

        $this->assertSame([50, 48], $this->goods()->pluck('standing')->all());
        $this->assertSame(50, GoodsInEveryPlace::together($this->goods())['']['standing']);
    }

    public function test_goods_of_somebody_else_are_told_apart_from_those_of_the_shop(): void
    {
        $this->rule($this->shelf('kept-for-a-seller', InventoryLocation::TYPE_OTHER, InventoryLocation::TRUTH_MANUAL, units: 7), ['goods_of' => 'seller:5']);

        $this->assertSame(['' => 50, 'seller:5' => 7], GoodsInEveryPlace::together($this->goods())->map(static fn (array $states): int => $states['available'])->all());
    }

    public function test_the_states_of_a_place_add_up_to_what_stands_there(): void
    {
        $this->batches([['EXP', -3, 4], ['SHORT', 5, 6], ['LONG', 400, 40]]);
        $this->rule($this->own, ['shortest_life_days' => 30]);

        $here = $this->goods()->first();

        $this->assertSame([50, 4, 6, 40], [$here->standing, $here->expired, $here->stopped, $here->available]);
    }

    public function test_an_old_count_stops_the_sale_only_by_a_rule_and_only_until_it_is_read_again(): void
    {
        DB::table('products')->update(['fulfillment_provider' => 'torod_point']);
        $shelf = $this->shelf('depot', InventoryLocation::TYPE_OTHER, InventoryLocation::TRUTH_MANUAL, units: 9, sells: true, readHoursAgo: 30, quality: InventoryLocationBalance::CONFIRMED);
        $this->assertTrue($this->isSold(2), 'without a rule it sells as it did');

        $this->rule($shelf, ['stops_when_old' => true, 'trusted_hours' => 24]);
        $this->assertFalse($this->isSold(2));
        $old = $this->goods()->first(static fn (GoodsAtAPlace $goods): bool => $goods->place->id === $shelf->id);
        $this->assertSame([9, 9, 0], [$old->standing, $old->stopped, $old->available]);

        InventoryLocationBalance::query()->update(['source_synced_at' => now()]);
        $this->assertTrue($this->isSold(2));
    }

    public function test_what_expires_too_soon_is_not_sold_and_units_without_a_day_are_not_judged(): void
    {
        $this->batches([['SHORT', 5, 47], [null, null, 3]]);
        $this->assertTrue($this->isSold(10));

        $this->rule($this->own, ['shortest_life_days' => 30]);

        $this->assertFalse($this->isSold(10));
        $this->assertTrue($this->isSold(3));
    }

    public function test_a_shop_whose_migration_has_not_run_sells_as_it_did(): void
    {
        Schema::drop('stock_place_rules');
        $this->app->forgetInstance('stock_place_rules.is_ready');

        $this->assertTrue($this->isSold(50));
    }

    /** @return Collection<int, GoodsAtAPlace> */
    private function goods(): Collection
    {
        return app(GoodsInEveryPlace::class)->of(Product::withoutGlobalScopes()->findOrFail(1));
    }

    private function isSold(int $units): bool
    {
        $line = new Cart(['quantity' => $units, 'variant' => '']);
        $line->setRelation('product', Product::withoutGlobalScopes()->findOrFail(1));

        return CartManager::product_stock_check([$line]);
    }

    private function shelf(string $code, string $type, string $truth, ?int $units = null, bool $sells = false, int $readHoursAgo = 0, string $quality = InventoryLocationBalance::MANUAL): InventoryLocation
    {
        $shelf = InventoryLocation::query()->create(['code' => $code, 'name' => $code, 'type' => $type, 'source_of_truth' => $truth, 'storefront_sellable' => $sells]);
        $units === null || InventoryLocationBalance::query()->create([
            'location_id' => $shelf->id, 'product_id' => 1, 'sku' => 'SKU1', 'available' => $units, 'quality' => $quality, 'source_synced_at' => now()->subHours($readHoursAgo),
        ]);

        return $shelf;
    }

    /** @param array<string, mixed> $says */
    private function rule(InventoryLocation $place, array $says): void
    {
        StockPlaceRule::query()->create($says + ['inventory_location_id' => $place->id]);
    }

    /** @param list<array{?string, ?int, int}> $batches number, days of life left, units */
    private function batches(array $batches): void
    {
        Schema::create('product_batches', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('variant')->default('');
            $table->string('batch_number')->nullable();
            $table->date('expiry_date')->nullable();
            $table->integer('quantity');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        foreach (['batch_movements', 'warehouse_stock'] as $table) {
            Schema::hasTable($table) || Schema::create($table, static fn (Blueprint $blueprint) => $blueprint->id());
        }
        foreach ($batches as [$number, $days, $units]) {
            DB::table('product_batches')->insert(['product_id' => 1, 'batch_number' => $number, 'expiry_date' => $days === null ? null : today()->addDays($days)->format('Y-m-d'), 'quantity' => $units]);
        }
    }
}
