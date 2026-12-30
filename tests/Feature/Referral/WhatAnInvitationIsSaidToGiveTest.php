<?php

namespace Tests\Feature\Referral;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/** The first order of an invited customer says all that it saves: the discount of the invitation stood on the receipt and was left out of the sum below it. */
class WhatAnInvitationIsSaidToGiveTest extends ApiAddressTestCase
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

    public function test_what_an_order_saves_counts_the_discount_of_the_invitation_with_the_discount_of_the_goods(): void
    {
        DB::table('products')->where('id', 1)->update(['unit_price' => 100, 'discount' => 20, 'discount_type' => 'flat']);
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1, shippingCost: 0);

        $this->assertSame(20.0, $this->savedOnTheSummaryOf($customer), 'without an invitation the goods alone save');

        DB::table('referral_customers')->insert([
            'user_id' => $customer->id, 'refer_by' => 1, 'is_used' => 0, 'customer_discount_amount' => 10, 'customer_discount_amount_type' => 'percentage',
            'customer_discount_validity' => 7, 'customer_discount_validity_type' => 'day', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(28.0, $this->savedOnTheSummaryOf($customer), '20 off the goods and a tenth of the 80 that are left');
    }

    private function savedOnTheSummaryOf(object $customer): float
    {
        $this->theInstalledTheme();
        auth('customer')->login($customer);
        $summary = new DOMDocument();
        $summary->loadHTML('<?xml encoding="utf-8"?>' . view('web-views.partials._order-summary')->render(), LIBXML_NOERROR);
        auth('customer')->logout();

        return (float) preg_replace('/[^\d.]/', '', (new DOMXPath($summary))->query('//*[@data-lk-sum="saved"]')->item(0)->textContent);
    }
}
