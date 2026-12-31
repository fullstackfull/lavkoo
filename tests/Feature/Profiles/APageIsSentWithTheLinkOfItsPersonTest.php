<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberAccounts;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** Whoever shares the page of somebody passes on the link that credits them, and the plain address where there is none. */
class APageIsSentWithTheLinkOfItsPersonTest extends ProfilesOfTheWholeShopTestCase
{
    private const LINKS = ['links.on' => true, 'links.seen' => true, 'door.on' => true, 'system.app' => true, 'system.storefronts' => true, 'storefront.open' => true];

    private PublicProfile $noor;

    private ProfileCollection $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        $this->noor = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor']);
        $this->list = ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'picks', 'title' => 'My evening']);
        $this->list->products()->attach([WholeShop::IN_HOUSE_PRODUCT => ['says' => null]]);
    }

    public function test_the_page_and_the_small_shop_are_shared_by_the_own_link_only_while_it_credits(): void
    {
        $page = url('/influencers/noor');
        $this->turnOn(self::LINKS);
        $this->get($page)->assertOk()->assertSee('data-lk-send="' . $page . '"', false)->assertSee('data-value="' . $page . '"', false);

        [$links, $product] = [app(ProfileLinks::class), "product-" . WholeShop::IN_HOUSE_PRODUCT];
        [$ofPage, $ofShop, $ofProduct] = array_map(fn (string $choice): ProfileLink => $links->make($this->noor, $choice), ['page-0', 'shop-0', $product]);
        $this->get($page)->assertOk()->assertSee('data-lk-send="' . $links->shortAddress($ofPage) . '"', false)->assertSee('<link rel="canonical" href="' . $page . '">', false);
        $this->get("$page/shop")->assertOk()->assertSee('data-lk-send="' . $links->shortAddress($ofShop) . '"', false);
        $this->get(route('product', $slug = DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('slug')))->assertOk()->assertDontSee($ofProduct->code);
        $this->get("$page/shop/$slug")->assertOk()->assertSee('data-lk-send="' . $links->shortAddress($ofProduct) . '"', false);
        $this->getJson('/api/v1/profiles/noor')->assertOk()->assertJsonPath('share_url', $links->shortAddress($ofPage))->assertJsonPath('storefront.share_url', $links->shortAddress($ofShop));

        $links->turn($ofPage, false);
        $this->get($page)->assertOk()->assertDontSee($ofPage->code)->assertSee('data-lk-send="' . $page . '"', false);
        $this->turnOn(['links.on' => false] + self::LINKS);
        $this->getJson('/api/v1/profiles/noor')->assertOk()->assertJsonPath('share_url', $page)->assertJsonPath('storefront.share_url', "$page/shop");
    }

    public function test_a_person_sends_the_own_pages_and_a_link_is_made_only_where_the_shop_lets_them(): void
    {
        $this->turnOn(self::LINKS);
        $this->joined();
        $this->asTheMember()->get(route('member.goods'))->assertOk()
            ->assertSee('data-k-share="page-0"', false)->assertSee('data-k-share="list-' . $this->list->id . '"', false)->assertSee('data-k-share="product-' . WholeShop::IN_HOUSE_PRODUCT . '"', false);
        $this->asTheMember()->postJson(route('member.share'), ['opens' => 'page-0'])->assertOk()->assertExactJson(['address' => url('/influencers/noor')]);
        $this->assertSame(0, ProfileLink::query()->count());

        $this->turnOn(['links.made' => true] + self::LINKS);
        $first = $this->asTheMember()->postJson(route('member.share'), ['opens' => 'list-' . $this->list->id])->assertOk()->json('address');
        $this->assertSame($first, $this->asTheMember()->postJson(route('member.share'), ['opens' => 'list-' . $this->list->id])->json('address'));
        $this->assertSame($first, app(ProfileLinks::class)->shortAddress(ProfileLink::query()->sole()));

        foreach (['list-999999', 'product-' . WholeShop::OTHER_PRODUCT, 'https://evil.example'] as $notTheirs) {
            $this->asTheMember()->postJson(route('member.share'), ['opens' => $notTheirs])->assertUnprocessable();
        }
    }

    public function test_a_page_customers_do_not_see_is_not_sent(): void
    {
        $this->turnOn(self::LINKS + ['links.made' => true]);
        $this->joined();
        $this->noor->update(['status' => PublicProfile::HIDDEN]);
        $this->asTheMember()->get(route('member.page'))->assertOk()->assertDontSee('data-k-share', false);
        $this->asTheMember()->postJson(route('member.share'), ['opens' => 'page-0'])->assertUnprocessable();
        $this->assertSame(0, ProfileLink::query()->count());
    }

    private function joined(): void
    {
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words', 'goods']), 'Quiet-Scents-1!');
    }

    private function asTheMember(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();

        return $this->actingAs(ProfileMember::query()->with('account')->firstOrFail()->account, 'member');
    }
}
