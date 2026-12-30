<?php

namespace Tests\Feature\Checkout;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/** The basket named the shop of the goods and the two pages after it did not: a customer paid without reading from whom they buy. */
class TheCheckoutSaysWhoSellsTheGoodsTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use DrivesTheWebsitesPaymentPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        Schema::dropIfExists('referral_customers');
        (require database_path('migrations/2025_06_03_171327_create_referral_customers_table.php'))->up();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
    }

    public function test_the_summary_beside_the_address_and_the_payment_names_the_shop_of_the_goods(): void
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1, shippingCost: 0);
        $this->theInstalledTheme();
        auth('customer')->login($customer);
        $this->app->instance('request', Request::create('/checkout-details'));

        $page = view('web-views.partials._order-summary')->render();

        $this->assertMatchesRegularExpression('~data-lk-sold-by>[^<]+<bdi>' . preg_quote(e(getInHouseShopConfig('name')), '~') . '</bdi>~', $page);
    }
}
