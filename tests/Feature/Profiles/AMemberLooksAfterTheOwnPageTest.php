<?php

namespace Tests\Feature\Profiles;

use App\Services\Marketplace\OutsideSellers;
use App\Models\BusinessSetting;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\WholeShop;

/** A person comes in by the link the shop gave them, changes what the shop lets them change, and customers see none of it before the shop said yes. */
class AMemberLooksAfterTheOwnPageTest extends ProfilesOfTheWholeShopTestCase
{
    private const PASSWORD = 'Quiet-Scents-1!';

    private PublicProfile $page;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->page = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor', 'headline' => 'Quiet scents']);
        $this->turnOn(['door.on' => true]);
    }

    public function test_nothing_of_it_is_there_before_the_shop_opens_the_door(): void
    {
        $this->joined();
        foreach ([['door.on' => false], ['door.on' => true, 'system.on' => false]] as $closed) {
            $this->turnOn($closed);
            $this->get('/my-page/login')->assertNotFound();
            $this->post('/my-page/login', ['email' => 'noor@example.com', 'password' => self::PASSWORD])->assertNotFound();
            $this->get('/my-page/invited/' . str_repeat('a', 64))->assertNotFound();
            $this->asTheMember()->get('/my-page')->assertNotFound();
        }
        $this->assertFalse(app(ProfileSettings::class)->explain('door.applications')['value']);
    }

    public function test_the_link_opens_once_and_then_the_password_does(): void
    {
        $answer = $this->asTheOwner()->post('/admin/profiles/members/invite', ['profile_id' => $this->page->id, 'f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com', 'abilities' => ['words']]);
        $link = $answer->assertSessionHasNoErrors()->getSession()->get('link_of_the_member');
        $member = ProfileMember::query()->sole();
        $this->assertSame([ProfileMember::INVITED, Seller::MEMBER, $member->seller_id], [$member->state, $member->account->status, $this->page->refresh()->seller_id]);
        $this->assertStringNotContainsString($member->invitation, $link);

        $this->get($link)->assertOk()->assertSee('noor@example.com');
        $this->post($link, ['password' => 'simple', 'confirm_password' => 'simple'])->assertSessionHasErrors('password');
        $this->travel(2)->minutes();
        $this->post($link, ['password' => self::PASSWORD, 'confirm_password' => self::PASSWORD])->assertRedirect(route('member.login'));
        $this->post($link, ['password' => 'Another-One-2!', 'confirm_password' => 'Another-One-2!'])->assertRedirect($link);
        $this->get($link)->assertOk()->assertDontSee('noor@example.com');
        $this->travel(2)->minutes();

        $this->comesInWith(self::PASSWORD)->assertRedirect(route('member.page'));
        $this->assertTrue(Auth::guard('member')->check());
        $this->assertFalse(Auth::guard('seller')->check());
    }

    public function test_the_address_where_sellers_sign_in_leads_a_member_to_the_own_page(): void
    {
        $member = $this->joined();
        $knocks = function (string $password): TestResponse {
            $this->travel(2)->minutes();

            return $this->from(route('vendor.auth.login'))->post(route('vendor.auth.login'), ['email' => 'noor@example.com', 'password' => $password]);
        };

        $knocks('Another-One-2!')->assertRedirect(route('vendor.auth.login'));
        $this->assertFalse(Auth::guard('member')->check());
        $this->turnOn(['door.on' => false]);
        $knocks(self::PASSWORD)->assertRedirect(route('vendor.auth.login'));
        $this->turnOn(['door.on' => true]);
        $member->update(['state' => ProfileMember::STOPPED]);
        $knocks(self::PASSWORD)->assertRedirect(route('vendor.auth.login'));
        $this->assertFalse(Auth::guard('member')->check());

        $member->update(['state' => ProfileMember::ACTIVE]);
        $knocks(self::PASSWORD)->assertRedirect(route('member.page'));
        $this->assertSame([true, false], [Auth::guard('member')->check(), Auth::guard('seller')->check()]);
        $this->get(route('vendor.auth.login'))->assertRedirect(route('member.page'));
        $this->get(route('vendor.dashboard.index'))->assertRedirect(route('vendor.auth.login'));
    }

    public function test_a_shop_without_outside_sellers_leads_a_member_on_from_the_same_address(): void
    {
        $this->joined();
        BusinessSetting::query()->updateOrInsert(['type' => OutsideSellers::SETTING], ['value' => OutsideSellers::ALONE]);
        clearWebConfigCacheKeys();

        $this->get('/vendor/auth/login')->assertRedirect(route('member.login'));
        $this->comesInWith(self::PASSWORD)->assertRedirect(route('member.page'));
        $this->get(route('member.page'))->assertOk();
        $this->get('/vendor/dashboard')->assertForbidden();
        $this->turnOn(['door.on' => false]);
        $this->get('/vendor/auth/login')->assertForbidden()->assertSee(OutsideSellers::said());
    }

    public function test_a_link_that_is_too_old_and_one_that_was_made_anew_open_nothing(): void
    {
        $accounts = app(MemberAccounts::class);
        $first = $accounts->invite($this->page, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words']);
        $second = $accounts->newLink(ProfileMember::query()->sole());
        $this->assertFalse($accounts->accept($first, self::PASSWORD));
        $this->travel(MemberAccounts::DAYS_OF_AN_INVITATION + 1)->days();
        $this->assertFalse($accounts->accept($second, self::PASSWORD));
    }

    public function test_the_door_tells_nobody_whether_an_account_exists_and_closes_after_many_tries(): void
    {
        $this->joined();
        $seller = tap(Seller::query()->findOrFail(WholeShop::SHOP_ID))->update(['password' => bcrypt(self::PASSWORD), 'status' => 'approved', 'email' => 'shop@example.com']);
        $said = [];
        foreach (['nobody@example.com' => self::PASSWORD, 'noor@example.com' => 'Wrong-Word-1!', $seller->email => self::PASSWORD] as $email => $password) {
            $answer = $this->from('/my-page/login')->post('/my-page/login', ['email' => $email, 'password' => $password])->assertRedirect('/my-page/login');
            $said[] = [$answer->status(), $answer->getSession()->get('errors'), last($answer->getSession()->get('laravel-toaster-magic::messages'))['message']];
            $this->assertFalse(Auth::guard('member')->check());
        }
        ProfileMember::query()->update(['state' => ProfileMember::STOPPED]);
        $this->comesInWith(self::PASSWORD);
        $this->assertFalse(Auth::guard('member')->check());
        $this->assertSame([$said[0], $said[0], $said[0]], $said);

        $last = 0;
        for ($try = 0; $try < 40 && $last !== 429; $try++) {
            $last = $this->comesInWith('Wrong-Word-1!')->status();
        }
        $this->assertSame(429, $last);
    }

    public function test_customers_see_a_change_only_after_the_shop_approved_it(): void
    {
        $this->joined();
        $this->asTheMember()->post('/my-page', ['words' => $this->words('Noor S', 'Amber <b>and</b> oud'), 'avatar' => UploadedFile::fake()->image('me.png', 400, 500), 'status' => 'active', 'is_verified' => 1, 'slug' => 'taken'])->assertSessionHasNoErrors();
        $this->asTheMember()->post('/my-page/goods', ['kind' => 'picks', 'is_shown' => 1, 'words' => ['en' => ['title' => 'My evenings']], 'products' => [['id' => WholeShop::PRODUCT, 'says' => 'Warm'], ['id' => 999999]]])->assertSessionHasNoErrors();
        $this->asTheMember()->post('/my-page/look', ['settings' => ['look.card' => 'minimal', 'show.about' => 0, 'system.on' => 0]])->assertSessionHasNoErrors();
        $this->asTheMember()->post('/my-page/send');

        $change = ProfileChangeRequest::query()->sole();
        $this->assertSame(ProfileChangeRequest::WAITING, $change->state);
        $this->assertSame(['look.card' => 'minimal'], $change->content['look']);
        $this->assertSame([WholeShop::PRODUCT], array_column($change->content['goods'][0]['products'], 'id'));
        $this->untouched();
        $this->asACustomer()->get($this->address())->assertOk()->assertSee('Quiet scents')->assertDontSee('My evenings')->assertDontSee('Amber and oud');

        // Whoever has the link of the preview sees the page as it would be, and nobody else does.
        $this->asACustomer()->get($this->address() . '?profile_preview=' . PageAsItWouldBe::token($change))->assertOk()->assertSee('Amber and oud')->assertSee('My evenings');
        $this->asACustomer()->get($this->address() . '?profile_preview=r' . $change->id . '.9999999999.' . str_repeat('0', 64))->assertOk()->assertDontSee('My evenings');
        $this->untouched();
        $this->asACustomer()->get($this->address())->assertDontSee('My evenings');

        $page = $this->asTheOwner()->get("/admin/profiles/members/changes/$change->id")->assertOk()->assertSee('Quiet scents')->assertSee('Amber and oud')->assertSee('My evenings');
        $this->asTheOwner()->post("/admin/profiles/members/changes/$change->id/approve", ['seen' => $this->seen($page)])->assertRedirect(route('admin.profiles.members.index'));

        $this->page->refresh();
        $this->assertSame(['Noor S', 'Amber and oud', 'noor', false], [$this->page->name, $this->page->headline, $this->page->slug, $this->page->is_verified]);
        Storage::disk('public')->assertExists('profile/' . $this->page->avatar);
        $this->assertSame([WholeShop::PRODUCT], $this->page->collections()->sole()->products()->pluck('products.id')->all());
        $this->assertSame('minimal', app(ProfileSettings::class)->get('look.card', profile: $this->page));
        $this->asACustomer()->get($this->address())->assertOk()->assertSee('Amber and oud')->assertSee('My evenings');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'profile.change_approved')->where('actor_type', 'admin')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'profile.change_sent')->where('actor_type', 'member')->count());
    }

    public function test_a_change_that_is_sent_back_carries_the_reason_and_can_be_sent_again(): void
    {
        $this->joined();
        $this->written('Another name');
        $this->asTheMember()->post('/my-page/send');
        $this->asTheMember()->post('/my-page', ['words' => $this->words('While it waits')]);
        $change = ProfileChangeRequest::query()->sole();
        $this->assertSame('Another name', $change->content['words'][$this->first()]['name']);

        $address = "/admin/profiles/members/changes/$change->id";
        $seen = $this->seen($this->asTheOwner()->get($address));
        $this->asTheOwner()->post("$address/send-back", ['seen' => $seen])->assertSessionHasErrors('reason');
        $this->asTheOwner()->post("$address/send-back", ['seen' => $seen, 'reason' => 'Use your own name'])->assertSessionHasNoErrors();
        $this->untouched();

        $this->asTheMember()->get('/my-page')->assertOk()->assertSee('Use your own name');
        $this->written('Noor again');
        $this->asTheMember()->post('/my-page/send');
        $this->assertSame([ProfileChangeRequest::WAITING, null], [$change->refresh()->state, $change->reason]);
        $this->asTheMember()->post('/my-page/take-back');
        $this->asTheMember()->post('/my-page/throw-away');
        $this->assertSame(0, ProfileChangeRequest::query()->count());
        $this->untouched();
    }

    public function test_nobody_approves_what_they_did_not_see(): void
    {
        $this->joined();
        $this->written('First words');
        $this->asTheMember()->post('/my-page/send');
        $change = ProfileChangeRequest::query()->sole();
        $address = "/admin/profiles/members/changes/$change->id";
        $seen = $this->seen($this->asTheOwner()->get($address));

        $this->asTheMember()->post('/my-page/take-back');
        $this->written('Other words');
        $this->asTheMember()->post('/my-page/send');
        $this->asTheOwner()->post("$address/approve", ['seen' => $seen])->assertRedirect($address);
        $this->untouched();
        $this->assertSame(ProfileChangeRequest::WAITING, $change->refresh()->state);
    }

    public function test_the_shop_is_shown_every_word_it_approves_in_every_language(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'pnc_language'], ['value' => json_encode(['en', 'sa'])]);
        cacheRemoveByType(type: 'business_settings');
        $this->joined();
        $list = app(ProfileGoods::class)->write(profile: $this->page, sent: ['kind' => 'picks', 'is_shown' => true, 'words' => ['en' => ['title' => 'Mine']], 'products' => [['id' => WholeShop::PRODUCT, 'says' => 'The word before']]]);
        $this->asTheMember()->post("/my-page/goods/$list->id", ['kind' => 'picks', 'is_shown' => 1, 'words' => ['en' => ['title' => 'Mine'], 'sa' => ['title' => 'عنوان آخر', 'intro' => 'سطر آخر']], 'products' => [['id' => WholeShop::PRODUCT, 'says' => 'The word after']]]);
        $this->asTheMember()->post('/my-page/send');
        $page = $this->asTheOwner()->get(route('admin.profiles.members.compare', ProfileChangeRequest::query()->sole()))->assertOk();
        foreach (['عنوان آخر', 'سطر آخر', 'The word before', 'The word after'] as $word) {
            $page->assertSee($word);
        }
    }

    public function test_what_the_shop_allows_everybody_is_the_most_anybody_may(): void
    {
        $this->joined(['words', 'goods']);
        $this->asTheMember()->get('/my-page/look')->assertForbidden();
        $this->asTheMember()->post('/my-page/look', ['settings' => ['look.card' => 'minimal']])->assertForbidden();
        $this->asTheMember()->post('/my-page', ['words' => $this->words('Allowed'), 'avatar' => UploadedFile::fake()->image('me.png', 400, 500)]);
        $this->asTheMember()->post('/my-page/send');
        $change = ProfileChangeRequest::query()->sole();
        $this->assertSame(['words'], array_keys($change->content));

        // The shop takes the words from everybody while the change waits: approving puts none of them on the page.
        $this->turnOn(['door.on' => true, 'door.words' => false]);
        $address = "/admin/profiles/members/changes/$change->id";
        $this->asTheOwner()->post("$address/approve", ['seen' => $this->seen($this->asTheOwner()->get($address))])->assertRedirect(route('admin.profiles.members.index'));
        $this->untouched();
        $this->asTheMember()->post('/my-page', ['words' => $this->words('Not any more')]);
        $this->assertSame(1, ProfileChangeRequest::query()->count());
    }

    public function test_a_member_reaches_the_own_page_and_no_other(): void
    {
        $this->joined();
        $other = $this->published('influencer', ['slug' => 'sami', 'name' => 'Sami']);
        $list = app(ProfileGoods::class)->write(profile: $other, sent: ['kind' => 'picks', 'is_shown' => true]);
        $this->asTheMember()->post("/my-page/goods/$list->id", ['kind' => 'picks', 'is_shown' => 0])->assertNotFound();
        $this->asTheMember()->post("/my-page/goods/$list->id/delete")->assertNotFound();
        $this->asTheMember()->post('/my-page', ['words' => $this->words('Mine'), 'profile_id' => $other->id, 'seller_id' => 1]);
        $this->assertSame([$this->page->id], ProfileChangeRequest::query()->pluck('profile_id')->all());
        $this->assertNotSame(200, $this->asTheMember()->get('/admin/profiles/members')->status());
    }

    public function test_a_person_who_is_stopped_is_out_with_the_next_press(): void
    {
        $member = $this->joined();
        $this->comesInWith(self::PASSWORD);
        $this->get('/my-page')->assertOk();
        $this->asTheOwner()->post("/admin/profiles/members/$member->id/stop");
        $this->get('/my-page')->assertRedirect(route('member.login'));
        $this->assertFalse(Auth::guard('member')->check());
        $this->asTheOwner()->post("/admin/profiles/members/$member->id/let-in");
        $this->comesInWith(self::PASSWORD)->assertRedirect(route('member.page'));
    }

    public function test_an_application_becomes_a_member_only_where_the_shop_allows_it(): void
    {
        $applicant = Seller::query()->create(['f_name' => 'Lina', 'l_name' => 'A', 'email' => 'lina@example.com', 'phone' => '+966500000098', 'password' => bcrypt(self::PASSWORD), 'status' => 'pending']);
        $sent = ['seller_id' => $applicant->id, 'profile_id' => $this->page->id, 'abilities' => ['words']];
        $this->asTheOwner()->post('/admin/profiles/members/applications', $sent);
        $this->assertSame(['pending', 0], [$applicant->refresh()->status, ProfileMember::query()->count()]);

        $this->turnOn(['door.on' => true, 'door.applications' => true]);
        $this->asTheOwner()->post('/admin/profiles/members/applications', $sent);
        $this->assertSame([Seller::MEMBER, ProfileMember::ACTIVE], [$applicant->refresh()->status, ProfileMember::query()->sole()->state]);
        $this->asTheOwner()->post('/admin/profiles/members/applications', ['seller_id' => WholeShop::SHOP_ID] + $sent)->assertSessionHasErrors();
    }

    public function test_only_the_master_role_turns_the_switches(): void
    {
        DB::table('admin_roles')->updateOrInsert(['id' => 7], ['name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);
        $clerk = Admin::query()->findOrFail(1)->replicate(['id'])->forceFill(['email' => 'clerk@example.com', 'phone' => '+966500000097', 'admin_role_id' => 7]);
        $clerk->save();
        $save = fn (Admin $admin, array $settings): TestResponse => $this->actingAs($admin, 'admin')->post(route('admin.profiles.settings.save'), ['seen' => (int) ProfileSettingSheet::query()->where('scope', 'store')->sole()->revision, 'do' => 'publish', 'settings' => $settings]);

        $save($clerk, ['door.on' => 0, 'system.on' => 0, 'door.applications' => 1, 'look.card' => 'minimal'])->assertSessionHasNoErrors();
        $settings = app(ProfileSettings::class);
        $this->assertSame([true, true, false, 'minimal'], array_map($settings->get(...), ['door.on', 'system.on', 'door.applications', 'look.card']));
        $save(Admin::query()->findOrFail(1), ['door.on' => 0, 'system.on' => 1]);
        $this->assertFalse($settings->get('door.on'));
    }

    public function test_a_new_password_needs_the_one_before(): void
    {
        $member = $this->joined();
        $new = ['password' => 'Another-One-2!', 'confirm_password' => 'Another-One-2!'];
        $this->asTheMember()->post('/my-page/password', $new + ['current_password' => 'Wrong-Word-1!'])->assertSessionHasErrors('current_password');
        $this->asTheMember()->post('/my-page/password', $new + ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('Another-One-2!', $member->account->refresh()->password));

        // The browser in which it was changed stays, and one that was opened under another password is out.
        $this->asACustomer()->comesInWith('Another-One-2!')->assertRedirect(route('member.page'));
        $this->get('/my-page')->assertOk();
        $this->post('/my-page/password', ['current_password' => 'Another-One-2!', 'password' => 'A-Third-One-3!', 'confirm_password' => 'A-Third-One-3!'])->assertSessionHasNoErrors();
        $this->get('/my-page')->assertOk();
        DB::table('sellers')->where('id', $member->seller_id)->update(['password' => bcrypt('The-Fourth-4!')]);
        Auth::forgetGuards();
        $this->get('/my-page')->assertRedirect(route('member.login'));
    }

    public function test_the_migration_goes_back_only_while_nobody_is_kept_in_its_tables(): void
    {
        $migration = require database_path('migrations/2027_05_02_100000_let_a_person_look_after_their_own_page.php');
        // Newest first, as a rollback goes: the letters name a member.
        (require database_path('migrations/2027_05_05_140000_remember_what_a_creator_was_written.php'))->down();
        $migration->down();
        $this->assertSame([false, false], array_map(Schema::hasTable(...), ['profile_members', 'profile_change_requests']));
        $migration->up();
        $migration->up();
        $this->joined();
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_every_page_of_it_opens(): void
    {
        $member = $this->joined();
        app(ProfileGoods::class)->write(profile: $this->page, sent: ['kind' => 'picks', 'is_shown' => true, 'products' => [['id' => WholeShop::PRODUCT]]]);
        foreach (['', '/look', '/goods', '/password'] as $page) {
            $this->asTheMember()->get('/my-page' . $page)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->asTheMember()->getJson('/my-page/goods/find?q=a')->assertOk()->assertJsonStructure(['goods']);
        Auth::guard('member')->logout();
        $this->get('/my-page/login')->assertOk();
        $this->get('/my-page')->assertRedirect(route('member.login'));
        $this->asTheOwner()->get('/admin/profiles/members')->assertOk()->assertSee($member->account->email);
        $this->asTheOwner()->get('/admin/profiles/settings')->assertOk()->assertSee('settings[door.on]', false);
    }

    /** @param list<string> $abilities */
    private function joined(array $abilities = ['words', 'pictures', 'look', 'goods']): ProfileMember
    {
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->page, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], $abilities), self::PASSWORD);

        return ProfileMember::query()->with('account')->sole();
    }

    private function asTheMember(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();

        return $this->actingAs(ProfileMember::query()->with('account')->firstOrFail()->account, 'member');
    }

    private function asACustomer(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        $this->flushSession();

        return $this;
    }

    private function comesInWith(string $password): TestResponse
    {
        return $this->post('/my-page/login', ['email' => 'noor@example.com', 'password' => $password]);
    }

    private function written(string $name): void
    {
        $this->asTheMember()->post('/my-page', ['words' => $this->words($name)])->assertSessionHasNoErrors();
    }

    /** @return array<string, array<string, string>> */
    private function words(string $name, string $headline = 'Quiet scents'): array
    {
        return [$this->first() => ['name' => $name, 'headline' => $headline]];
    }

    private function first(): string
    {
        return ProfileForm::languages()[0];
    }

    private function address(): string
    {
        return '/' . ltrim(app(ProfileAddresses::class)->path($this->page->load('type')), '/');
    }

    private function seen(TestResponse $page): string
    {
        preg_match('/name="seen" value="([0-9a-f]{64})"/', $page->getContent(), $found);

        return $found[1];
    }

    private function untouched(): void
    {
        $page = PublicProfile::query()->findOrFail($this->page->id);
        $this->assertSame(['Noor', 'Quiet scents', null, 0], [$page->name, $page->headline, $page->avatar, $page->collections()->count()]);
        $this->assertSame([], ProfileSettingSheet::query()->where('scope', 'profile')->where('scope_id', $page->id)->value('live') ?? []);
    }
}
