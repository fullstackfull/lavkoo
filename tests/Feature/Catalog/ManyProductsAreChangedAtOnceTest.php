<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\InventoryLocation;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalog\Works\ProductWorks;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Pos\PosTillTestCase;
use Tests\Support\BuildsInventoryHolds;
use Tests\Support\BuildsStaffScopeWorld;

/** Prices and stock of many products changed at once: seen before, done once each, and taken back without touching what was changed or sold since. */
final class ManyProductsAreChangedAtOnceTest extends PosTillTestCase
{
    use BuildsInventoryHolds;
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffAdminTables();
        $this->buildInventoryTables();
        DB::table('inventory_locations')->updateOrInsert(['id' => 1], ['code' => 'OWN', 'name' => 'Shelf', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_PLATFORM, 'is_active' => 1]);
        (require database_path('migrations/2027_05_10_100100_create_the_works_on_many_products.php'))->up();
        $this->shelfProduct(id: 1, stock: 10, price: 40);
        $this->shelfProduct(id: 2, stock: 9, price: 40, variation: json_encode([['type' => 'S', 'price' => 40, 'sku' => 's', 'qty' => 2], ['type' => 'M', 'price' => 50.5, 'sku' => 'm', 'qty' => 7]]));
        $this->shelfProduct(id: 3, stock: 10, till: self::VENDOR_TILL, price: 40);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Layan', 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    public function test_every_price_of_a_product_moves_and_is_rounded_and_the_goods_of_a_shop_are_left_alone(): void
    {
        $work = $this->change(['what' => 'price', 'mode' => 'up_percent', 'value' => 10, 'rounding' => '.95', 'chosen' => '1,2,3']);

        $this->assertSame([ProductWork::FINISHED, 2, 2, 0], [$work->state, $work->total, $work->done, $work->refused]);
        $this->assertSame([43.95, 43.95, 40.0], [$this->priceOf(1), $this->priceOf(2), $this->priceOf(3)]);
        $this->assertSame([43.95, 55.95], array_column($this->kindsOf(2), 'price'));
        $this->assertSame([2, 7], array_column($this->kindsOf(2), 'qty'));

        app(ProductWorks::class)->goOn(work: $work);
        $this->assertSame(43.95, $this->priceOf(1));
    }

    public function test_a_price_is_taken_back_unless_it_was_changed_again(): void
    {
        $work = $this->change(['what' => 'price', 'mode' => 'down', 'value' => 5]);
        DB::table('products')->where('id', 1)->update(['unit_price' => 36]);

        $this->post(route('admin.products.in-bulk.take-back', $work))->assertRedirect();
        app(ProductWorks::class)->goOn(work: $work);

        $this->assertSame([36.0, 40.0], [$this->priceOf(1), $this->priceOf(2)]);
        $this->assertSame(['kept', 'taken_back'], $work->lines()->orderBy('product_id')->pluck('state')->all());
    }

    public function test_a_price_of_nothing_or_below_its_discount_is_refused(): void
    {
        DB::table('products')->where('id', 1)->update(['discount' => 10, 'discount_type' => 'flat']);
        $work = $this->change(['what' => 'price', 'mode' => 'down', 'value' => 35]);
        $this->assertSame([ProductWorkLine::REFUSED, 'bulk_reason_discount_not_below_price'], array_values($work->lines()->where('product_id', 1)->sole()->only(['state', 'reason'])));
        $this->assertSame(40.0, $this->priceOf(1));

        $this->assertSame(2, $this->change(['what' => 'price', 'mode' => 'down', 'value' => 40])->refused);
    }

    public function test_pieces_are_written_in_the_ledger_and_what_was_sold_meanwhile_stays_sold(): void
    {
        $work = $this->change(['what' => 'stock', 'mode' => 'up', 'value' => 3]);

        $this->assertSame([13, 15], [$this->stockOf(1), $this->stockOf(2)]);
        $this->assertSame([5, 10], array_column($this->kindsOf(2), 'qty'));
        $this->assertSame([3, 3, 3], DB::table('stock_movements')->pluck('qty_change')->map(intval(...))->all());

        DB::table('products')->where('id', 1)->update(['current_stock' => 12]);
        $this->post(route('admin.products.in-bulk.take-back', $work));
        app(ProductWorks::class)->goOn(work: $work);
        $this->assertSame([9, 9, ProductWork::TAKEN_BACK], [$this->stockOf(1), $this->stockOf(2), $work->state]);
    }

    public function test_pieces_that_are_promised_or_not_there_cannot_be_taken_off(): void
    {
        $this->hold(product: 1, quantity: 8);
        $work = $this->change(['what' => 'stock', 'mode' => 'down', 'value' => 3]);

        $this->assertSame(['stock_is_below_what_is_held', 'bulk_reason_adjustment_would_make_stock_negative'], $work->lines()->orderBy('product_id')->pluck('reason')->all());
        $this->assertSame([10, 9], [$this->stockOf(1), $this->stockOf(2)]);
    }

    public function test_looking_changes_nothing(): void
    {
        $this->post(route('admin.products.in-bulk.preview'), ['what' => 'price', 'mode' => 'up_percent', 'value' => 10])->assertOk()->assertSee('44.00')->assertSee('55.55')->assertDontSee('Product 3');
        $this->assertSame([40.0, 0], [$this->priceOf(1), ProductWork::count()]);
        $this->postJson(route('admin.products.in-bulk.store'), ['what' => 'price', 'mode' => 'down_percent', 'value' => 120])->assertStatus(422);
    }

    /** @param array<string, mixed> $asked */
    private function change(array $asked): ProductWork
    {
        $this->post(route('admin.products.in-bulk.store'), $asked)->assertRedirect();
        $work = ProductWork::latest('id')->firstOrFail();
        $this->postJson(route('admin.products.in-bulk.go-on', $work))->assertOk()->assertJson(['isOpen' => false, 'percent' => 100]);

        return $work->refresh();
    }

    private function priceOf(int $id): float
    {
        return (float) DB::table('products')->where('id', $id)->value('unit_price');
    }

    private function stockOf(int $id): int
    {
        return (int) DB::table('products')->where('id', $id)->value('current_stock');
    }

    /** @return list<array<string, mixed>> */
    private function kindsOf(int $id): array
    {
        return json_decode(DB::table('products')->where('id', $id)->value('variation'), true);
    }
}
