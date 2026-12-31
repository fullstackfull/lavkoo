<?php

namespace Tests\Feature\Catalogue;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Storefront\ComparedProducts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The page a customer compares products on: there while the shop has it on, and at most three products. */
class ProductsStandBesideEachOtherTest extends TestCase
{
    use OpensTheWholeShop;

    private const PAGE = '/product-compare/index';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([VerifyCsrfToken::class]);
        DB::table('product_compares')->delete();
        $this->turn(on: true);
        $this->signIn();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function turn(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => ComparedProducts::SETTING], ['value' => $on ? '1' : '0']);
        Cache::flush();
    }

    public function test_what_was_chosen_stands_side_by_side_and_can_be_taken_away(): void
    {
        $this->get(self::PAGE)->assertOk();
        foreach ([WholeShop::PRODUCT, WholeShop::OTHER_PRODUCT, WholeShop::PRODUCT] as $product) {
            $this->post(self::PAGE, ['product_id' => $product])->assertRedirect(route('product-compare.index'));
        }

        $page = $this->get(self::PAGE)->assertOk()->assertSee('Lamp ' . WholeShop::PRODUCT)->assertSee('Lamp ' . WholeShop::OTHER_PRODUCT);
        $says = collect($page->viewData('lines'))->pluck('says', 'name');
        $this->assertSame(['Brand', 'Brand'], $says[translate('brand')]);
        $this->assertSame(['Red', 'Red'], $says[translate('shade')]);
        $this->assertSame(['L', 'L'], $says['Size']);

        $this->post('/product-compare/delete', ['id' => DB::table('product_compares')->min('id')])->assertRedirect();
        $this->assertSame(1, DB::table('product_compares')->count());
    }

    public function test_a_product_that_is_not_sold_is_not_put_there(): void
    {
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);

        $this->post(self::PAGE, ['product_id' => WholeShop::PRODUCT])->assertNotFound();
    }

    public function test_off_there_is_no_page_and_no_button(): void
    {
        $this->turn(on: false);

        $this->get(self::PAGE)->assertNotFound();
        $this->get('/product/lamp-' . WholeShop::PRODUCT)->assertOk()->assertDontSee(translate('put_it_beside_another_product'));
    }
}
