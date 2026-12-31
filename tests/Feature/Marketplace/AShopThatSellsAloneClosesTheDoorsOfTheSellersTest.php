<?php

namespace Tests\Feature\Marketplace;

use App\Http\Middleware\EnsureOutsideSellersAreOn;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\Marketplace\OutsideSellers;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** While the shop sells alone every door of the sellers says so. While others sell in it, not one of them asks. */
class AShopThatSellsAloneClosesTheDoorsOfTheSellersTest extends TestCase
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

    /** @return array<string, array{0: string, 1: string}> */
    public static function doorsOnTheWebsite(): array
    {
        return [
            'sign in' => ['get', '/vendor/auth/login'],
            'forgotten password' => ['get', '/vendor/auth/forgot-password/index'],
            'registration' => ['get', '/vendor/auth/registration/index'],
            'sign in of the staff' => ['get', '/vendor/staff-auth/login'],
            'the panel' => ['get', '/vendor/dashboard'],
            'the seller centre' => ['get', '/vendor/overview'],
        ];
    }

    #[DataProvider('doorsOnTheWebsite')]
    public function test_a_door_of_the_website_says_that_there_are_no_sellers(string $method, string $address): void
    {
        $open = $this->{$method}($address);
        $this->assertNotSame(403, $open->status(), "$address is shut while others sell here");

        $this->sellAlone();
        $this->{$method}($address)->assertForbidden()->assertSee(OutsideSellers::said());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function doorsOfTheirApp(): array
    {
        return [
            'v3 sign in' => ['post', '/api/v3/seller/auth/login'],
            'v3 profile' => ['get', '/api/v3/seller/seller-info'],
            'v3 writing helper' => ['get', '/api/v3/seller/product/generate-limit-check'],
            'v3 orders' => ['get', '/api/v3/seller/orders/list?limit=5&offset=1'],
            'v2 sign in' => ['post', '/api/v2/seller/auth/login'],
            'v2 profile' => ['get', '/api/v2/seller/seller-info'],
        ];
    }

    #[DataProvider('doorsOfTheirApp')]
    public function test_a_door_of_their_app_says_it_in_a_form_the_app_reads(string $method, string $address): void
    {
        $this->assertStringNotContainsString(EnsureOutsideSellersAreOn::REASON, (string) $this->ofTheSeller($method, $address)->getContent());

        $this->sellAlone();
        $this->ofTheSeller($method, $address)->assertForbidden()
            ->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON)
            ->assertJsonPath('errors.0.message', OutsideSellers::said());
    }

    #[DataProvider('versionsOfTheirApp')]
    public function test_a_stranger_finds_the_doors_of_their_app_closed_too(string $version): void
    {
        $this->sellAlone();

        foreach (['auth/login', 'registration'] as $door) {
            $this->postJson("/api/$version/seller/$door")->assertForbidden()->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON);
        }
        $this->getJson("/api/$version/seller/seller-info")->assertUnauthorized();
    }

    /** @return array<string, array{string}> */
    public static function versionsOfTheirApp(): array
    {
        return ['the older' => ['v2'], 'today' => ['v3']];
    }

    public function test_a_seller_who_is_signed_in_can_still_leave(): void
    {
        $this->sellAlone();

        $this->ofTheSeller('post', '/api/v3/seller/auth/logout')->assertOk();
        $this->actingAs(Seller::query()->findOrFail(WholeShop::SHOP_ID), 'seller')->get('/vendor/auth/logout')->assertRedirect();
        $this->assertGuest('seller');
    }

    public function test_the_app_of_the_customers_is_told_the_same_about_the_page_of_a_shop(): void
    {
        $page = '/api/v1/seller?slug=shop-' . WholeShop::SHOP_ID;
        $this->getJson($page)->assertOk();
        $this->assertContains('shop-' . WholeShop::SHOP_ID, $this->shopsInTheList());

        $this->sellAlone();
        $this->getJson($page)->assertForbidden()->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON);
        $this->getJson('/api/v1/seller/shop-' . WholeShop::SHOP_ID . '/products?guest_id=' . WholeShop::GUEST_ID)->assertForbidden();
        $this->getJson('/api/v1/seller/more')->assertOk()->assertExactJson([]);
        $this->getJson('/api/v1/seller?slug=the-shop')->assertStatus($this->answerBefore('/api/v1/seller?slug=the-shop'));
        $this->assertSame([], array_filter($this->shopsInTheList(), static fn (?string $slug): bool => str_starts_with((string) $slug, 'shop-')));
    }

    public function test_the_website_shows_no_shop_of_a_seller_and_keeps_its_own(): void
    {
        $this->get('/vendor-shop/shop-' . WholeShop::SHOP_ID)->assertOk();
        $own = $this->get('/vendor-shop/the-shop')->status();

        $this->sellAlone();
        $this->from('/')->get('/vendor-shop/shop-' . WholeShop::SHOP_ID)->assertRedirect();
        $this->assertSame($own, $this->get('/vendor-shop/the-shop')->status());
    }

    public function test_the_administration_still_reaches_the_orders_and_the_sellers(): void
    {
        $this->sellAlone();
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');

        foreach (['/admin/orders/list/all', '/admin/vendors/list', '/admin/vendors/withdraw-list'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->assertSame(2, DB::table('sellers')->count());
    }

    private function sellAlone(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => OutsideSellers::SETTING], ['value' => OutsideSellers::ALONE]);
        cache()->flush();
    }

    private function ofTheSeller(string $method, string $address): TestResponse
    {
        return $this->json($method, $address, headers: ['Authorization' => 'Bearer ' . WholeShop::SHOP_TOKEN]);
    }

    /** @return list<string|null> */
    private function shopsInTheList(): array
    {
        return array_column(array_column($this->getJson('/api/v1/seller/list/all?limit=20&offset=1')->assertOk()->json('sellers'), 'shop'), 'slug');
    }

    private function answerBefore(string $address): int
    {
        DB::table('business_settings')->where('type', OutsideSellers::SETTING)->update(['value' => 'multi']);
        cache()->flush();
        $status = $this->getJson($address)->status();
        $this->sellAlone();

        return $status;
    }
}
