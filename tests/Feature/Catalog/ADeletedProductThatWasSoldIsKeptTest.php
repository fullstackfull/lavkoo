<?php

namespace Tests\Feature\Catalog;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\ArchivedProduct;
use App\Models\AuditLog;
use App\Models\Product;
use App\Services\Catalog\HistoryOfAProduct;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** Who changed a product and what is on the audit trail, and one that was sold can come back after it was deleted. */
final class ADeletedProductThatWasSoldIsKeptTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        DB::table('archived_products')->delete();
        DB::table('translations')->where(['translationable_type' => Product::class, 'translationable_id' => WholeShop::PRODUCT])->delete();
        DB::table('translations')->insert(['translationable_type' => Product::class, 'translationable_id' => WholeShop::PRODUCT, 'locale' => 'sa', 'key' => 'name', 'value' => 'عطر']);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Layan', 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_sold_product_is_kept_when_it_is_deleted_and_comes_back_hidden(): void
    {
        $before = (array) DB::table('products')->find(WholeShop::PRODUCT);

        $this->delete(route('admin.products.delete', [WholeShop::PRODUCT]))->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => WholeShop::PRODUCT]);
        $kept = ArchivedProduct::sole();
        $this->assertSame([WholeShop::PRODUCT, 'Layan'], [(int) $kept->product_id, $kept->by_name]);
        $line = AuditLog::where('action', 'catalog.product_deleted')->latest('id')->firstOrFail();
        $this->assertSame([1, (string) WholeShop::PRODUCT], [(int) $line->actor_id, (string) $line->subject_id]);
        $this->get(route('admin.products.archive.index'))->assertOk()->assertSee($kept->code);

        $this->post(route('admin.products.archive.restore', $kept))->assertRedirect();

        $after = (array) DB::table('products')->find(WholeShop::PRODUCT);
        $this->assertSame(0, (int) $after['status']);
        $this->assertSame(array_diff_key($before, ['status' => 0, 'updated_at' => 0]), array_diff_key($after, ['status' => 0, 'updated_at' => 0]));
        $this->assertDatabaseHas('translations', ['translationable_id' => WholeShop::PRODUCT, 'translationable_type' => Product::class, 'key' => 'name', 'value' => 'عطر']);
        $this->assertSame(0, ArchivedProduct::count());
    }

    public function test_it_stays_away_while_another_product_has_its_code_and_one_nobody_bought_is_not_kept(): void
    {
        $this->delete(route('admin.products.delete', [WholeShop::PRODUCT]))->assertRedirect();
        DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->update(['code' => ArchivedProduct::sole()->code]);
        $this->post(route('admin.products.archive.restore', ArchivedProduct::sole()))->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => WholeShop::PRODUCT]);

        $this->delete(route('admin.products.delete', [WholeShop::IN_HOUSE_PRODUCT]))->assertRedirect();
        $this->assertSame([WholeShop::PRODUCT], ArchivedProduct::pluck('product_id')->map(intval(...))->all());
    }

    public function test_a_change_says_what_changed_and_what_only_moved_the_stock_says_nothing(): void
    {
        $lines = static fn (): int => AuditLog::where('action', 'catalog.product_updated')->count();
        $product = Product::withoutGlobalScopes()->find(WholeShop::PRODUCT);
        $was = (float) $product->unit_price;
        $begun = $lines();

        $product->update(['current_stock' => $product->current_stock + 3]);
        $this->assertSame($begun, $lines());

        $product->update(['unit_price' => $was + 5]);
        $line = AuditLog::where('action', 'catalog.product_updated')->latest('id')->firstOrFail();
        $this->assertSame([$begun + 1, 1], [$lines(), (int) $line->actor_id]);
        $this->assertSame([$was, $was + 5], [(float) $line->before['unit_price'], (float) $line->after['unit_price']]);
        $this->assertSame('Layan', HistoryOfAProduct::of(product: $product)['rest'][0]['who']);
    }
}
