<?php

namespace Tests\Feature\SellersSupervised;

use App\Services\Marketplace\WhatATierBrings;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** The standing of a seller changes nothing until the owner says what follows from it, and what then follows is the same at every door. */
class ATierBringsWhatTheOwnerChoseTest extends SupervisedSellersTestCase
{
    use SavesProductsAsASeller;

    private const OTHER_SHOP = WholeShop::OTHER_SHOP_ID;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('reviews')->where('product_id', WholeShop::PRODUCT)->delete();
        $this->theOrdersEnded(cancelled: 5, delivered: 5);
    }

    /** @return array<string, array{string}> */
    public static function everyWayIn(): array
    {
        return self::everyDoor() + ['the sheet' => ['the sheet']];
    }

    #[DataProvider('everyWayIn')]
    public function test_a_new_product_of_a_seller_at_risk_waits_where_the_owner_wants_to_look(string $door): void
    {
        $this->assertSame(1, (int) $this->add($door, [])->request_status, 'as shipped nothing follows');

        $this->say(['seller_at_risk_new_products' => WhatATierBrings::LOOKED_AT]);
        $this->assertSame(0, (int) $this->add($door, [])->request_status);

        $this->theOrdersEnded(cancelled: 0, delivered: 10);
        $this->assertSame(1, (int) $this->add($door, [])->request_status, 'a shop in good standing goes on as before');
    }

    public function test_no_door_takes_a_new_product_where_the_owner_takes_none(): void
    {
        $this->say(['seller_at_risk_new_products' => WhatATierBrings::NONE]);
        $before = DB::table('products')->count();

        $this->asSeller()->get('/vendor/products/add')->assertRedirect(route('vendor.business-settings.seller-scorecard.index'));
        $this->asSeller()->post('/vendor/products/add', ['name' => ['Lamp']])->assertRedirect(route('vendor.business-settings.seller-scorecard.index'));
        $this->asSeller()->post('/vendor/products/bulk-import', [])->assertRedirect(route('vendor.business-settings.seller-scorecard.index'));
        foreach (['v3', 'v2'] as $app) {
            $this->withToken(WholeShop::SHOP_TOKEN)->postJson("/api/$app/seller/products/add", [])->assertForbidden()->assertJsonPath('errors.0.code', 'new-products');
        }

        $this->assertSame($before, DB::table('products')->count());
        $this->asSeller()->get('/vendor/business-settings/seller-scorecard')->assertOk()->assertSee(translate('the_platform_takes_no_new_products_of_your_shop_until_its_marks_are_better'));
        $this->assertSame(1, (int) $this->product()->request_status, 'what is on sale stays on sale');
    }

    public function test_an_earning_waits_longer_only_for_the_seller_of_that_standing(): void
    {
        $this->assertSame(0, app(WhatATierBrings::class)->holdingDaysOf(sellerId: WholeShop::SHOP_ID));

        $this->say(['seller_at_risk_holding_days' => 30, 'seller_watch_holding_days' => 10]);
        $this->assertSame(30, app(WhatATierBrings::class)->holdingDaysOf(sellerId: WholeShop::SHOP_ID));
        $this->assertSame(0, app(WhatATierBrings::class)->holdingDaysOf(sellerId: self::OTHER_SHOP), 'the standing of one shop is not that of another');
    }

    private function theOrdersEnded(int $cancelled, int $delivered): void
    {
        $order = array_diff_key((array) DB::table('orders')->first(), ['id' => 1]);
        DB::table('orders')->where('seller_id', WholeShop::SHOP_ID)->delete();
        DB::table('order_details')->delete();
        foreach ([...array_fill(0, $cancelled, 'canceled'), ...array_fill(0, $delivered, 'delivered')] as $place => $ended) {
            DB::table('orders')->insert(['id' => 5000 + $place, 'seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller', 'order_status' => $ended] + $order);
        }
    }
}
