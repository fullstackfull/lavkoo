<?php

namespace Tests\Feature\Profiles;

use App\Http\Controllers\Web\ProfileController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Models\User;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileStorefront;
use App\Services\Profiles\ProfileWriter;
use App\Services\Profiles\StorefrontLook;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** The page of somebody as a small shop: closed until the shop opens it, showing the products of the shop alone, and buying nowhere but in the one basket. */
class ASmallShopOfSomebodySellsThroughTheShopTest extends ProfilesOfTheWholeShopTestCase
{
    private const HOME = '/influencers/noor/shop';

    private const OPEN = ['system.storefronts' => true, 'storefront.open' => true];

    private PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noor = $this->published('influencer', ['name' => 'Noor <Test>', 'slug' => 'noor', 'headline' => 'Little, and good']);
        ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'routine', 'title' => 'My evening'])->products()
            ->attach([WholeShop::PRODUCT => ['says' => 'I take it every evening'], WholeShop::IN_HOUSE_PRODUCT => ['says' => null]]);
    }

    public function test_while_it_is_closed_nothing_of_it_is_there(): void
    {
        foreach ([[], ['system.storefronts' => true], ['storefront.open' => true]] as $settings) {
            $this->turnOn($settings);
            $this->get(self::HOME)->assertNotFound();
            $this->get($this->inside(WholeShop::PRODUCT))->assertNotFound();
            $this->get('/influencers/noor')->assertOk()->assertDontSee(url(self::HOME));
            $this->assertNotContains(url(self::HOME), app(ProfileDirectory::class)->addresses());
        }
        $this->get('/shop-cart')->assertOk()->assertDontSee('lk-way-back')->assertDontSee('lk-own-');
    }

    public function test_it_is_closed_where_the_profiles_are_off_and_where_the_profile_is_not_shown(): void
    {
        $this->turnOn(self::OPEN + ['system.on' => false]);
        $this->get(self::HOME)->assertNotFound();

        $this->turnOn(self::OPEN);
        $this->get(self::HOME)->assertOk();
        foreach ([PublicProfile::DRAFT, PublicProfile::HIDDEN, PublicProfile::SUSPENDED] as $status) {
            $this->noor->update(['status' => $status]);
            $this->get(self::HOME)->assertNotFound();
            $this->get($this->inside(WholeShop::PRODUCT))->assertNotFound();
        }
    }

    public function test_one_type_or_one_profile_may_have_it_and_another_not(): void
    {
        $this->published('influencer', ['name' => 'Huda', 'slug' => 'huda']);
        $this->turnOn(['system.storefronts' => true]);
        $this->sayFor('profile', $this->noor->id, ['storefront.open' => true]);
        $this->get(self::HOME)->assertOk();
        $this->get('/influencers/huda/shop')->assertNotFound();

        $this->sayFor('type', $this->noor->type_id, ['storefront.open' => true]);
        $this->sayFor('profile', $this->noor->id, ['storefront.open' => false]);
        $this->get(self::HOME)->assertNotFound();
        $this->get('/influencers/huda/shop')->assertOk();
    }

    public function test_only_the_master_role_opens_the_small_shops_at_all(): void
    {
        $asked = ProfileSettingRegistry::withTheSwitchesOf(values: ['system.storefronts' => true, 'storefront.open' => true], live: []);

        $this->assertSame(['storefront.open' => true], $asked);
    }

    public function test_it_has_a_head_of_its_own_and_every_product_leads_to_its_page_in_there(): void
    {
        $this->turnOn(self::OPEN);

        $this->get('/influencers/noor')->assertOk()->assertSee(url(self::HOME));
        $this->get(self::HOME)->assertOk()
            ->assertSee('class="lk-own-head__who"', false)->assertSee('Noor &lt;Test&gt;', false)->assertDontSee('<Test>', false)
            ->assertSee('<title>The shop of Noor &lt;Test&gt;</title>', false)->assertSee('My evening')->assertSee('I take it every evening')
            ->assertSee(url($this->inside(WholeShop::PRODUCT)))->assertSee(url($this->inside(WholeShop::IN_HOUSE_PRODUCT)))->assertDontSee(route('product', $this->slugOf(WholeShop::PRODUCT)) . '"', false)
            ->assertSee('data-lk-own-basket', false)->assertDontSee('lk-top__departments')->assertDontSee('lk-dock__tab', false)
            ->assertSee('<link rel="canonical" href="' . url(self::HOME) . '">', false);
        $this->assertContains(url(self::HOME), app(ProfileDirectory::class)->addresses());
    }

    public function test_the_page_of_a_product_in_there_is_the_page_of_the_shop_with_a_way_back(): void
    {
        $this->turnOn(self::OPEN);
        $own = route('product', $this->slugOf(WholeShop::PRODUCT));
        $inShop = $this->get($own)->assertOk()->getContent();
        $inside = $this->get($this->inside(WholeShop::PRODUCT))->assertOk()->assertSee('lk-own-back')->assertSee(url(self::HOME))->assertSee('I take it every evening')
            ->assertSee('Noor &lt;Test&gt;</title>', false)->getContent();

        $this->assertSame($this->canonicalsOf($inShop), $this->canonicalsOf($inside));
        $this->assertCount(1, $this->canonicalsOf($inside));
        $this->assertSame($this->priceIn($inShop), $this->priceIn($inside));
        $this->assertStringContainsString('name="id" value="' . WholeShop::PRODUCT . '"', $inside);
        $this->assertStringNotContainsString('lk-own-', $inShop);
    }

    public function test_a_product_that_is_not_theirs_or_not_on_sale_is_not_in_there(): void
    {
        $this->turnOn(self::OPEN);
        $this->get($this->inside(WholeShop::OTHER_PRODUCT))->assertNotFound();
        $this->get(self::HOME . '/nothing-of-this-name')->assertNotFound();

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);
        $this->get(self::HOME)->assertOk()->assertDontSee('I take it every evening')->assertDontSee(url($this->inside(WholeShop::PRODUCT)));
        $this->get(self::HOME . '?q=' . urlencode($this->nameOf(WholeShop::PRODUCT)))->assertOk()->assertDontSee(url($this->inside(WholeShop::PRODUCT)));
        $this->get($this->inside(WholeShop::PRODUCT))->assertNotFound();
    }

    public function test_a_product_of_another_country_is_not_in_there(): void
    {
        $this->turnOn(self::OPEN);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['storefront_country' => 'KW']);
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['storefront_country' => 'SA']);
        $goodsIn = fn (string $country, string $currency): array => (new StorefrontContext(country: $country, currency: $currency, storefrontsEnabled: true))
            ->serve(fn (): array => app(ProfileStorefront::class)->goods($this->noor)->pluck('id')->all());

        $this->assertSame([WholeShop::PRODUCT], $goodsIn('KW', 'KWD'));
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT], $goodsIn('SA', 'SAR'));

        $this->withHeader('X-Storefront', 'SA');
        $this->get($this->inside(WholeShop::IN_HOUSE_PRODUCT))->assertOk();
        $this->get($this->inside(WholeShop::PRODUCT))->assertNotFound();
    }

    public function test_the_search_finds_their_goods_alone(): void
    {
        $this->turnOn(self::OPEN);
        DB::table('products')->update(['name' => 'Night oil']);
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['name' => 'Morning balm']);

        $this->get(self::HOME . '?q=oil')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee(url($this->inside(WholeShop::PRODUCT)))->assertDontSee(url($this->inside(WholeShop::IN_HOUSE_PRODUCT)))->assertDontSee($this->slugOf(WholeShop::OTHER_PRODUCT));
        $this->get(self::HOME . '?q=balm')->assertOk()->assertSee(url($this->inside(WholeShop::IN_HOUSE_PRODUCT)))->assertDontSee(url($this->inside(WholeShop::PRODUCT)));
        $this->get(self::HOME . '?q=' . urlencode('<b>none</b>'))->assertOk()->assertSee('&lt;b&gt;none&lt;/b&gt;', false)->assertDontSee('<b>none</b>', false);
        $this->get(self::HOME . '?q[]=oil')->assertOk();
    }

    public function test_a_shop_shows_its_own_goods_in_there(): void
    {
        $this->turnOn(self::OPEN);
        $this->typeCalled('vendor')->update(['is_active' => true]);
        $writer = app(ProfileWriter::class);
        $profile = $writer->setStatus($writer->create(type: $this->typeCalled('vendor'), values: [], shop: Shop::query()->findOrFail(WholeShop::SHOP_ID)), PublicProfile::ACTIVE);

        $this->get("/vendors/$profile->slug/shop")->assertOk()->assertSee(url("/vendors/$profile->slug/shop/" . $this->slugOf(WholeShop::PRODUCT)))->assertDontSee($this->slugOf(WholeShop::OTHER_PRODUCT));
        $this->get("/vendors/$profile->slug/shop/" . $this->slugOf(WholeShop::PRODUCT))->assertOk();
    }

    public function test_the_basket_and_the_checkout_are_those_of_the_shop_with_one_line_that_leads_back(): void
    {
        $this->turnOn(self::OPEN + ['look.colours' => 'rose', 'look.letters' => 'strong']);
        $this->actingAs(User::query()->findOrFail(WholeShop::CUSTOMER_ID), 'customer');
        $before = $this->get('/shop-cart')->assertOk()->assertDontSee('lk-way-back')->getContent();

        $this->get(self::HOME)->assertOk()->assertSee(route('shop-cart'));
        $after = $this->get('/shop-cart')->assertOk()->assertSee('lk-way-back')->assertSee(url(self::HOME))->assertSee('Your order is with')->getContent();
        $this->assertSame($this->lookOf($before), $this->lookOf($after));
        $this->assertSame($this->summaryOf($before), $this->summaryOf($after));
        $this->get('/')->assertOk()->assertDontSee('lk-way-back');
        $this->get('/product/' . $this->slugOf(WholeShop::PRODUCT))->assertOk()->assertDontSee('lk-way-back')->assertDontSee('lk-own-');

        $this->letTheOrderGoOn();
        $this->get('/checkout-details')->assertOk()->assertSee('lk-way-back')->assertSee('Your order is with');
        $address = DB::table('shipping_addresses')->where('customer_id', WholeShop::CUSTOMER_ID)->value('id');
        $this->withSession(['address_id' => $address, 'billing_address_id' => $address])->get('/checkout-payment')->assertOk()->assertSee('lk-way-back')->assertSee('Your order is with');

        $this->withoutMiddleware(VerifyCsrfToken::class)->post('/leave-the-small-shop')->assertRedirect();
        $this->get('/shop-cart')->assertOk()->assertDontSee('lk-way-back');
    }

    public function test_what_is_put_into_the_basket_there_lies_in_the_basket_of_the_shop_at_its_price(): void
    {
        $this->turnOn(self::OPEN);
        $this->actingAs(User::query()->findOrFail(WholeShop::CUSTOMER_ID), 'customer');
        DB::table('carts')->delete();
        $columns = ['product_id', 'price', 'discount', 'quantity', 'seller_id', 'seller_is'];
        $put = function () use ($columns): array {
            $this->withoutMiddleware(VerifyCsrfToken::class)->post(route('cart.add'), ['id' => WholeShop::IN_HOUSE_PRODUCT, 'quantity' => 1])->assertOk();
            $line = DB::table('carts')->sole($columns);
            DB::table('carts')->delete();

            return (array) $line;
        };

        $asInTheShop = $put();
        $this->get($this->inside(WholeShop::IN_HOUSE_PRODUCT))->assertOk()->assertSee(route('cart.add'));
        $this->assertSame($asInTheShop, $put());
        $this->assertSame(WholeShop::IN_HOUSE_PRODUCT, (int) $asInTheShop['product_id']);
    }

    public function test_the_way_back_goes_when_the_small_shop_closes_or_time_has_passed_or_nobody_wants_it(): void
    {
        $this->turnOn(self::OPEN);
        $this->get(self::HOME)->assertOk();
        $this->travel(4)->hours();
        $this->get('/shop-cart')->assertDontSee('lk-way-back');
        $this->travelBack();

        $this->get(self::HOME)->assertOk();
        $this->turnOn(self::OPEN + ['storefront.way_back' => false]);
        $this->get('/shop-cart')->assertDontSee('lk-way-back');

        $this->turnOn(self::OPEN);
        $this->get('/shop-cart')->assertSee('lk-way-back');
        $this->noor->update(['status' => PublicProfile::HIDDEN]);
        $this->get('/shop-cart')->assertDontSee('lk-way-back')->assertDontSee('Noor');
    }

    public function test_its_colours_are_read_easily_and_come_from_what_the_shop_allows(): void
    {
        $experience = ExperienceContract::defaults();
        foreach (array_slice(ProfileSettingRegistry::COLOURS, 1) as $colours) {
            $this->turnOn(self::OPEN + ['look.colours' => $colours]);
            $worn = app(StorefrontLook::class)->worn(experience: $experience, of: $this->noor);
            $this->assertNotSame($experience['light']['primary'], $worn['light']['primary'], $colours);
            $this->assertSame([], (new ExperienceContrast())->failures($worn), $colours);
            $this->assertSame([], (new ExperienceContrast())->glassIsTooClearIn($worn), $colours);
            $this->assertSame(array_keys($experience['light']), array_keys(array_replace($experience['light'], $worn['light'])), $colours);
        }

        $this->turnOn(self::OPEN + ['look.colours' => 'rose', 'look.letters' => 'fine', 'limits.colours' => ['sea'], 'limits.letters' => ['shop']]);
        $this->assertSame($experience, app(StorefrontLook::class)->worn(experience: $experience, of: $this->noor));
        $this->assertSame(['shop', 'sea'], app(ProfileSettings::class)->choicesOf('look.colours'));
    }

    public function test_a_draft_of_a_profile_shows_its_small_shop_before_it_opens(): void
    {
        $this->turnOn(['system.storefronts' => true]);
        $sheets = app(ProfileSheets::class);
        $token = $sheets->previewToken($sheets->keepDraft($sheets->find('profile', $this->noor->id), ['look.colours' => 'sea']));

        $this->get(self::HOME . '?' . ProfileController::PREVIEW . '=' . $token)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('lk-own-head');
        $this->app->forgetScopedInstances();
        $this->get(self::HOME)->assertNotFound();
        $this->get('/shop-cart')->assertDontSee('lk-way-back');
    }

    public function test_an_earlier_address_leads_to_the_small_shop(): void
    {
        $this->turnOn(self::OPEN);
        app(ProfileWriter::class)->change($this->noor, ['slug' => 'noor-beauty']);
        $slug = $this->slugOf(WholeShop::PRODUCT);

        $this->get(self::HOME)->assertStatus(301)->assertRedirect('/influencers/noor-beauty/shop');
        $this->get(self::HOME . "/$slug")->assertStatus(301)->assertRedirect("/influencers/noor-beauty/shop/$slug");
    }

    /** @param array<string, mixed> $values */
    private function sayFor(string $step, int $id, array $values): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft($sheets->find($step, $id), $values);
        $sheets->publish(sheet: $sheet, seenRevision: (int) $sheet->revision);
        $this->app->forgetScopedInstances();
    }

    private function letTheOrderGoOn(): void
    {
        DB::table('cart_shippings')->delete();
        DB::table('cart_shippings')->insert(['cart_group_id' => WholeShop::CUSTOMER_ID . '-group', 'shipping_method_id' => 1, 'shipping_cost' => 12]);
    }

    private function inside(int $product): string
    {
        return self::HOME . '/' . $this->slugOf($product);
    }

    private function slugOf(int $product): string
    {
        return (string) DB::table('products')->where('id', $product)->value('slug');
    }

    private function nameOf(int $product): string
    {
        return (string) DB::table('products')->where('id', $product)->value('name');
    }

    /** @return list<string> */
    private function canonicalsOf(string $page): array
    {
        preg_match_all('~<link rel="canonical" href="([^"]+)"~', $page, $found);

        return $found[1];
    }

    private function priceIn(string $page): string
    {
        return preg_match('~"offers":\{[^}]+\}~', $page, $found) === 1 ? $found[0] : $this->fail('The page names no price.');
    }

    private function lookOf(string $page): string
    {
        return preg_match('~<style id="lk-experience">.*?</style>~s', $page, $found) === 1 ? $found[0] : '';
    }

    private function summaryOf(string $page): string
    {
        return preg_match('~id="cart-summary">.*?id="get-cart-select-cart-items"~s', $page, $found) === 1 ? $found[0] : $this->fail('The page has no basket.');
    }
}
