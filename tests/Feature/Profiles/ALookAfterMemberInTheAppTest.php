<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\EnsureOutsideSellersAreOn;
use App\Http\Middleware\MemberApiMiddleware;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\WholeShop;

/** A person who looks after a page signs in to the app of the sellers by the same form, and finds the own page there and nothing of a seller. */
class ALookAfterMemberInTheAppTest extends CommissionTestCase
{
    private const PASSWORD = 'Quiet-Scents-1!';

    private const SIGN_IN = '/api/v3/seller/auth/login';

    private const DOOR = ['door.on' => true];

    private ProfileMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        $this->turnOn(self::DOOR);
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words', 'pictures', 'look', 'goods']), self::PASSWORD);
        $this->member = ProfileMember::query()->sole();
        Seller::query()->findOrFail(WholeShop::SHOP_ID)->update(['password' => bcrypt(self::PASSWORD), 'email' => 'seller@example.com']);
    }

    public function test_an_app_that_knows_members_is_given_a_token_and_every_other_app_the_answer_of_before(): void
    {
        $this->signsIn()->assertOk()->assertJson(['signed_in_as' => MemberDoor::SIGNED_IN_AS])->assertJsonStructure(['token']);
        $old = $this->signsIn(knows: false)->assertUnauthorized();
        $this->assertSame('unauthorized', $old->json('loginStatus'));
        $this->assertSame(translate('invalid_credential'), $old->json('errors.0.message'));

        $seller = $this->signsIn(email: 'seller@example.com')->assertOk();
        $this->assertSame(['token'], array_keys($seller->json()));
        $this->signsIn(email: 'seller@example.com', knows: false)->assertOk()->assertJsonStructure(['token']);
    }

    public function test_a_refusal_never_says_what_kind_of_account_it_was(): void
    {
        $refused = $this->signsIn(password: 'Wrong-Word-1!')->assertUnauthorized()->json();
        $this->assertSame($refused, $this->signsIn(email: 'nobody@example.com')->assertUnauthorized()->json());
        $this->assertSame($refused, $this->signsIn(email: 'seller@example.com', password: 'Wrong-Word-1!')->assertUnauthorized()->json());
        $this->member->update(['state' => ProfileMember::STOPPED]);
        $this->assertSame($refused, $this->signsIn()->assertUnauthorized()->json());
        $this->member->update(['state' => ProfileMember::ACTIVE]);
        $this->turnOn(['door.on' => false]);
        $this->assertSame($refused, $this->signsIn()->assertUnauthorized()->json());
    }

    public function test_many_tries_close_the_door_for_a_member_as_for_a_seller(): void
    {
        $last = 0;
        for ($try = 0; $try < 40 && $last !== 429; $try++) {
            $last = $this->postJson(self::SIGN_IN, ['email' => 'noor@example.com', 'password' => 'Wrong-Word-1!', MemberDoor::AN_APP_THAT_KNOWS_MEMBERS => 1])->status();
        }
        $this->assertSame(429, $last);
        $this->postJson(self::SIGN_IN, ['email' => 'noor@example.com', 'password' => self::PASSWORD, MemberDoor::AN_APP_THAT_KNOWS_MEMBERS => 1])->assertStatus(429);
    }

    public function test_a_shop_that_sells_alone_still_lets_a_member_in(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => OutsideSellers::SETTING], ['value' => OutsideSellers::ALONE]);
        clearWebConfigCacheKeys();

        $token = $this->signsIn()->assertOk()->json('token');
        $this->asks($token, 'get', 'page')->assertOk();
        $this->signsIn(password: 'Wrong-Word-1!')->assertUnauthorized()->assertJsonPath('errors.0.message', translate('invalid_credential'));
        $this->signsIn(email: 'seller@example.com')->assertForbidden()->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON);
        $this->signsIn(email: 'seller@example.com', password: 'Wrong-Word-1!')->assertUnauthorized();
        $this->signsIn(knows: false)->assertForbidden()->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON);
        $this->json('get', '/api/v3/seller/seller-info', headers: ['Authorization' => "Bearer $token"])->assertUnauthorized();

        $this->turnOn(['door.on' => false]);
        $this->signsIn()->assertForbidden()->assertJsonPath('errors.0.code', EnsureOutsideSellersAreOn::REASON);
    }

    public function test_a_token_ends_with_the_person_the_door_the_password_and_the_sign_out(): void
    {
        $token = $this->token();
        $isOut = fn (): TestResponse => $this->asks($token, 'get', 'page')->assertUnauthorized()->assertJsonPath('errors.0.code', MemberApiMiddleware::SIGNED_OUT);
        foreach ([['door.on' => false], ['system.on' => false] + self::DOOR] as $closed) {
            $this->turnOn($closed);
            $isOut();
        }
        $this->turnOn(self::DOOR);
        $this->asks($token, 'get', 'page')->assertOk();
        $this->noor->update(['status' => PublicProfile::SUSPENDED]);
        $isOut();
        $this->noor->update(['status' => PublicProfile::ACTIVE]);

        // Whoever was stopped and is let in again signs in again: the sign-in of before stays over.
        app(MemberAccounts::class)->stop($this->member->fresh());
        $isOut();
        app(MemberAccounts::class)->letInAgain($this->member->fresh());
        $isOut();

        $token = $this->token();
        $this->asks($token, 'get', 'page')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        app(MemberAccounts::class)->choosePassword($this->member->account->fresh(), 'Another-One-2!');
        $isOut();

        $token = $this->signsIn(password: 'Another-One-2!')->assertOk()->json('token');
        $this->asks($token, 'post', 'sign-out')->assertOk();
        $isOut();
    }

    public function test_the_token_of_a_member_opens_no_other_address_of_the_apps(): void
    {
        $token = $this->token();
        $this->withoutMiddleware(ThrottleRequests::class);
        $addresses = collect(Route::getRoutes())->filter(static fn (Address $route): bool => preg_match('#^api/v[123]/(?!member/)#', $route->uri()) === 1);
        $this->assertGreaterThan(500, $addresses->count());

        $opened = [];
        foreach ($addresses as $route) {
            $method = $route->methods()[0];
            $address = '/' . preg_replace('/\{[^}]+\}/', '1', $route->uri());
            DB::beginTransaction();
            $with = $this->bare()->call($method, $address, ['id' => 1, 'order_id' => 1], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $token"]);
            $isSomebody = array_filter(['seller', 'customer', 'api', 'admin'], static fn (string $guard): bool => Auth::guard($guard)->check());
            DB::rollBack();
            if ($with->isSuccessful()) {
                DB::beginTransaction();
                $without = $this->bare()->call($method, $address, ['id' => 1, 'order_id' => 1], server: ['HTTP_ACCEPT' => 'application/json']);
                DB::rollBack();
                $without->isSuccessful() || $opened[] = "$method $address {$with->status()}";
            }
            $isSomebody === [] || $opened[] = "$method $address signed somebody in";
        }
        $this->assertSame([], $opened);
    }

    public function test_no_address_of_a_member_opens_to_anybody_else(): void
    {
        $addresses = collect(Route::getRoutes())->filter(static fn (Address $route): bool => str_starts_with($route->uri(), 'api/v3/member/'));
        $this->assertGreaterThan(14, $addresses->count());
        $seller = $this->signsIn(email: 'seller@example.com')->assertOk()->json('token');
        // A member who is taken for a seller holds a token on a row that is no member's any more.
        $kept = SignInOfAnApp::digestOf($this->token());

        foreach ($addresses as $route) {
            foreach ([$seller, WholeShop::OTHER_SHOP_TOKEN, WholeShop::RIDER_TOKEN, $kept, '', 'short'] as $token) {
                $answer = $this->bare()->json($route->methods()[0], '/' . preg_replace('/\{[^}]+\}/', '1', $route->uri()), headers: ['Authorization' => "Bearer $token"]);
                $this->assertSame([401, MemberApiMiddleware::SIGNED_OUT], [$answer->status(), $answer->json('errors.0.code')], $route->uri());
            }
        }
        $this->bare()->actingAs($this->member->account, 'member')->getJson('/api/v3/member/page')->assertUnauthorized();
    }

    public function test_a_change_goes_the_way_of_the_shop_and_the_page_waits_for_it(): void
    {
        $token = $this->token();
        $page = $this->asks($token, 'get', 'page')->assertOk();
        $this->assertSame(['Noor', null, true], [$page->json('page.name'), $page->json('changes.state'), $page->json('page.is_shown')]);
        $this->assertSame(['words' => true, 'pictures' => true, 'look' => true, 'goods' => true, 'links' => false, 'new_links' => false, 'earnings' => false, 'advice' => false], $page->json('parts'));

        $first = ProfileForm::languages()[0];
        $kept = $this->asks($token, 'post', 'page', ['words' => [$first => ['name' => 'Noor S', 'headline' => 'Amber <b>and</b> oud']], 'avatar' => UploadedFile::fake()->image('me.png', 600, 750), 'status' => 'active', 'slug' => 'taken'])->assertOk();
        $this->assertSame(['Noor', 'Noor S', 'draft', false], [$kept->json('state.page.name'), $kept->json("state.words.$first.name"), $kept->json('state.changes.state'), $kept->json('state.changes.is_locked')]);
        $this->assertNotNull($kept->json('state.pictures.avatar'));
        $this->asks($token, 'post', 'look', ['settings' => ['look.card' => 'minimal', 'system.on' => 0]])->assertOk();
        $goods = $this->asks($token, 'post', 'goods', ['kind' => 'picks', 'is_shown' => 1, 'words' => [$first => ['title' => 'My evenings']], 'products' => [['id' => WholeShop::PRODUCT, 'says' => 'Warm'], ['id' => 999999]]])->assertOk();
        $this->assertSame([[WholeShop::PRODUCT, 'Warm']], array_map(static fn (array $line): array => [$line['id'], $line['says']], $goods->json('lists.0.products')));

        $this->assertStringContainsString('profile_preview=', $this->asks($token, 'get', 'page/preview')->assertOk()->json('address'));
        $changes = $this->asks($token, 'get', 'page/changes')->assertOk();
        $this->assertSame(['Amber and oud', 'My evenings', 'new'], [collect($changes->json('words'))->firstWhere('then', 'Amber and oud')['then'], $changes->json('goods.0.title'), $changes->json('goods.0.state')]);

        $this->asks($token, 'post', 'page/send')->assertOk()->assertJsonPath('state.changes.is_locked', true);
        $this->asks($token, 'post', 'page', ['words' => [$first => ['name' => 'While it waits']]])->assertStatus(422)->assertJsonPath('errors.0.code', 'refused');
        $change = ProfileChangeRequest::query()->sole();
        $this->assertSame([ProfileChangeRequest::WAITING, ['look.card' => 'minimal'], 'Noor S'], [$change->state, $change->content['look'], $change->content['words'][$first]['name']]);
        $this->assertSame(['Noor', null, 0], [$this->noor->fresh()->name, $this->noor->fresh()->avatar, $this->noor->collections()->count()]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'profile.change_sent')->where('actor_type', 'member')->count());

        $this->asks($token, 'post', 'page/take-back')->assertOk()->assertJsonPath('state.changes.state', 'draft');
        $this->asks($token, 'post', 'page/throw-away')->assertOk()->assertJsonPath('state.changes.state', null);
        $this->asks($token, 'post', 'page/send')->assertStatus(422);
        $this->asks($token, 'post', 'page', ['words' => [$first => ['name' => '']]])->assertStatus(422)->assertJsonPath('message', translate('write_your_name'));
    }

    public function test_only_what_the_shop_allows_may_be_changed_and_only_on_the_own_page(): void
    {
        $this->member->update(['abilities' => ['words']]);
        $token = $this->token();
        foreach ([['get', 'look'], ['post', 'look'], ['get', 'goods'], ['get', 'goods/find?q=a'], ['post', 'goods'], ['delete', 'goods/1']] as [$method, $address]) {
            $this->asks($token, $method, $address, ['settings' => ['look.card' => 'minimal'], 'kind' => 'picks'])->assertForbidden()->assertJsonPath('errors.0.code', MemberApiMiddleware::NOT_THEIRS);
        }
        $this->asks($token, 'post', 'page', ['avatar' => UploadedFile::fake()->image('me.png', 600, 750)])->assertOk();
        $this->assertSame(0, ProfileChangeRequest::query()->count());

        $this->member->update(['abilities' => ['goods']]);
        $other = $this->published('influencer', ['slug' => 'sami', 'name' => 'Sami']);
        $theirs = app(ProfileGoods::class)->write(profile: $other, sent: ['kind' => 'picks', 'is_shown' => true]);
        $own = app(ProfileGoods::class)->write(profile: $this->noor, sent: ['kind' => 'set', 'is_shown' => true, 'products' => [['id' => WholeShop::PRODUCT], ['id' => WholeShop::IN_HOUSE_PRODUCT]]]);
        $this->asks($token, 'post', "goods/$theirs->id", ['kind' => 'picks'])->assertNotFound();
        $this->asks($token, 'delete', "goods/$theirs->id")->assertNotFound();
        $turned = $this->asks($token, 'post', "goods/$own->id", ['kind' => 'set', 'is_shown' => 1, 'products' => [['id' => WholeShop::IN_HOUSE_PRODUCT], ['id' => WholeShop::PRODUCT]]])->assertOk();
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT], array_column($turned->json('lists.0.products'), 'id'));
        $this->asks($token, 'delete', "goods/$own->id")->assertOk()->assertJsonCount(0, 'lists');
        $this->assertSame(2, ProfileCollection::query()->count(), 'nothing is gone from a page before the shop approved it');
        $this->assertNotSame([], $this->asks($token, 'get', 'goods/find?q=' . urlencode('a'))->assertOk()->json('goods'));
    }

    public function test_links_and_figures_are_there_when_they_are_on_and_tell_of_no_customer(): void
    {
        $token = $this->token();
        $this->asks($token, 'get', 'links')->assertNotFound();
        $this->turnOn(['links.on' => true, 'links.seen' => true] + self::DOOR);
        $this->asks($token, 'post', 'links', ['opens' => 'page-0'])->assertNotFound();
        $this->turnOn(['links.on' => true, 'links.seen' => true, 'links.made' => true] + self::DOOR);

        $this->asks($token, 'post', 'links', ['opens' => 'https://elsewhere.example'])->assertStatus(422);
        $made = $this->asks($token, 'post', 'links', ['opens' => 'page-0'])->assertOk();
        $this->assertStringContainsString('/go/', $made->json('links.0.address'));
        $this->assertCount(1, $this->asks($token, 'post', 'links', ['opens' => 'page-0'])->assertOk()->json('links'));

        for ($order = 0; $order < 4; $order++) {
            $this->sold([[1, 100, 0, 0]], more: ['currency_rate' => 1]);
        }
        $few = $this->asks($token, 'get', 'links?days=30')->assertOk();
        $this->assertSame([['is' => 'few', 'count' => null], []], [$few->json('orders'), $few->json('sales')]);
        [$last] = $this->sold([[1, 100, 0, 0]], more: ['currency_rate' => 1]);
        $said = $this->asks($token, 'get', 'links?days=90')->assertOk();
        $this->assertSame([90, ['is' => 'counted', 'count' => 5], 'SAR'], [$said->json('days'), $said->json('orders'), $said->json('sales.0.currency')]);
        $this->assertEqualsWithDelta(500, $said->json('sales.0.amount'), .01);
        $this->assertNoCustomerIn($said->getContent(), $last);
    }

    public function test_the_app_is_told_what_may_be_sent_and_asks_for_its_address_when_it_is(): void
    {
        $list = ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'picks', 'title' => 'My evening']);
        $list->products()->attach([WholeShop::IN_HOUSE_PRODUCT => ['says' => null]]);
        $token = $this->token();
        $this->asks($token, 'get', 'page')->assertOk()->assertJsonPath('page.share', 'page-0');
        $this->asks($token, 'get', 'goods')->assertOk()->assertJsonPath('lists.0.share', "list-$list->id")->assertJsonPath('lists.0.products.0.share', 'product-' . WholeShop::IN_HOUSE_PRODUCT);
        $this->asks($token, 'post', 'share', ['opens' => 'page-0'])->assertOk()->assertJsonStructure(['address']);
        $this->asks($token, 'post', 'share', ['opens' => 'page-1'])->assertUnprocessable();
        $this->noor->update(['on_web' => false]);
        $this->asks($token, 'get', 'page')->assertOk()->assertJsonPath('page.share', null);
    }

    public function test_the_app_reads_the_advice_where_the_shop_shows_it(): void
    {
        $token = $this->token();
        $this->asks($token, 'get', 'advice')->assertNotFound();
        $this->assertFalse($this->asks($token, 'get', 'page')->json('parts.advice'));

        $this->turnOn(['advice.on' => true, 'advice.seen' => true] + self::DOOR);
        $this->assertTrue($this->asks($token, 'get', 'page')->json('parts.advice'));
        $told = $this->asks($token, 'get', 'advice')->assertOk()->assertJsonStructure(['days', 'findings' => [['kind', 'kind_name', 'says', 'about', 'why', 'figures' => [['name', 'value']], 'opens', 'button', 'list_kind', 'products']]]);
        $this->assertSame(['page', 'goods'], $told->json('findings.*.opens'));
    }

    public function test_what_is_earned_is_there_when_it_is_on_and_a_trial_is_no_money(): void
    {
        $token = $this->token();
        $this->agreed();
        $this->stage(CommissionStage::TRIAL);
        $this->asks($token, 'get', 'earnings')->assertNotFound();
        app(CommissionStage::class)->agree(['commission.seen' => true]);
        $this->app->forgetScopedInstances();

        [$order] = $this->theExample();
        $trial = $this->asks($token, 'get', 'earnings')->assertOk();
        $this->assertSame([true, 'SAR', null, null], [$trial->json('is_trial'), $trial->json('sums.0.currency'), $trial->json('sums.0.approved'), $trial->json('sums.0.paid')]);
        $this->assertEqualsWithDelta(13.5, $trial->json('sums.0.expected'), .001);
        $this->assertCount(2, $trial->json('lines'));
        $this->assertNoCustomerIn($trial->getContent(), $order);

        $this->stage(CommissionStage::REAL);
        $this->assertSame([false, [], []], [($real = $this->asks($token, 'get', 'earnings')->assertOk())->json('is_trial'), $real->json('sums'), $real->json('lines')]);
        $this->assertTrue($this->asks($token, 'get', 'page')->json('parts.earnings'));
    }

    private function assertNoCustomerIn(string $said, int $order): void
    {
        $customer = DB::table('users')->find(WholeShop::CUSTOMER_ID);
        foreach (['Whoever Bought It', '+966509998877', 'The Street Behind The Palms 7', $customer->f_name, $customer->email, $customer->phone, $order] as $ofACustomer) {
            $this->assertStringNotContainsString((string) $ofACustomer, $said);
        }
    }

    private function signsIn(string $email = 'noor@example.com', string $password = self::PASSWORD, bool $knows = true): TestResponse
    {
        $this->travel(2)->minutes();

        return $this->bare()->postJson(self::SIGN_IN, ['email' => $email, 'password' => $password] + ($knows ? [MemberDoor::AN_APP_THAT_KNOWS_MEMBERS => 1] : []));
    }

    private function token(): string
    {
        return $this->signsIn()->assertOk()->json('token');
    }

    /** @param array<string, mixed> $sent */
    private function asks(string $token, string $method, string $address, array $sent = []): TestResponse
    {
        return $this->bare()->call($method, "/api/v3/member/$address", $sent, server: ['HTTP_AUTHORIZATION' => "Bearer $token"]);
    }

    /** As the next request of a phone, which brings nothing along but what it sends. */
    private function bare(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return $this;
    }
}
