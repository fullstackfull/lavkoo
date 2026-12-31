<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Models\User;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Privacy\ConsentRules;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;

/** The eleven scenarios the owner accepts the profiles by, each through the pages and addresses people use, in the order they were written down. */
class TheElevenScenariosOfTheOwnerTest extends CommissionTestCase
{
    use SetsAnOperatingRule;

    private const SHOP = ['system.storefronts' => true, 'storefront.open' => true];

    private const EVERY_SURFACE = ['system.app' => true] + self::SHOP;

    private PublicProfile $seller;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        DB::table('products')->whereIn('id', [WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT, WholeShop::OTHER_PRODUCT])->update(['current_stock' => 40, 'variation' => '[]', 'choice_options' => '[]', 'colors' => '[]', 'attributes' => '[]']);
        $this->recommends($this->noor, WholeShop::IN_HOUSE_PRODUCT);
        $this->typeCalled('vendor')->update(['is_active' => true]);
        $writer = app(ProfileWriter::class);
        $this->seller = $writer->setStatus($writer->create(type: $this->typeCalled('vendor'), values: ['name' => 'Lamps of the harbour', 'slug' => 'harbour'], shop: Shop::query()->findOrFail(WholeShop::SHOP_ID)), PublicProfile::ACTIVE);
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_1_a_shop_shows_its_creators_only(): void
    {
        DB::table('business_settings')->where('type', OutsideSellers::SETTING)->update(['value' => OutsideSellers::ALONE]);
        cacheRemoveByType(type: 'business_settings');
        $this->theOwnerSwitches(influencer: true, vendor: false);
        $this->theOwnerSaves(['system.on' => 1, 'system.web' => 1, 'system.app' => 1]);
        $this->homeShows([['identity_rail', []]]);

        $this->get('/')->assertOk()->assertSee('/influencers/noor"', false)->assertDontSee('Lamps of the harbour');
        $this->get('/influencers')->assertOk()->assertSee('Noor');
        $this->get('/vendors')->assertRedirect();
        $this->get('/vendors/harbour')->assertNotFound();
        $this->assertSame(['influencers'], array_column($this->getJson('/api/v1/config')->json('identities.kinds'), 'kind'));
        $this->assertSame(['Noor'], $this->peopleInTheApp());
    }

    public function test_2_a_shop_shows_its_sellers_only(): void
    {
        $this->theOwnerSwitches(influencer: false, vendor: true);
        $this->theOwnerSaves(['system.on' => 1, 'system.web' => 1, 'system.app' => 1]);
        $this->homeShows([['identity_rail', []]]);

        $this->get('/')->assertOk()->assertSee('Lamps of the harbour')->assertDontSee('/influencers/noor"', false);
        $this->get('/influencers')->assertNotFound();
        $this->get('/influencers/noor')->assertNotFound();
        $this->get('/vendors/harbour')->assertOk()->assertSee('Lamps of the harbour');
        $this->assertSame(['Lamps of the harbour'], $this->peopleInTheApp());
    }

    public function test_3_a_shop_shows_creators_and_sellers_together(): void
    {
        $this->theOwnerSwitches(influencer: true, vendor: true);
        $this->theOwnerSaves(['system.on' => 1, 'system.web' => 1, 'system.app' => 1]);
        $this->homeShows([['identity_rail', ['of_type' => 'profile_influencer']], ['identity_rail', ['of_type' => 'profile_vendor']]]);

        $home = $this->get('/')->assertOk()->assertSee('/influencers/noor"', false)->assertSee('Lamps of the harbour')->getContent();
        $this->assertLessThan(strpos($home, 'Lamps of the harbour'), strpos($home, '/influencers/noor"'), 'in the order of the sections');
        $this->get('/influencers/noor')->assertOk();
        $this->get('/vendors/harbour')->assertOk();
        $this->assertSame(['Noor', 'Lamps of the harbour'], $this->peopleInTheApp());
    }

