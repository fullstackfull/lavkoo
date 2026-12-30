<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** "Buy again" in the app. A guest and a customer may carry the same number, and what the guest bought is not the customer's (A2-10). */
final class BuyingAgainShowsOnlyWhatTheCustomerBoughtTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_what_a_guest_with_the_customers_number_bought_is_not_listed(): void
    {
        DB::table('order_details')->where('order_id', WholeShop::GUESTS_ORDER)->update(['product_id' => WholeShop::IN_HOUSE_PRODUCT]);
        DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->update(['product_id' => WholeShop::PRODUCT]);
        DB::table('order_details')->where('order_id', WholeShop::STRANGERS_ORDER)->delete();
        DB::table('orders')->where('id', WholeShop::GUESTS_ORDER)->update(['customer_id' => WholeShop::CUSTOMER_ID]);
        $this->signIn();

        $listed = $this->getJson('/api/v1/products/shop-again-product', ['Authorization' => 'Bearer of-this-customer'])->assertOk()->json();

        $this->assertSame([WholeShop::PRODUCT], array_column($listed, 'id'));
    }
}
