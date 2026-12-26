<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\PlatformAdmin\Management\PlatformCoupons;
use App\Services\PlatformAdmin\Management\PlatformOffers;
use App\Services\PlatformAdmin\Management\PlatformProductSets;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * Offers, coupons and sets of products from the phone (F-048): made switched off, changed as they were read, switched by an act of its own, and never
 * into a market this operator does not see.
 */
class OffersFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
    }

    public function test_a_new_offer_runs_in_its_market_alone_and_is_off(): void
    {
        $offer = $this->send(token: $this->token, path: 'offers', body: $this->offerOfTheForm())->assertOk()->json('data');

        $this->assertSame(['draft', 'Eid offer', 0], [$offer['state'], $offer['words']['en'], $offer['products_count']]);
        $this->assertSame([self::MANAGED_MARKET], StorefrontVisibility::reachOf(entityType: StorefrontVisibility::FLASH_DEAL, entityId: $offer['id']));
        $this->assertSame($offer['id'], $this->send(token: $this->token, path: 'offers', body: $this->offerOfTheForm())->assertOk()->json('data.id'), 'the same one sent twice is one');
        $this->send(token: $this->token, path: 'offers', body: ['picture' => null] + $this->offerOfTheForm())->assertStatus(422);
    }

    public function test_switching_an_offer_on_switches_off_the_other_of_its_kind_in_the_market(): void
    {
        $this->giveOffer(id: 91, markets: [self::MANAGED_MARKET], products: [self::OWN_PRODUCT], isOn: true);
        $this->giveOffer(id: 92, markets: ['SA'], products: [self::OWN_PRODUCT], isOn: true);

        $this->switchOffer()->assertOk()->assertJsonPath('data.state', 'active')->assertJsonPath('data.stood_down', [91]);

        $this->assertSame([90 => 1, 91 => 0, 92 => 1], DB::table('flash_deals')->orderBy('id')->pluck('status', 'id')->map(intval(...))->all());
        $this->switchOffer()->assertOk()->assertJsonPath('data.stood_down', []);
    }

    public function test_an_offer_is_not_switched_on_over_one_that_also_runs_in_a_market_the_operator_does_not_see(): void
    {
        $this->giveOffer(id: 91, markets: [self::MANAGED_MARKET, 'SA'], products: [self::OWN_PRODUCT], isOn: true);

        $this->switchOffer()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::REPLACES_ANOTHER);

        $this->assertSame([90 => 0, 91 => 1], DB::table('flash_deals')->orderBy('id')->pluck('status', 'id')->map(intval(...))->all());
    }

    public function test_an_offer_without_products_or_whose_days_are_over_is_not_switched_on(): void
    {
        DB::table('flash_deals')->where('id', self::OFFER)->update(['end_date' => now()->subDay()->toDateString()]);
        $this->switchOffer()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::ENDED);

        DB::table('flash_deals')->where('id', self::OFFER)->update(['end_date' => now()->toDateString()]);
        DB::table('flash_deal_products')->delete();
        $this->switchOffer()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::EMPTY);
    }

    public function test_an_offer_of_another_market_is_not_found_and_one_that_runs_there_too_is_only_read(): void
    {
        $this->giveOffer(id: 91, markets: ['SA']);
        $this->giveOffer(id: 92, markets: [self::MANAGED_MARKET, 'SA']);
        $change = ['stamp' => 'x', 'start_date' => now()->toDateString(), 'end_date' => now()->addDay()->toDateString()];

        $this->read(token: $this->token, path: 'offers/91')->assertNotFound();
        $this->send(token: $this->token, path: 'offers/91', body: $change)->assertNotFound();
        $this->read(token: $this->token, path: 'offers/92')->assertOk()->assertJsonPath('data.may_change', false);
        foreach (['offers/92' => $change, 'offers/92/products' => ['add' => [self::OWN_PRODUCT]], 'offers/92/state' => ['stamp' => 'x', 'state' => 'active']] as $path => $body) {
            $this->send(token: $this->token, path: $path, body: $body)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::ALSO_ELSEWHERE);
        }
    }

    public function test_an_offer_of_two_markets_shows_only_the_products_of_the_market_it_is_read_in(): void
    {
        DB::table('products')->insert(['id' => 710, 'name' => 'Saudi cream', 'code' => 'SAUDI710', 'added_by' => 'admin', 'user_id' => 1, 'status' => 1, 'request_status' => 1, 'storefront_country' => 'SA']);
        $this->giveOffer(id: 92, markets: [self::MANAGED_MARKET, 'SA'], products: [self::OWN_PRODUCT, 710]);

        $offer = $this->read(token: $this->token, path: 'offers/92')->assertOk()->assertJsonPath('data.products_count', 2);

        $this->assertSame([self::OWN_PRODUCT], array_column($offer->json('data.products'), 'id'));
        $this->assertStringNotContainsString('Saudi cream', $offer->getContent());
    }

    public function test_an_offer_somebody_changed_meanwhile_is_not_written_over(): void
    {
        $stamp = $this->readAgain(rows: 'offers', id: self::OFFER);
        DB::table('flash_deals')->where('id', self::OFFER)->update(['title' => 'Changed on the web']);

        $this->send(token: $this->token, path: 'offers/' . self::OFFER, body: ['stamp' => $stamp, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(9)->toDateString()])
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'offer_changed')->assertJsonPath('errors.0.current.title', 'Changed on the web');
    }

    public function test_only_products_customers_can_buy_in_the_market_go_into_an_offer_and_a_removal_leaves_the_other_offers_alone(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['status' => 1]);
        $this->giveOffer(id: 91, markets: [self::MANAGED_MARKET], products: [self::OWN_PRODUCT]);
        DB::table('products')->insert(['id' => 710, 'name' => 'Saudi cream', 'added_by' => 'admin', 'user_id' => 1, 'status' => 1, 'request_status' => 1, 'storefront_country' => 'SA']);

        $this->send(token: $this->token, path: 'offers/' . self::OFFER . '/products', body: ['add' => [710]])->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::NOT_OF_THE_MARKET);
        $this->send(token: $this->token, path: 'offers/' . self::OFFER . '/products', body: [])->assertStatus(422);
        $this->send(token: $this->token, path: 'offers/' . self::OFFER . '/products', body: ['remove' => [self::OWN_PRODUCT]])->assertOk()->assertJsonPath('data.products', []);

        $this->assertSame([91], DB::table('flash_deal_products')->pluck('flash_deal_id')->map(intval(...))->all());
        $this->send(token: $this->token, path: 'offers/' . self::OFFER . '/products', body: ['add' => [self::OWN_PRODUCT]])->assertOk()->assertJsonPath('data.products.0.id', self::OWN_PRODUCT);
    }

    public function test_a_coupon_changes_in_the_money_of_its_market_and_stays_off(): void
    {
        $this->changeCoupon()->assertOk()->assertJsonPath('data.max_discount', '3.000')->assertJsonPath('data.state', 'draft');

        $coupon = DB::table('coupons')->where('id', self::COUPON)->first();
        $this->assertSame([10.0, 3.0, 'inhouse', null, 0, 0], [(float) $coupon->discount, (float) $coupon->max_discount, $coupon->coupon_bearer, $coupon->seller_id, (int) $coupon->customer_id, (int) $coupon->status]);
        $this->changeCoupon()->assertOk();
    }

    public function test_a_coupon_somebody_changed_meanwhile_is_not_written_over(): void
    {
        $this->stampOf(rows: 'coupons', id: self::COUPON);
        DB::table('coupons')->where('id', self::COUPON)->update(['discount' => 50]);

        $this->changeCoupon()->assertStatus(409)->assertJsonPath('errors.0.code', 'coupon_changed')->assertJsonPath('errors.0.current.discount', '50.00');
        $this->switchCoupon()->assertStatus(409)->assertJsonPath('errors.0.code', 'coupon_changed');
    }

    public function test_a_coupon_that_names_a_seller_or_a_customer_is_switched_here_and_changed_on_the_web(): void
    {
        DB::table('coupons')->where('id', self::COUPON)->update(['customer_id' => 7]);

        $this->changeCoupon()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformCoupons::ANOTHER_KIND);
        $this->switchCoupon()->assertOk()->assertJsonPath('data.state', 'active');
    }

    public function test_a_coupon_of_a_seller_or_of_another_market_is_not_found_and_one_that_ended_is_not_switched_on(): void
    {
        DB::table('coupons')->where('id', self::COUPON)->update(['expire_date' => now()->subDay()->toDateString()]);
        $this->switchCoupon()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformCoupons::ENDED);

        DB::table('coupons')->where('id', self::COUPON)->update(['added_by' => 'seller']);
        $this->switchCoupon()->assertNotFound();
        DB::table('coupons')->where('id', self::COUPON)->update(['added_by' => 'admin', 'storefront_country' => 'SA']);
        $this->switchCoupon()->assertNotFound();
        $this->changeCoupon()->assertNotFound();
        $this->assertSame([], $this->read(token: $this->token, path: 'coupons')->json('data'));
    }

    public function test_a_coupon_of_another_market_is_not_the_default_markets_while_the_money_of_the_markets_is_switched_off(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);
        $ofTheDefault = $this->operator(countries: ['SA'])['token'];
        $switch = fn (): TestResponse => $this->send(token: $ofTheDefault, path: 'coupons/' . self::COUPON . '/state', body: ['stamp' => 'x', 'state' => 'active'], market: 'SA');

        foreach (['coupons', 'coupon-drafts'] as $path) {
            $this->read(token: $ofTheDefault, path: $path, query: ['market' => 'SA'])->assertOk()->assertJsonPath('meta.total', 0);
        }
        $switch()->assertNotFound();

        DB::table('coupons')->where('id', self::COUPON)->update(['storefront_country' => null]);
        $this->read(token: $ofTheDefault, path: 'coupons', query: ['market' => 'SA'])->assertOk()->assertJsonPath('data.0.id', self::COUPON);
        $switch()->assertStatus(409)->assertJsonPath('errors.0.code', 'coupon_changed');
    }

    /** Who pays for a coupon is decided where an order is placed, from the coupon and what the shop agreed to: switching it on says nothing for the shop. */
    public function test_switching_on_a_coupon_a_shop_is_asked_to_pay_for_leaves_what_the_shop_is_asked_as_it_was(): void
    {
        Schema::hasColumn('coupons', 'shop_share_percent') || Schema::table('coupons', static fn (Blueprint $table) => $table->decimal('shop_share_percent', 5, 2)->nullable());
        DB::table('coupons')->where('id', self::COUPON)->update(['coupon_bearer' => 'shared', 'seller_id' => 3, 'shop_share_percent' => 40]);
        $before = (array) DB::table('coupons')->where('id', self::COUPON)->first();

        $this->changeCoupon()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformCoupons::ANOTHER_KIND);
        $this->switchCoupon()->assertOk()->assertJsonPath('data.state', 'active');

        $after = (array) DB::table('coupons')->where('id', self::COUPON)->first();
        $this->assertSame(1, (int) $after['status']);
        $this->assertEquals(array_diff_key($before, ['status' => 1, 'updated_at' => 1]), array_diff_key($after, ['status' => 1, 'updated_at' => 1]));
    }

    public function test_a_set_of_products_is_written_only_by_an_operator_who_sees_every_market(): void
    {
        $new = ['name' => 'Under three', 'rules' => [], 'sort_by' => 'newest'];
        $this->read(token: $this->token, path: 'product-sets')->assertOk()->assertJsonPath('data.0.may_change', false);
        $this->send(token: $this->token, path: 'product-sets', body: $new)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductSets::OF_EVERY_MARKET);

        $everywhere = $this->operator(countries: null)['token'];
        $set = $this->send(token: $everywhere, path: 'product-sets', body: $new)->assertOk()->json('data');
        $this->assertSame('draft', $set['state']);
        $this->assertSame($set['id'], $this->send(token: $everywhere, path: 'product-sets', body: $new)->assertOk()->json('data.id'));
        $this->send(token: $everywhere, path: 'product-sets', body: ['sort_by' => 'rating'] + $new)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductSets::NAME_IS_TAKEN);
        $this->send(token: $everywhere, path: 'product-sets', body: ['name' => 'Other', 'rules' => [['field' => 'password', 'operator' => 'in', 'value' => 1]]] + $new)->assertStatus(422)->assertJsonPath('errors.0.fields.rules', ['rule_1:unknown_field']);
    }

    public function test_a_set_that_is_switched_off_shows_the_products_of_this_market_it_would_have(): void
    {
        $found = fn (): array => array_column($this->read(token: $this->token, path: 'product-sets/' . self::PRODUCT_SET)->assertOk()->json('data.products'), 'id');

        $this->assertNotContains(self::OWN_PRODUCT, $found(), 'a hidden product is in no set');
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['status' => 1]);
        $this->assertContains(self::OWN_PRODUCT, $found());
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['storefront_country' => 'SA']);
        $this->assertNotContains(self::OWN_PRODUCT, $found());
    }

    public function test_a_set_somebody_changed_meanwhile_is_not_written_over(): void
    {
        $everywhere = $this->operator(countries: null)['token'];
        $stamp = $this->readAgain(rows: 'product-sets', id: self::PRODUCT_SET);
        DB::table('product_collections')->where('id', self::PRODUCT_SET)->update(['name' => 'Changed on the web']);

        $this->send(token: $everywhere, path: 'product-sets/' . self::PRODUCT_SET . '/state', body: ['stamp' => $stamp, 'state' => 'active'])->assertStatus(409)->assertJsonPath('errors.0.code', 'product_set_changed');
        $this->assertSame(0, (int) DB::table('product_collections')->where('id', self::PRODUCT_SET)->value('status'));
    }

    private function switchOffer(string $state = 'active'): TestResponse
    {
        return $this->send(token: $this->token, path: 'offers/' . self::OFFER . '/state', body: ['stamp' => $this->readAgain(rows: 'offers', id: self::OFFER), 'state' => $state]);
    }

    private function switchCoupon(): TestResponse
    {
        return $this->send(token: $this->token, path: 'coupons/' . self::COUPON . '/state', body: ['stamp' => $this->stampOf(rows: 'coupons', id: self::COUPON), 'state' => 'active']);
    }

    private function changeCoupon(): TestResponse
    {
        return $this->send(token: $this->token, path: 'coupons/' . self::COUPON, body: ['stamp' => $this->stampOf(rows: 'coupons', id: self::COUPON)] + $this->couponOfTheForm());
    }
}