    public function test_4_each_account_wears_a_look_of_its_own(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda', 'slug' => 'huda']);
        $rima = $this->published('influencer', ['name' => 'Rima', 'slug' => 'rima']);
        $this->turnOn(self::EVERY_SURFACE + ['look.ground' => 'evening', 'look.shape' => 'round']);
        $this->theOwnerSaves(['look.ground' => 'lamp', 'look.shape' => 'arch', 'look.card' => 'editorial', 'look.colours' => 'rose'], of: $huda);

        $this->get('/influencers/huda')->assertOk()->assertSee('data-pc-shape="arch" data-pc-ground="lamp"', false);
        foreach (['noor', 'rima'] as $slug) {
            $this->get("/influencers/$slug")->assertOk()->assertSee('data-pc-shape="round" data-pc-ground="evening"', false);
        }
        $this->theOwnerSaves(['look.shape' => 'square', 'look.colours' => 'sea'], of: $rima);
        $this->get('/influencers/rima')->assertOk()->assertSee('data-pc-shape="square" data-pc-ground="evening"', false);
        $this->get('/influencers/huda')->assertOk()->assertSee('data-pc-shape="arch" data-pc-ground="lamp"', false);

        $colours = fn (string $slug): mixed => $this->getJson("/api/v1/profiles/$slug")->assertOk()->json('storefront.look');
        $this->assertCount(3, array_unique(array_map(static fn (string $slug): string => json_encode($colours($slug)), ['noor', 'huda', 'rima'])));
    }

