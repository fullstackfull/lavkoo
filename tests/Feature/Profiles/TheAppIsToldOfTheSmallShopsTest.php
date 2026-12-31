<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileWriter;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\PublicAnswers\WholeShop;

/** The customer app is told of the small shop behind a page while it is open, and of the products of the shop in it; before that its answers are what they were. */
class TheAppIsToldOfTheSmallShopsTest extends ProfilesOfTheWholeShopTestCase
{
    private const PAGE = '/api/v1/profiles/noor';

    private const GOODS = '/api/v1/profiles/noor/goods';

    private const OPEN = ['system.app' => true, 'system.storefronts' => true, 'storefront.open' => true];

    private PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noor = $this->published('influencer', ['name' => 'Noor', 'slug' => 'noor', 'headline' => 'Little, and good']);
        ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'routine', 'title' => 'My evening'])->products()
            ->attach([WholeShop::PRODUCT => ['says' => 'I take it every evening'], WholeShop::IN_HOUSE_PRODUCT => ['says' => null]]);
    }

    /** @param array<string, mixed> $more */
    protected function turnOn(array $more = []): void
    {
        parent::turnOn($more);
        // Within one test the router keeps the controller of the request before, with the settings it read.
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            str_starts_with($name, 'api.v1.profiles') && $route->flushController();
        }
    }

    public function test_while_it_is_closed_the_answers_are_what_they_were(): void
    {
        $this->turnOn(['system.app' => true]);
        // A product that is read for the first time carries its seller along, which is so in every list of the app and is kept for a while after.
        $this->getJson(self::PAGE)->assertOk();
        $before = $this->getJson(self::PAGE)->assertOk()->assertJsonMissingPath('storefront')->json();

        foreach ([['system.storefronts' => true], ['storefront.open' => true]] as $settings) {
            $this->turnOn(['system.app' => true] + $settings);
            $this->assertSame($before, $this->getJson(self::PAGE)->assertOk()->json());
            $this->getJson(self::GOODS)->assertNotFound();
        }

        $this->turnOn(self::OPEN);
        $this->assertSame($before, collect($this->getJson(self::PAGE)->assertOk()->json())->except('storefront')->all());

        $this->turnOn(['system.app' => false] + self::OPEN);
        $this->getJson(self::PAGE)->assertNotFound();
        $this->getJson(self::GOODS)->assertNotFound();
    }

    public function test_an_open_one_is_told_with_its_lists_and_its_way_back(): void
    {
        $this->turnOn(self::OPEN);
        $this->getJson(self::PAGE)->assertOk()->assertJsonPath('lists.0.title', 'My evening')
            ->assertJsonPath('storefront', ['is_open' => true, 'way_back' => true, 'sells_all' => false, 'look' => [], 'share_url' => url('/influencers/noor/shop')]);

        $this->turnOn(self::OPEN + ['storefront.way_back' => false]);
        $this->getJson(self::PAGE)->assertOk()->assertJsonPath('storefront.way_back', false);

        $this->noor->update(['status' => PublicProfile::HIDDEN]);
        $this->getJson(self::PAGE)->assertNotFound();
        $this->getJson(self::GOODS)->assertNotFound();
    }

    public function test_its_look_is_told_in_the_words_of_the_app_and_can_be_read(): void
    {
        $shop = ExperienceContract::defaults();
        foreach (array_slice(ProfileSettingRegistry::COLOURS, 1) as $colours) {
            $this->turnOn(self::OPEN + ['look.colours' => $colours, 'look.letters' => 'strong']);
            $look = $this->getJson(self::PAGE)->assertOk()->json('storefront.look');

            $this->assertSame('800', $look['typography']['heading_weight'], $colours);
            $this->assertNotSame($look['light']['primary'], $look['dark']['primary'], $colours);
            foreach (['light', 'dark'] as $mode) {
                $this->assertSame([], array_diff_key($look[$mode], $shop[$mode]), $colours);
            }
            $this->assertSame([], (new ExperienceContrast())->failures(array_replace_recursive($shop, $look)), $colours);
        }
    }

    public function test_the_goods_are_the_products_of_the_shop_as_the_app_reads_them_everywhere(): void
    {
        $this->turnOn(self::OPEN);
        $all = $this->getJson(self::GOODS)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('page', 1)->assertJsonPath('last_page', 1);
        $this->assertEqualsCanonicalizing([WholeShop::PRODUCT, WholeShop::IN_HOUSE_PRODUCT], $all->json('products.*.id'));

        $inTheList = collect($this->getJson(self::PAGE)->json('lists.0.products.*.product'))->keyBy('id');
        foreach ($all->json('products') as $product) {
            $this->assertSame(collect($inTheList[$product['id']])->except('seller')->all(), collect($product)->except('seller')->all());
        }

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['unit_price' => 321.5, 'status' => 1]);
        $this->assertEquals(321.5, collect($this->getJson(self::GOODS)->json('products'))->firstWhere('id', WholeShop::PRODUCT)['unit_price']);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT], $this->getJson(self::GOODS)->json('products.*.id'));
    }

    public function test_the_search_finds_their_goods_alone(): void
    {
        $this->turnOn(self::OPEN);
        DB::table('products')->update(['name' => 'Night oil']);
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['name' => 'Morning balm']);

        $this->assertSame([WholeShop::PRODUCT], $this->getJson(self::GOODS . '?q=oil')->assertOk()->json('products.*.id'));
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT], $this->getJson(self::GOODS . '?q=balm')->assertOk()->json('products.*.id'));
        $this->getJson(self::GOODS . '?q=nothing-of-this-name')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('products', []);
        $this->getJson(self::GOODS . '?q[]=oil')->assertOk()->assertJsonPath('total', 2);
        $this->getJson(self::GOODS . '?page=9')->assertOk()->assertJsonPath('products', []);
    }

    public function test_a_product_of_another_country_is_not_in_there(): void
    {
        $this->turnOn(self::OPEN);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['storefront_country' => 'KW']);
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['storefront_country' => 'SA']);

        foreach (['KW' => WholeShop::PRODUCT, 'SA' => WholeShop::IN_HOUSE_PRODUCT] as $country => $product) {
            $here = $this->withHeader('X-Storefront', $country);
            $this->assertSame([$product], $here->getJson(self::GOODS)->assertOk()->json('products.*.id'), $country);
            $this->assertSame([$product], $here->getJson(self::PAGE)->assertOk()->json('lists.0.products.*.product.id'), $country);
        }
    }

    public function test_a_shop_shows_all_it_sells_and_an_earlier_address_still_answers(): void
    {
        $this->turnOn(self::OPEN);
        $this->typeCalled('vendor')->update(['is_active' => true]);
        $writer = app(ProfileWriter::class);
        $profile = $writer->setStatus($writer->create(type: $this->typeCalled('vendor'), values: [], shop: Shop::query()->findOrFail(WholeShop::SHOP_ID)), PublicProfile::ACTIVE);

        $this->getJson("/api/v1/profiles/$profile->slug")->assertOk()->assertJsonPath('storefront.sells_all', true);
        $sold = $this->getJson("/api/v1/profiles/$profile->slug/goods")->assertOk()->json('products.*.id');
        $this->assertContains(WholeShop::PRODUCT, $sold);
        $this->assertNotContains(WholeShop::OTHER_PRODUCT, $sold);

        $writer->change($this->noor, ['slug' => 'noor-beauty']);
        $this->getJson(self::GOODS)->assertOk()->assertJsonPath('total', 2);
    }

    public function test_it_is_asked_for_as_seldom_as_its_neighbours(): void
    {
        $of = static fn (string $name): array => Route::getRoutes()->getByName($name)->gatherMiddleware();

        $this->assertSame($of('api.v1.profiles.show'), $of('api.v1.profiles.goods'));
        $this->assertContains('throttle:60,1', $of('api.v1.profiles.goods'));
    }
}
