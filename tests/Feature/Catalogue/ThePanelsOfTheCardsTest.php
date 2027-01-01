<?php

namespace Tests\Feature\Catalogue;

use App\Models\Admin;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Models\Seller;
use App\Services\ProductCards\OrderOfOffers;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\HomeCountry;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** The page of the administration, the page of a seller and the answers of the seller app: who may do what, and what nobody reads of another seller. */
class ThePanelsOfTheCardsTest extends TestCase
{
    use SharesCards;

    private const ADMIN = '/admin/product-cards';
    private const VENDOR = '/vendor/products/cards';
    private const APP = '/api/v3/seller/product-cards';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function asSeller(int $id = WholeShop::SHOP_ID): static
    {
        return $this->flushHeaders()->actingAs(Seller::query()->findOrFail($id), 'seller');
    }

    private function app(string $token = WholeShop::SHOP_TOKEN): static
    {
        return $this->flushHeaders()->withToken($token);
    }

    /** @param list<string> $modules */
    private function asEmployee(array $modules, ?string $country = null): static
    {
        DB::table('admin_roles')->insert(['id' => 2, 'name' => 'Shelves', 'module_access' => json_encode($modules), 'status' => 1]);
        DB::table('admins')->insert(['id' => 2, 'name' => 'Employee', 'email' => 'employee@example.test', 'admin_role_id' => 2]);
        if ($country !== null) {
            config(['gcc.staff.country_scopes' => true]);
            DB::table('admin_country_scopes')->insert(['admin_id' => 2, 'country' => $country]);
        }

        return $this->flushHeaders()->actingAs(Admin::query()->findOrFail(2), 'admin');
    }

    public function test_the_administration_looks_at_a_pair_joins_it_and_takes_one_off(): void
    {
        $this->asAdmin()->post(self::ADMIN . '/look-for')->assertRedirect(route('admin.product-cards.index'));
        $request = ProductCardRequest::query()->where('waits_as', ProductCardRequest::pair(self::OURS, self::HOUSE))->sole();
        $this->get(self::ADMIN)->assertOk()->assertSee("id=\"pair-$request->id\"", false)->assertSee('Lamp 12')->assertSee(translate('it_is_the_same_article_join'));

        $this->post(self::ADMIN . "/requests/$request->id/join")->assertRedirect();
        $card = ProductCard::query()->sole();
        $this->get(self::ADMIN . '?part=cards')->assertOk()->assertSee("id=\"card-$card->id\"", false);
        $this->get(self::ADMIN . '?part=cards&search=nothing-like-it')->assertOk()->assertDontSee("id=\"card-$card->id\"", false);

        $offer = ProductCardOffer::query()->where('product_id', self::OURS)->sole();
        $this->post(self::ADMIN . "/offers/$offer->id/separate")->assertSessionHasErrors('reason');
        $this->post(self::ADMIN . "/offers/$offer->id/separate", ['reason' => 'Another size'])->assertRedirect();
        $this->assertSame([], $this->places());
        $this->get(self::ADMIN . '?part=refused')->assertOk()->assertSee('Another size');
    }