    public function test_5_a_creator_shows_goods_of_the_shop_without_a_stock(): void
    {
        $this->turnOn(self::SHOP);
        $before = DB::table('products')->count();
        $this->get('/influencers/noor/shop')->assertOk()->assertSee($this->nameOf(WholeShop::IN_HOUSE_PRODUCT));
        $order = $this->buys([WholeShop::IN_HOUSE_PRODUCT], from: '/influencers/noor/shop/' . $this->slugOf(WholeShop::IN_HOUSE_PRODUCT));

        $this->assertSame(['admin', 1], [$order->seller_is, (int) $order->seller_id]);
        $this->assertSame(39, (int) DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('current_stock'));
        $this->assertSame($before, DB::table('products')->count());
        $this->assertSame([null, null], [$this->noor->fresh()->seller_id, $this->noor->fresh()->shop_id]);

        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['status' => 0]);
        $this->get('/influencers/noor/shop')->assertOk()->assertDontSee($this->nameOf(WholeShop::IN_HOUSE_PRODUCT));
    }

    public function test_6_a_creator_owns_goods_and_sells_them(): void
    {
        $this->turnOn(self::SHOP);
        $this->theOwnerChangesTheType($this->seller, 'influencer');
        $page = '/influencers/harbour/shop';
        $this->get($page)->assertOk()->assertSee($this->nameOf(WholeShop::PRODUCT))->assertDontSee($this->nameOf(WholeShop::IN_HOUSE_PRODUCT));
        $order = $this->buys([WholeShop::PRODUCT], from: "$page/" . $this->slugOf(WholeShop::PRODUCT));

        $this->assertSame(['seller', WholeShop::SHOP_ID], [$order->seller_is, (int) $order->seller_id]);
        $this->assertSame(39, (int) DB::table('products')->where('id', WholeShop::PRODUCT)->value('current_stock'));
        $this->apart();
        $this->withToken(WholeShop::SHOP_TOKEN)->getJson("/api/v3/seller/orders/$order->id")->assertOk()->assertJsonPath('0.product_id', WholeShop::PRODUCT);
        $this->apart();
        $this->assertStringNotContainsString("\"product_id\":" . WholeShop::PRODUCT, $this->withToken(WholeShop::OTHER_SHOP_TOKEN)->getJson("/api/v3/seller/orders/$order->id")->getContent());
    }

    public function test_7_one_product_stands_with_several_creators_and_has_one_stock(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda', 'slug' => 'huda']);
        $this->recommends($huda, WholeShop::IN_HOUSE_PRODUCT);
        $this->turnOn(self::SHOP + ['content.chosen_by' => true]);
        $before = [DB::table('products')->count(), DB::table('product_stocks')->count()];
        $this->get('/product/' . $this->slugOf(WholeShop::IN_HOUSE_PRODUCT))->assertOk()->assertSee('/influencers/noor')->assertSee('/influencers/huda');

        foreach (['noor', 'huda'] as $sold => $slug) {
            $this->buys([WholeShop::IN_HOUSE_PRODUCT], from: "/influencers/$slug/shop/" . $this->slugOf(WholeShop::IN_HOUSE_PRODUCT));
            $this->assertSame(39 - $sold, (int) DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('current_stock'));
        }
        $this->assertSame($before, [DB::table('products')->count(), DB::table('product_stocks')->count()]);
    }

    public function test_8_another_identity_changes_no_right_and_nothing_that_is_owed(): void
    {
        $this->real();
        [$order] = $this->theExample();
        $this->delivered($order);
        $this->approvedOf($order);
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words']), 'Quiet-Scents-1!');
        $kept = fn (): array => [
            $this->owed(), $this->left($order), ProfileCommissionLine::query()->get(['status', 'amount', 'base_amount'])->toArray(), ProfileMember::query()->get(['seller_id', 'abilities', 'status'])->toArray(),
            (array) DB::table('sellers')->find(WholeShop::SHOP_ID), DB::table('products')->where(['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID])->count(), DB::table('orders')->orderBy('id')->get()->toJson(),
        ];
        $before = $kept();
        $this->assertGreaterThan(0, $before[0]);

        $this->theOwnerChangesTheType($this->noor, 'beauty_expert');
        $this->theOwnerChangesTheType($this->seller, 'influencer');

        $this->assertEquals($before, $kept());
        $this->assertTheBooksAddUp();
        $this->get('/influencers/noor')->assertStatus(301);
        $this->followingRedirects()->get('/influencers/noor')->assertOk()->assertSee('Noor');
        $this->apart();
        $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/products/list')->assertOk();
    }

    public function test_9_the_settings_of_one_shop_leave_another_as_it_was(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->turnOn(['system.app' => true, 'look.card' => 'minimal']);
        $page = function (string $country, string $address): string {
            $this->app->forgetScopedInstances();

            return (string) $this->withHeader('X-Storefront', $country)->get($address)->getContent();
        };
        $inSaudi = fn (): array => [preg_match('/is-minimal/', $page('SA', '/influencers')), json_decode($page('SA', '/api/v1/profiles?kind=influencers'), true)['profiles'][0]['card']];
        $before = $inSaudi();

        $sheets = app(ProfileSheets::class);
        $kuwait = $sheets->keepDraft($sheets->find('store', country: 'KW'), ['look.card' => 'editorial']);
        $sheets->publish(sheet: $kuwait, seenRevision: (int) $kuwait->revision);

        $this->assertSame([1, 'minimal'], $before);
        $this->assertSame($before, $inSaudi());
        $this->assertStringContainsString('is-editorial', $page('KW', '/influencers'));
        $this->assertSame('editorial', json_decode($page('KW', '/api/v1/profiles?kind=influencers'), true)['profiles'][0]['card']);
        $this->assertSame('minimal', $sheets->find('store')->live['look.card']);
    }

    public function test_10_an_order_by_a_link_with_a_coupon_of_which_one_part_comes_back(): void
    {
        $this->agreed();
        $this->turnOn(['links.on' => true, 'links.coupons' => true, 'links.wins' => 'link']);
        $this->stage(CommissionStage::TRIAL);
        $this->stage(CommissionStage::REAL);
        config(['analytics.enabled' => true, 'analytics.privacy.require_consent' => true]);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        DB::table('products')->whereIn('id', [WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT])->update(['added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'discount' => 0, 'tax' => 0, 'minimum_order_qty' => 1, 'fulfillment_provider' => null]);
        $this->shop->row('coupons', WholeShop::PLATFORM, ['id' => 77, 'code' => 'NOOR', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'inhouse', 'added_by' => 'admin', 'seller_id' => 0, 'customer_id' => 0, 'start_date' => now()->subDay(), 'expire_date' => date('Y-m-d', strtotime('+1 month')), 'min_purchase' => 1, 'max_discount' => 1000, 'discount' => 20, 'discount_type' => 'amount', 'status' => 1, 'limit' => 9, 'audience' => null]);
        $this->noor->coupons()->create(['coupon_id' => 77]);
        $link = app(ProfileLinks::class)->make($this->noor, 'page-0');

        $order = $this->buys([WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT], from: '/go/' . $link->code, coupon: 'NOOR');
        $this->assertSame([20.0, $this->noor->id, 'link'], [(float) $order->discount_amount, (int) DB::table('profile_order_credits')->where('order_id', $order->id)->value('profile_id'), DB::table('profile_order_credits')->where('order_id', $order->id)->value('basis')]);
        $this->assertEqualsWithDelta([9.0, 9.0], $this->left($order->id), 0.0001, 'ten in the hundred of what was paid for each, the coupon taken off');

        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_details')->where('order_id', $order->id)->update(['delivery_status' => 'delivered', 'payment_status' => 'paid']);
        $line = (int) DB::table('order_details')->where(['order_id' => $order->id, 'product_id' => WholeShop::PRODUCT])->value('id');
        $this->apart();
        $this->actingAs(User::query()->findOrFail(WholeShop::CUSTOMER_ID), 'customer')->post(route('refund-store'), ['order_details_id' => $line, 'amount' => 90, 'refund_reason' => 'The colour is another one'])->assertRedirect();
        $refund = (int) DB::table('refund_requests')->where('order_details_id', $line)->value('id');
        foreach (['approved' => ['approved_note' => 'It may come back'], 'refunded' => ['payment_method' => 'cash', 'payment_info' => 'At the counter']] as $status => $more) {
            $this->apart();
            $this->asTheOwner()->postJson(route('admin.refund-section.refund.refund-status-update'), ['id' => $refund, 'refund_status' => $status] + $more)->assertOk();
        }

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund)->value('status'));
        $this->assertEqualsWithDelta([9.0, 0.0], $this->left($order->id), 0.0001, 'the part that stays goes on earning, and the other earns nothing');
        $this->assertTheBooksAddUp();
        $this->assertSame(1, DB::table('profile_order_credits')->where('order_id', $order->id)->count());
    }

    public function test_11_the_apps_are_told_the_same_settings_and_designs_as_the_website_shows(): void
    {
        $this->theOwnerSaves(array_fill_keys(['system.on', 'system.web', 'system.app', 'system.storefronts', 'storefront.open', 'door.on', 'links.on', 'links.seen', 'advice.on', 'advice.seen'], 1) + ['look.card' => 'luxury_creator', 'look.shape' => 'arch', 'look.ground' => 'evening']);
        $this->homeShows([['identity_rail', ['of_type' => 'profile_influencer', 'card' => 'circular_story']], ['identity_feature', ['profile_id' => $this->noor->id, 'limit' => 4]]]);

        $this->get('/influencers')->assertOk()->assertSee('is-luxury_creator');
        $this->get('/')->assertOk()->assertSee('lk-pc is-circular_story', false);
        $inTheApp = $this->getJson('/api/v1/profiles?kind=influencers')->assertOk()->json('profiles.0');
        $this->assertSame('luxury_creator', $inTheApp['card']);
        $page = $this->getJson('/api/v1/profiles/noor')->assertOk();
        $this->assertSame(['arch', 'evening'], [$page->json('shape'), $page->json('ground')]);
        $this->assertSame([$this->nameOf(WholeShop::IN_HOUSE_PRODUCT)], $page->json('lists.0.products.*.product.name'));
        $home = $this->getJson('/api/v1/theme/home', ['X-UI-Engine' => '3'])->assertOk();
        $this->assertSame(['identity_rail', 'identity_feature'], $home->json('sections.*.type'));
        $this->assertSame('circular_story', $home->json('sections.0.settings.people.0.card'));

        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words']), 'Quiet-Scents-1!');
        $this->apart();
        $token = $this->postJson('/api/v3/seller/auth/login', ['email' => 'noor@example.com', 'password' => 'Quiet-Scents-1!', MemberDoor::AN_APP_THAT_KNOWS_MEMBERS => 1])->assertOk()->json('token');
        $parts = $this->withToken((string) $token)->getJson('/api/v3/member/page')->assertOk()->json('parts');
        $this->assertSame(['words' => true, 'pictures' => false, 'look' => false, 'goods' => false, 'links' => true, 'new_links' => false, 'earnings' => false, 'advice' => true], $parts);
    }

    private function recommends(PublicProfile $profile, int ...$products): void
    {
        ProfileCollection::query()->create(['profile_id' => $profile->id, 'kind' => 'picks', 'title' => 'Every day'])->products()->attach($products);
    }

    private function theOwnerSwitches(bool $influencer, bool $vendor): void
    {
        foreach (['influencer' => $influencer, 'vendor' => $vendor] as $type => $isOn) {
            $this->apart();
            $this->asTheOwner()->post(route('admin.profiles.types.update', $this->typeCalled($type)), ['is_active' => (int) $isOn, 'words' => ['en' => []]])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->apart();
    }

    /** @param array<string, mixed> $settings of the shop, or of one person */
    private function theOwnerSaves(array $settings, ?PublicProfile $of = null): void
    {
        $this->apart();
        $sheet = app(ProfileSheets::class)->find(...($of === null ? ['store'] : ['profile', $of->id]));
        $this->asTheOwner()->post(route('admin.profiles.settings.save', $of === null ? [] : ['step' => 'profile', 'id' => $of->id]), ['do' => 'publish', 'seen' => (int) $sheet->revision, 'settings' => $settings])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->apart();
    }

    private function theOwnerChangesTheType(PublicProfile $of, string $type): void
    {
        $this->typeCalled($type)->update(['is_active' => true]);
        $this->apart();
        $this->asTheOwner()->post(route('admin.profiles.update', $of), ['type_id' => $this->typeCalled($type)->id, 'slug' => $of->slug, 'status' => $of->status, 'on_web' => 1, 'on_app' => 1, 'words' => ['en' => ['name' => $of->name]]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->typeCalled($type)->id, $of->fresh()->type_id);
        $this->apart();
    }

    /** @param list<array{0: string, 1: array<string, mixed>}> $sections of the home page, on the website and in the app */
    private function homeShows(array $sections): void
    {
        $theme = Theme::query()->create(['name' => 'Ours', 'slug' => 'ours', 'is_active' => true]);
        $version = ThemeVersion::query()->create(['theme_id' => $theme->id, 'label' => 'v1', 'status' => ThemeVersion::STATUS_PUBLISHED, 'published_at' => now(), 'revision' => 1, 'checksum' => 'ours']);
        foreach ($sections as $place => [$type, $settings]) {
            ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => $place + 1, 'is_visible' => true, 'settings' => $settings]);
        }
        Cache::flush();
        $this->apart();
    }

    /** @return list<string> the names in the sections of the home page of the app */
    private function peopleInTheApp(): array
    {
        $this->apart();

        return array_values(array_unique($this->getJson('/api/v1/theme/home', ['X-UI-Engine' => '3'])->assertOk()->json('sections.*.settings.people.*.name')));
    }

    /** Somebody opens the page, puts the products into the basket there and pays at the door. */
    private function buys(array $products, string $from, ?string $coupon = null): object
    {
        $this->apart();
        DB::table('carts')->delete();
        $last = (int) DB::table('orders')->max('id');
        $this->actingAs(User::query()->findOrFail(WholeShop::CUSTOMER_ID), 'customer');
        $this->withUnencryptedCookie(PrivacyGate::CONSENT_COOKIE, PrivacyGate::ACCEPTED)->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0');
        $opened = $this->get($from);
        foreach ($opened->headers->getCookies() as $cookie) {
            $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue());
        }
        foreach ($products as $product) {
            $this->post(route('cart.add'), ['id' => $product, 'quantity' => 1])->assertOk();
        }
        DB::table('cart_shippings')->delete();
        foreach (DB::table('carts')->distinct()->pluck('cart_group_id') as $group) {
            DB::table('cart_shippings')->insert(['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 12]);
        }
        $address = DB::table('shipping_addresses')->where('customer_id', WholeShop::CUSTOMER_ID)->value('id');
        $this->withSession(['address_id' => $address, 'billing_address_id' => $address]);
        $coupon === null || $this->post(route('coupon.apply'), ['code' => $coupon], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('status', 1);
        $this->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])->assertRedirect();
        $order = DB::table('orders')->where('id', '>', $last)->sole();
        $this->apart();

        return $order;
    }

    private function nameOf(int $product): string
    {
        return (string) DB::table('products')->where('id', $product)->value('name');
    }

    private function slugOf(int $product): string
    {
        return (string) DB::table('products')->where('id', $product)->value('slug');
    }

    /** What comes next is asked by somebody else. */
    private function apart(): void
    {
        $this->flushHeaders();
        $this->flushSession();
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }
    }
}
