<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileFollower;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Models\ShopFollower;
use App\Models\User;
use App\Services\Profiles\ProfileFollowing;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Support\PublicAnswers\WholeShop;

/** A person without a shop is followed like a shop is, the number is one of customers, and nobody is written to. */
class ACustomerFollowsSomebodyTest extends ProfilesOfTheWholeShopTestCase
{
    use LetsAMemberIn;

    private const ON = ['system.app' => true, 'following.on' => true, 'directory.followers' => true];

    private PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();
        ProfileFollower::query()->delete();
        ShopFollower::query()->delete();
        $this->noor = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor', 'on_app' => true]);
    }

    public function test_nobody_is_followed_before_the_shop_turns_it_on(): void
    {
        $this->turnOn(['system.app' => true, 'directory.followers' => true]);
        $this->asA(WholeShop::CUSTOMER_ID)->get('/influencers/noor')->assertOk()->assertDontSee('follow-somebody', false);
        $this->asA(WholeShop::CUSTOMER_ID)->post("/follow-somebody/{$this->noor->id}", ['follow' => 1])->assertNotFound();
        $this->appOf(WholeShop::CUSTOMER_ID)->postJson('/api/v1/profiles/noor/follow', ['follow' => 1])->assertNotFound();
        $this->assertArrayNotHasKey('follows', $this->getJson('/api/v1/profiles/noor')->assertOk()->json());
        $this->assertSame(0, ProfileFollower::query()->count());
    }

    public function test_the_number_is_the_customers_who_follow_and_nothing_where_there_is_none(): void
    {
        $this->turnOn(self::ON);
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->assertArrayNotHasKey('followers', $this->getJson('/api/v1/profiles/noor')->json());

        foreach ([WholeShop::CUSTOMER_ID, WholeShop::CUSTOMER_ID, WholeShop::STRANGER_ID] as $customer) {
            $this->asA($customer)->post("/follow-somebody/{$this->noor->id}", ['follow' => 1])->assertRedirect('/influencers/noor');
        }
        $this->assertSame(2, $this->getJson('/api/v1/profiles/noor')->json('followers'));
        $this->asA(WholeShop::CUSTOMER_ID)->get('/influencers/noor')->assertOk()->assertSee(translate('followers') . ': 2')->assertSee('aria-pressed="true"', false);
        $this->asA(WholeShop::CUSTOMER_ID)->post("/follow-somebody/{$this->noor->id}", ['follow' => 0]);
        $this->assertSame([WholeShop::STRANGER_ID], ProfileFollower::query()->pluck('user_id')->all());

        $this->turnOn(['directory.followers' => false] + self::ON);
        $this->assertSame([], app(ProfileFollowing::class)->shownOf(collect([$this->noor->fresh()])));
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_the_page_of_a_shop_has_the_followers_of_the_shop(): void
    {
        $this->turnOn(self::ON);
        $shop = app(ProfileWriter::class)->create(type: $this->typeCalled('vendor'), values: ['slug' => 'a-shop', 'on_app' => true], shop: Shop::query()->findOrFail(WholeShop::SHOP_ID));
        app(ProfileWriter::class)->setStatus($shop, PublicProfile::ACTIVE);
        $this->typeCalled('vendor')->update(['is_active' => true]);
        ShopFollower::query()->create(['user_id' => WholeShop::STRANGER_ID, 'shop_id' => WholeShop::SHOP_ID]);
        $this->appOf(WholeShop::CUSTOMER_ID)->postJson('/api/v1/profiles/a-shop/follow', ['follow' => 1])->assertOk()->assertExactJson(['follows' => true, 'followers' => 2]);
        $this->assertSame(0, ProfileFollower::query()->count());
        $this->assertSame(2, ShopFollower::query()->where('shop_id', WholeShop::SHOP_ID)->count());
        $this->turnOn(['following.on' => false] + self::ON);
        $this->assertSame([$shop->id => 2], app(ProfileFollowing::class)->shownOf(collect([$shop->fresh()])));
    }

    public function test_a_guest_follows_nobody_and_a_customer_sees_only_whom_they_follow(): void
    {
        $this->turnOn(self::ON);
        $this->published('influencer', ['slug' => 'huda', 'name' => 'Huda', 'on_app' => true]);
        $this->asACustomer()->withoutMiddleware(VerifyCsrfToken::class)->post("/follow-somebody/{$this->noor->id}", ['follow' => 1])->assertRedirect(route('customer.auth.login'));
        $this->postJson('/api/v1/profiles/noor/follow', ['follow' => 1])->assertUnauthorized();
        $this->asA(WholeShop::CUSTOMER_ID)->post("/follow-somebody/{$this->noor->id}", ['follow' => 1]);

        $this->asA(WholeShop::CUSTOMER_ID)->get('/influencers?followed=1')->assertOk()->assertSee('/influencers/noor"', false)->assertDontSee('/influencers/huda"', false);
        $this->asA(WholeShop::STRANGER_ID)->get('/influencers?followed=1')->assertOk()->assertDontSee('/influencers/noor"', false);
        $this->assertSame(['noor'], array_column($this->appOf(WholeShop::CUSTOMER_ID)->getJson('/api/v1/profiles?kind=influencers&followed=1')->json('profiles'), 'slug'));
        // The app draws the choice for whoever may ask for it, and for nobody else.
        $this->assertTrue($this->appOf(WholeShop::CUSTOMER_ID)->getJson('/api/v1/profiles?kind=influencers&followed=1')->json('followed'));
        $this->asACustomer();
        $this->assertSame([], $this->getJson('/api/v1/profiles?kind=influencers&followed=1')->json('profiles'));
    }

    private function asA(int $customer): static
    {
        $this->asACustomer();

        return $this->withoutMiddleware(VerifyCsrfToken::class)->actingAs(User::query()->findOrFail($customer), 'customer');
    }

    private function appOf(int $customer): static
    {
        $this->asACustomer();
        Passport::actingAs(User::query()->findOrFail($customer), [], 'api');

        return $this;
    }
}
