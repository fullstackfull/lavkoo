<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A page left open still offers the quick view of a product that was taken off sale since. Asking for it was an error of the server; it is "not found". */
class AProductThatIsNoLongerOnSaleHasNoQuickViewTest extends TestCase
{
    use OpensTheWholeShop;

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    public function test_it_is_not_found_and_a_product_on_sale_still_opens(): void
    {
        $this->openTheWholeShop();
        $address = '/quick-view?product_id=' . WholeShop::PRODUCT;
        $this->getJson($address)->assertOk();

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['request_status' => 0]);

        $this->getJson($address)->assertNotFound();
        $this->getJson('/quick-view?product_id=0')->assertNotFound();
    }
}