    public function test_the_administration_names_two_products_itself_and_says_no_with_a_reason(): void
    {
        $this->asAdmin()->post(self::ADMIN . '/propose', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertRedirect(route('admin.product-cards.index'));
        $request = ProductCardRequest::query()->sole();
        $this->post(self::ADMIN . '/propose', ['product_id' => self::HOUSE, 'with_product_id' => self::OURS]);
        $this->post(self::ADMIN . '/propose', ['product_id' => self::HOUSE, 'with_product_id' => self::HOUSE]);
        $this->assertSame(1, ProductCardRequest::query()->count());

        $this->post(self::ADMIN . "/requests/$request->id/refuse")->assertSessionHasErrors('reason');
        $this->post(self::ADMIN . "/requests/$request->id/refuse", ['reason' => 'Another size'])->assertRedirect();
        $this->assertSame([ProductCardRequest::REFUSED, 'Another size'], [$request->refresh()->status, $request->reason]);

        $this->post(self::ADMIN . "/requests/$request->id/join")->assertRedirect();
        $this->assertSame(0, ProductCard::query()->count(), 'what was refused is looked at again before it is joined');
    }

    public function test_the_order_is_said_in_words_and_changed_by_the_administration(): void
    {
        $this->asAdmin()->get(self::ADMIN)->assertOk()->assertSee(translate('card_order_price'))->assertSee(translate('no_seller_can_pay_for_a_place'));
        $this->post(self::ADMIN . '/rule', ['rule' => [OrderOfOffers::RATING, OrderOfOffers::PRICE, OrderOfOffers::AGE]])->assertRedirect();
        $this->assertSame([OrderOfOffers::RATING, OrderOfOffers::PRICE, OrderOfOffers::AGE], app(OrderOfOffers::class)->rule());

        $this->post(self::ADMIN . '/rule', ['rule' => [OrderOfOffers::PRICE, OrderOfOffers::PRICE, 'paid']])->assertSessionHasErrors();
        $this->assertSame(OrderOfOffers::RATING, app(OrderOfOffers::class)->rule()[0]);
    }

    public function test_an_employee_without_the_catalogue_opens_none_of_it(): void
    {
        $request = $this->request(product: self::OURS, with: self::HOUSE);
        $this->asEmployee(modules: ['order']);
        foreach (['', '/find'] as $page) {
            $this->assertNotSame(200, $this->get(self::ADMIN . $page)->status(), $page);
        }
        $this->post(self::ADMIN . "/requests/$request->id/join");
        $this->post(self::ADMIN . '/rule', ['rule' => [OrderOfOffers::AGE, OrderOfOffers::PRICE, OrderOfOffers::RATING]]);

        $this->assertSame(ProductCardRequest::WAITING, $request->refresh()->status);
        $this->assertSame(OrderOfOffers::ALL, app(OrderOfOffers::class)->rule());
    }

    public function test_an_employee_of_one_country_decides_about_its_goods_only(): void
    {
        $home = HomeCountry::code();
        $other = $home === 'KW' ? 'SA' : 'KW';
        $own = $this->request(product: self::OURS, with: self::HOUSE);
        $this->asEmployee(modules: ['catalog'], country: $home);
        $this->get(self::ADMIN)->assertOk()->assertSee("id=\"pair-$own->id\"", false);
        $this->post(self::ADMIN . '/look-for')->assertNotFound();
        $this->post(self::ADMIN . '/rule', ['rule' => OrderOfOffers::ALL])->assertNotFound();

        DB::table('products')->update(['storefront_country' => $other]);
        $this->get(self::ADMIN)->assertOk()->assertDontSee("id=\"pair-$own->id\"", false);
        $this->post(self::ADMIN . "/requests/$own->id/join")->assertNotFound();
        $this->post(self::ADMIN . "/requests/$own->id/refuse", ['reason' => 'No'])->assertNotFound();
        $this->post(self::ADMIN . '/propose', ['product_id' => self::THEIRS, 'with_product_id' => self::HOUSE])->assertNotFound();
        $this->assertSame(ProductCardRequest::WAITING, $own->fresh()->status);

        DB::table('products')->update(['storefront_country' => $home]);
        $this->post(self::ADMIN . "/requests/$own->id/join")->assertRedirect();
        $this->assertCount(2, $this->places());
    }

    public function test_a_seller_asks_takes_back_and_leaves_on_the_page(): void
    {
        $this->asSeller()->get(self::VENDOR)->assertOk()->assertSee(translate('none_of_your_products_stands_beside_another_yet'));
        $this->get(self::VENDOR . '/find')->assertOk()->assertSee('Lamp 12')->assertDontSee('Lamp 13');
        $this->get(self::VENDOR . '/find?product=' . self::OURS)->assertOk()->assertSee('Lamp 13');
        $this->get(self::VENDOR . '/find?product=' . self::THEIRS)->assertNotFound();

        $this->post(self::VENDOR . '/ask', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertRedirect(route('vendor.products.cards.index'));
        $request = ProductCardRequest::query()->sole();
        $this->assertSame([WholeShop::SHOP_ID, ProductCardRequest::WAITING], [$request->seller_id, $request->status]);
        $this->post(self::VENDOR . "/requests/$request->id/withdraw")->assertRedirect();
        $this->assertSame(ProductCardRequest::WITHDRAWN, $request->refresh()->status);

        $this->allThree();
        $this->get(self::VENDOR)->assertOk()->assertSee(translate('leave_the_card'));
        $this->post(self::VENDOR . '/offers/' . ProductCardOffer::query()->where('product_id', self::OURS)->sole()->id . '/leave')->assertRedirect();
        $this->assertNotContains(self::OURS, $this->places());
    }

    public function test_one_seller_touches_nothing_of_another(): void
    {
        $this->allThree();
        $theirs = ProductCardOffer::query()->where('product_id', self::THEIRS)->sole()->id;
        $asked = $this->request(product: self::THEIRS, with: self::OURS, seller: WholeShop::OTHER_SHOP_ID);

        $this->asSeller()->post(self::VENDOR . "/offers/$theirs/leave")->assertNotFound();
        $this->post(self::VENDOR . "/requests/$asked->id/withdraw")->assertNotFound();
        $this->post(self::VENDOR . '/ask', ['product_id' => self::THEIRS, 'with_product_id' => self::HOUSE])->assertNotFound();
        $this->app()->postJson(self::APP . "/offers/$theirs/leave")->assertNotFound();
        $this->postJson(self::APP . "/requests/$asked->id/withdraw")->assertNotFound();
        $this->postJson(self::APP . '/ask', ['product_id' => self::THEIRS, 'with_product_id' => self::HOUSE])->assertNotFound();

        $this->assertCount(3, $this->places());
        $this->assertSame(ProductCardRequest::WAITING, $asked->fresh()->status);
    }

    public function test_an_employee_of_a_seller_who_may_only_look_asks_and_leaves_nothing(): void
    {
        $this->allThree();
        $offer = ProductCardOffer::query()->where('product_id', self::OURS)->sole()->id;
        $role = DB::table('seller_roles')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'name' => 'Looks', 'permissions' => json_encode(['products.view']), 'status' => 'active']);
        $employee = DB::table('seller_staff')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'seller_role_id' => $role, 'name' => 'Looks', 'email' => 'looks@example.test', 'password' => 'none', 'status' => 'active']);

        $this->asSeller()->withSession(['seller_staff_id' => $employee])->get(self::VENDOR)->assertOk()
            ->assertDontSee("/offers/$offer/leave", false);
        $this->withSession(['seller_staff_id' => $employee])->post(self::VENDOR . "/offers/$offer/leave");

        $this->assertSame(1, ProductCardOffer::query()->whereKey($offer)->count());
    }

    public function test_the_app_of_a_seller_reads_the_place_and_why_and_no_figure_of_another(): void
    {
        $this->allThree();
        $this->change(product: self::OURS, values: ['unit_price' => 90]);
        $this->change(product: self::THEIRS, values: ['unit_price' => 33.21]);
        $told = $this->app()->getJson(self::APP)->assertOk();

        $this->assertSame([true, 1, 3], [$told->json('is_on'), $told->json('total_size'), $told->json('offers.0.sellers')]);
        $this->assertSame(self::OURS, $told->json('offers.0.product.id'));
        $this->assertSame('price', $told->json('offers.0.why'));
        $this->assertGreaterThan(1, $told->json('offers.0.place'));
        $this->assertStringNotContainsString('33.21', $told->content());

        $found = $this->app(token: WholeShop::OTHER_SHOP_TOKEN)->getJson(self::APP . '/find')->assertOk()->json('products');
        $this->assertSame([], $found, 'what stands on a card already is not offered again');
    }

    public function test_the_app_of_a_seller_asks_and_reads_the_answer(): void
    {
        $found = $this->app()->getJson(self::APP . '/find?product_id=' . self::OURS)->assertOk()->json('products');
        $this->assertEqualsCanonicalizing([self::HOUSE, self::THEIRS], array_column($found, 'id'));
        $this->assertSame(['id', 'name', 'barcode', 'brand', 'thumbnail_full_url'], array_keys($found[0]));

        $this->postJson(self::APP . '/ask', ['product_id' => self::OURS])->assertForbidden()->assertJsonPath('errors.0.code', 'with_product_id');
        $id = $this->postJson(self::APP . '/ask', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertOk()->json('request.id');
        $this->postJson(self::APP . '/ask', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertForbidden()->assertJsonPath('errors.0.message', translate('these_two_products_wait_for_a_decision_already'));
        $this->asAdmin()->post(self::ADMIN . "/requests/$id/refuse", ['reason' => 'Another size']);

        $told = $this->app()->getJson(self::APP . '/requests')->assertOk();
        $this->assertSame([ProductCardRequest::REFUSED, 'Another size'], [$told->json('requests.0.status'), $told->json('requests.0.reason')]);
        $this->assertSame(0, $this->app(token: WholeShop::OTHER_SHOP_TOKEN)->getJson(self::APP . '/requests')->assertOk()->json('total_size'));
    }

    public function test_while_it_is_off_sellers_find_none_of_it_and_the_administration_may_prepare(): void
    {
        $this->turn(on: false);

        $this->asSeller()->get(self::VENDOR)->assertNotFound();
        $this->post(self::VENDOR . '/ask', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertNotFound();
        $this->app()->getJson(self::APP)->assertOk()->assertExactJson(['is_on' => false, 'total_size' => 0, 'order' => [], 'offers' => []]);
        $this->postJson(self::APP . '/ask', ['product_id' => self::OURS, 'with_product_id' => self::HOUSE])->assertNotFound();
        $this->assertSame(0, ProductCardRequest::query()->count());
        $this->asAdmin()->get(self::ADMIN)->assertOk()->assertSee(translate('customers_see_every_offer_as_a_product_of_its_own'));
        $this->get('/admin/products/list/in-house')->assertOk()->assertDontSee('data-item="product-cards"', false);
    }
}
