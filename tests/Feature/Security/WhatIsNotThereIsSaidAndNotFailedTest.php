<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Seller;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * The addresses that answered 500 to whoever asked for what is not there: a page of another theme, a shop, a customer, a line of an order or a word
 * nobody knows. Each says now that it is not there, and the ones that failed for everybody answer.
 */
class WhatIsNotThereIsSaidAndNotFailedTest extends TestCase
{
    use OpensTheWholeShop;

    private const NOBODY = 987_654;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_an_address_of_a_page_the_theme_does_not_have_is_not_found(): void
    {
        $this->signIn();

        foreach ([
            'account-address-add', 'account-payment', 'account-wishlist', 'wallet-account', 'product-compare/index', 'searched-products-for-compare',
            'customer/auth/get-login-modal-data', 'seller-profile/' . WholeShop::SHOP_ID,
        ] as $address) {
            $this->assertSame(404, $this->get("/$address")->getStatusCode(), $address);
        }
        foreach (['ajax-filter-products', 'cart/floating-nav-cart-items', 'flash-deals/1'] as $address) {
            $this->assertSame(404, $this->post("/$address")->getStatusCode(), $address);
        }
    }

    public function test_the_address_opens_when_the_theme_brings_the_page(): void
    {
        $theme = sys_get_temp_dir() . '/a-theme-of-' . getmypid();
        mkdir("$theme/web-views/products", recursive: true);
        file_put_contents("$theme/web-views/products/wishlist.blade.php", 'the wish list of this theme');
        app('view')->addLocation($theme);

        try {
            $this->signIn();
            $this->get('/account-wishlist')->assertOk()->assertSee('the wish list of this theme');
        } finally {
            unlink("$theme/web-views/products/wishlist.blade.php");
            rmdir("$theme/web-views/products");
            rmdir("$theme/web-views");
            rmdir($theme);
        }
    }

    /** @return array<string, array{string, string, array<string, mixed>, int}> */
    public static function whatNobodyKnows(): array
    {
        return [
            'a chat with a kind of person there is none of' => ['GET', 'chat/nobody', [], 404],
            'the products of a shop that is not there' => ['POST', 'vendor-shop/' . self::NOBODY, [], 404],
            'the best sellers of a shop that is not there' => ['GET', 'api/v1/seller/no-such-shop/seller-best-selling-products', ['limit' => 5, 'offset' => 1, 'guest_id' => WholeShop::GUEST_ID], 404],
            'the featured products of a shop that is not there' => ['GET', 'api/v1/seller/no-such-shop/seller-featured-product', ['limit' => 5, 'offset' => 1, 'guest_id' => WholeShop::GUEST_ID], 404],
            'the recommended products of a shop that is not there' => ['GET', 'api/v1/seller/no-such-shop/seller-recommended-products', ['limit' => 5, 'offset' => 1, 'guest_id' => WholeShop::GUEST_ID], 404],
            'following a shop that is not there' => ['POST', 'shop-follow', ['shop_id' => self::NOBODY], 404],
            'following no shop' => ['POST', 'shop-follow', [], 404],
            'a code for a line of no order' => ['POST', 'digital-product-download-otp-reset', ['order_details_id' => self::NOBODY], 404],
            'a currency the shop does not have' => ['POST', 'currency', ['currency_code' => 'XXX'], 404],
            'the parts of a category that is not there' => ['GET', 'category-ajax/' . self::NOBODY, [], 404],
            'a wish list without its products' => ['POST', 'cart/add-all-to-cart', [], 422],
        ];
    }

    /** @param array<string, mixed> $question */
    #[DataProvider('whatNobodyKnows')]
    public function test_what_nobody_knows_is_not_a_failure(string $method, string $address, array $question, int $status): void
    {
        $this->signIn();

        $this->assertSame($status, $this->json(method: $method, uri: $this->withQuestion(method: $method, address: $address, question: $question), data: $method === 'GET' ? [] : $question)->getStatusCode());
    }

    public function test_a_currency_the_shop_does_not_have_is_not_kept_for_the_visitor(): void
    {
        $this->withSession(['currency_code' => 'SAR'])->postJson('/currency', ['currency_code' => 'XXX'])->assertNotFound()->assertSessionHas('currency_code', 'SAR');
        $this->postJson('/currency', ['currency_code' => 'SAR'])->assertOk()->assertSessionHas('currency_code', 'SAR');
    }

    public function test_a_guest_of_the_app_is_told_to_sign_in_for_the_review_of_a_rider(): void
    {
        $this->getJson('/api/v1/customer/order/deliveryman-review?order_id=' . WholeShop::GUESTS_ORDER . '&guest_id=' . WholeShop::GUEST_ID)->assertUnauthorized();
        $this->postJson('/api/v1/customer/order/deliveryman-review/update', ['order_id' => WholeShop::GUESTS_ORDER, 'guest_id' => WholeShop::GUEST_ID, 'rating' => 5, 'comment' => 'good'])->assertUnauthorized();
    }

    public function test_a_code_is_not_verified_for_a_customer_who_is_not_there(): void
    {
        $this->postJson('/customer/auth/ajax-verify', ['id' => self::NOBODY, 'token' => '1234'])->assertNotFound();
    }

    public function test_a_guest_who_compares_without_signing_in_is_sent_to_sign_in(): void
    {
        $this->post('/product-compare/index', ['product_id' => WholeShop::PRODUCT])->assertRedirect(route('customer.auth.login'));
    }

    public function test_the_addresses_that_failed_for_everybody_answer(): void
    {
        $this->signIn();

        $this->get('/track-order/last')->assertOk();
        $this->post('/vendor-shop/' . WholeShop::SHOP_ID)->assertRedirect(route('vendor-shop', ['slug' => 'shop-' . WholeShop::SHOP_ID]));
        $this->assertArrayHasKey('view', $this->post('/vendor-shop/' . WholeShop::SHOP_ID, headers: ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json());
        $this->getJson('/api/v1/seller/shop-' . WholeShop::SHOP_ID . '/seller-best-selling-products?limit=5&offset=1&guest_id=' . WholeShop::GUEST_ID)->assertOk();
        $this->getJson('/api/v1/auth/logout')->assertOk();
    }

    public function test_a_customer_follows_a_shop_and_leaves_it_again(): void
    {
        $this->signIn();
        DB::table('shop_followers')->delete();

        $this->postJson('/shop-follow', ['shop_id' => WholeShop::SHOP_ID])->assertOk()->assertJson(['value' => 1, 'followers' => 1]);
        $this->postJson('/shop-follow', ['shop_id' => WholeShop::SHOP_ID])->assertOk()->assertJson(['value' => 2, 'followers' => 0]);
    }

    public function test_the_invoice_of_an_order_nobody_placed_is_not_there_for_the_platform_or_for_a_shop(): void
    {
        $this->withoutMiddleware();
        DB::table('sellers')->insert(['id' => self::NOBODY, 'f_name' => 'A', 'l_name' => 'Shop', 'email' => 'shop@example.test', 'password' => 'x', 'status' => 'approved']);

        $this->get('admin/orders/generate-invoice/' . self::NOBODY)->assertNotFound();
        $this->actingAs(Seller::query()->findOrFail(self::NOBODY), 'seller')->get('vendor/orders/generate-invoice/' . self::NOBODY)->assertNotFound();
    }

    private function withQuestion(string $method, string $address, array $question): string
    {
        return '/' . $address . ($method === 'GET' && $question !== [] ? '?' . http_build_query($question) : '');
    }
}
