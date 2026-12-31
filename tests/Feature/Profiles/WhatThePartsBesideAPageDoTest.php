<?php

namespace Tests\Feature\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\DeepLink\AppLinkService;
use App\Services\DeepLink\DeepLinkResolver;
use App\Services\Profiles\AlikeProfiles;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\Credit\ProfileCoupons;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** A whole category or brand for a list, the addresses that open the app, and the coupon of a person in the basket. */
class WhatThePartsBesideAPageDoTest extends CommissionTestCase
{
    use LetsAMemberIn;

    public function test_as_shipped_none_of_them_is_there(): void
    {
        $this->asTheOwner()->getJson(route('admin.profiles.goods.find', ['category' => 1]))->assertOk()->assertExactJson(['goods' => []]);
        $this->asTheOwner()->get(route('admin.profiles.edit', $this->noor))->assertOk()->assertDontSee('data-k-goods-group', false);
        $this->assertNotContains('/influencers/*', app(AppLinkService::class)->paths(AppLinkService::PLATFORM_IOS));
        $this->assertSame('web', app(DeepLinkResolver::class)->resolve(url('/influencers/noor'))['target']);
        $this->assertNull(app(ProfileCoupons::class)->ofTheOpenedLink(request: $this->withTheLinkOfNoor(), customerId: WholeShop::CUSTOMER_ID));
    }

    public function test_a_whole_category_or_brand_is_offered_to_a_list(): void
    {
        $this->turnOn(['content.whole_groups' => true, 'door.on' => true]);
        DB::table('categories')->insert(['parent_id' => 1, 'position' => 1, 'home_status' => 1, 'priority' => 1, 'id' => 7, 'name' => 'Lamps for a desk', 'slug' => 'lamps-for-a-desk', 'icon' => 'icon.png']);
        DB::table('brands')->insert(['id' => 9, 'name' => 'Light', 'slug' => 'light', 'status' => 1]);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['category_id' => 1, 'sub_category_id' => 7, 'brand_id' => 9]);
        $found = fn (array $of): array => array_column($this->asTheOwner()->getJson(route('admin.profiles.goods.find', $of))->assertOk()->json('goods'), 'id');

        $this->assertSame([WholeShop::PRODUCT], $found(['category' => 7]), 'a category beneath another counts');
        $this->assertSame([WholeShop::PRODUCT], $found(['brand' => 9]));
        $this->assertSame([], $found(['brand' => 1, 'category' => 7]), 'both together are asked for together');
        $this->assertEqualsCanonicalizing(Product::query()->active()->pluck('id')->all(), $found(['category' => 1]));
        $this->assertSame([], $found([]));

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);
        $this->assertSame([], $found(['brand' => 9]), 'what is not on sale is not offered');
        $this->asTheOwner()->get(route('admin.profiles.edit', $this->noor))->assertOk()->assertSee('data-k-goods-group', false);
        $member = $this->letIn($this->noor);
        $this->asTheMember($member)->getJson('/my-page/goods/find?category=1')->assertOk()->assertJsonMissing(['goods' => []]);
    }

    public function test_the_address_of_a_page_opens_the_app(): void
    {
        $this->turnOn(['open_app.on' => true, 'system.app' => true]);
        $paths = app(AppLinkService::class)->paths(AppLinkService::PLATFORM_IOS);
        $this->assertContains('/influencers/*', $paths);
        $this->assertContains('/product/*', $paths, 'what opened the app before still does');
        $answer = app(DeepLinkResolver::class)->resolve(url('/influencers/noor'));
        $this->assertSame([true, 'identity', 'noor'], [$answer['resolved'], $answer['target'], $answer['parameter']]);

        DB::table('profile_types')->where('prefix', 'influencers')->update(['is_active' => false]);
        $this->assertNotContains('/influencers/*', app(AppLinkService::class)->paths(AppLinkService::PLATFORM_IOS));
    }

    public function test_the_coupon_of_a_person_waits_in_the_basket_of_who_opened_the_link(): void
    {
        $this->turnOn(['links.on' => true, 'links.enter_code' => true]);
        $coupon = DB::table('coupons')->where(['added_by' => 'admin', 'customer_id' => 0])->first();
        DB::table('coupons')->where('id', $coupon->id)->update(['code' => 'NOOR5', 'start_date' => now()->subDay(), 'expire_date' => now()->addWeek()]);
        $waits = fn (Request $request): ?array => app(ProfileCoupons::class)->ofTheOpenedLink(request: $request, customerId: WholeShop::CUSTOMER_ID);
        $opened = $this->withTheLinkOfNoor();
        $this->assertNull($waits($opened), 'a person without a coupon');

        $this->noor->coupons()->create(['coupon_id' => $coupon->id]);
        $this->assertSame('NOOR5', $waits($opened)['code']);
        $this->assertNull($waits(Request::create('/shop-cart')), 'nobody opened a link');

        DB::table('coupons')->where('id', $coupon->id)->update(['customer_id' => WholeShop::STRANGER_ID]);
        $this->assertNull($waits($opened), 'a coupon of another customer is not told');
        DB::table('coupons')->where('id', $coupon->id)->update(['customer_id' => 0, 'expire_date' => now()->subDay()]);
        $this->assertNull($waits($opened));
    }

    public function test_others_like_somebody_stand_at_the_end_of_the_page(): void
    {
        $list = fn (PublicProfile $page, array $goods) => ProfileCollection::query()->create(['profile_id' => $page->id, 'kind' => 'picks', 'is_shown' => true])->products()->attach($goods);
        [$sara, $hind] = array_map(fn (string $name): PublicProfile => $this->published('influencer', ['name' => $name]), ['Sara', 'Hind']);
        $expert = $this->published('beauty_expert', ['name' => 'Doctor Lamis']);
        $list($this->noor, [WholeShop::PRODUCT, WholeShop::IN_HOUSE_PRODUCT]);
        $list($expert, [WholeShop::PRODUCT]);
        $list($hind, [WholeShop::PRODUCT, WholeShop::IN_HOUSE_PRODUCT]);
        $names = fn (): array => app(AlikeProfiles::class)->of($this->noor)->pluck('name')->all();
        $this->assertSame([], $names());
        $this->asACustomer()->get('/influencers/noor')->assertOk()->assertDontSee('lk-person__alike', false);

        $this->turnOn(['show.alike' => true, 'system.app' => true]);
        $this->assertSame(['Hind', 'Doctor Lamis', 'Sara'], $names(), 'the most products in common, then the kind');
        $this->asACustomer()->get('/influencers/noor')->assertOk()->assertSee('lk-person__alike', false);
        $this->getJson('/api/v1/profiles/noor')->assertOk()->assertJsonPath('alike.0.name', 'Hind');

        $sara->forceFill(['status' => PublicProfile::DRAFT])->save();
        $expert->forceFill(['on_web' => false])->save();
        $this->assertSame(['Hind'], $names());
    }

    private function withTheLinkOfNoor(): Request
    {
        $link = ProfileLink::query()->firstOrCreate(['code' => 'noor-link'], ['profile_id' => $this->noor->id, 'campaign_id' => $this->noor->id, 'opens' => ProfileLink::PAGE, 'opens_id' => 0, 'is_active' => true]);
        $request = Request::create('/shop-cart');
        $request->headers->set(OpenedLink::HEADER, OpenedLink::word($link));
        $request->headers->set(PrivacyGate::APP_HEADER, PrivacyGate::ACCEPTED);

        return $request;
    }
}
