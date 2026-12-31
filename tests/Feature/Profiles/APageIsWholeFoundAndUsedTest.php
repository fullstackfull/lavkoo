<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileFilled;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\WholeShop;

/** What a page must have before it is shown, what it says to search engines, and what becomes of a page nothing happens on. */
class APageIsWholeFoundAndUsedTest extends CommissionTestCase
{
    use LetsAMemberIn;

    /** @param array<string, mixed> $changed */
    private function writes(PublicProfile $page, array $changed = [], array $words = []): void
    {
        $this->asTheOwner()->post(route('admin.profiles.update', $page), $changed + ['type_id' => $page->type_id, 'slug' => $page->slug, 'status' => $page->status, 'on_web' => 1, 'on_app' => 1, 'words' => ['en' => $words + ['name' => $page->name, 'headline' => $page->headline]]])->assertSessionHasNoErrors();
        $page->refresh();
        $this->app->forgetScopedInstances();
    }

    private function hidden(): PublicProfile
    {
        $this->noor->forceFill(['status' => PublicProfile::DRAFT])->save();

        return $this->noor;
    }

    public function test_as_shipped_a_name_is_enough_and_the_other_pages_are_not_there(): void
    {
        $this->writes($this->hidden(), ['status' => PublicProfile::ACTIVE], ['search_title' => 'Another title']);
        $this->assertSame(PublicProfile::ACTIVE, $this->noor->status);
        $this->asACustomer()->get('/influencers/noor')->assertOk()->assertDontSee('Another title');
        $this->asTheOwner()->get(route('admin.profiles.edit', $this->noor))->assertOk()->assertDontSee('search_title');
        $this->asTheOwner()->get(route('admin.profiles.quiet.index'))->assertNotFound();
        $this->asTheOwner()->post(route('admin.profiles.quiet.hide'), ['profiles' => [$this->noor->id]])->assertNotFound();
        $this->artisan('profiles:hide-quiet')->assertSuccessful();
        $this->assertSame(PublicProfile::ACTIVE, $this->noor->refresh()->status);
    }

    public function test_a_page_is_shown_once_it_has_what_the_shop_asks_for(): void
    {
        Storage::fake('public');
        $this->turnOn(['filled.which' => ['avatar', 'headline', 'products']]);
        $this->writes($this->hidden(), ['status' => PublicProfile::ACTIVE], ['headline' => 'Quiet scents']);
        $this->assertSame([PublicProfile::DRAFT, 'Quiet scents'], [$this->noor->status, $this->noor->headline], 'what was written is kept');
        $this->assertSame(['avatar', 'products'], app(ProfileFilled::class)->missing($this->noor));

        ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'picks', 'is_shown' => true])->products()->attach(WholeShop::PRODUCT);
        $this->writes($this->noor, ['status' => PublicProfile::ACTIVE, 'avatar' => UploadedFile::fake()->image('noor.jpg', 700, 875)]);
        $this->assertSame(PublicProfile::ACTIVE, $this->noor->status);

        $this->turnOn(['filled.which' => ProfileFilled::EVERY]);
        $this->writes($this->noor, ['status' => PublicProfile::ACTIVE], ['headline' => 'Loud scents']);
        $this->assertSame([PublicProfile::ACTIVE, 'Loud scents'], [$this->noor->status, $this->noor->headline], 'a page that is shown stays shown');
    }

    public function test_a_member_sends_in_a_page_that_is_whole(): void
    {
        $this->turnOn(['door.on' => true, 'filled.which' => ['headline']]);
        $member = $this->letIn($this->hidden());
        $this->asTheMember($member)->post('/my-page', ['words' => ['en' => ['name' => 'Noor']]]);
        $this->asTheMember($member)->post('/my-page/send');
        $this->assertSame(ProfileChangeRequest::DRAFT, ProfileChangeRequest::query()->sole()->state);

        $this->asTheMember($member)->post('/my-page', ['words' => ['en' => ['name' => 'Noor', 'headline' => 'Amber']]]);
        $this->asTheMember($member)->post('/my-page/send');
        $this->assertSame(ProfileChangeRequest::WAITING, ProfileChangeRequest::query()->sole()->state);
    }

    public function test_a_page_says_its_own_words_to_search_engines(): void
    {
        Storage::fake('public');
        $this->turnOn(['search.on' => true]);
        $this->asACustomer()->get('/influencers/noor')->assertOk()->assertSee('<title>Noor', false);
        $this->writes($this->noor, ['search_picture' => UploadedFile::fake()->image('shared.jpg', 1200, 630)], ['search_title' => 'Noor and <b>her</b> scents', 'search_text' => 'Everything Noor wears']);

        $said = $this->asACustomer()->get('/influencers/noor')->assertOk()->assertSee('Noor and her scents')->assertSee('Everything Noor wears')->getContent();
        $this->assertMatchesRegularExpression('~og:image" content="[^"]+' . preg_quote($this->noor->search_picture) . '~', $said);
        $this->assertStringContainsString('<bdi>Noor</bdi>', $said, 'the page itself goes on saying its name');
    }

    public function test_pages_nothing_happens_on_are_proposed_and_go_by_themselves_only_where_the_shop_says_so(): void
    {
        Carbon::setTestNow('2027-08-01 09:00:00');
        $used = $this->published('influencer', ['slug' => 'huda', 'name' => 'Huda']);
        $this->turnOn(['quiet.on' => true, 'links.on' => true]);
        $long = now()->subDays(200);
        DB::table('public_profiles')->update(['created_at' => $long, 'published_at' => $long, 'updated_at' => $long]);
        ProfileLink::query()->create(['profile_id' => $used->id, 'campaign_id' => 900, 'code' => 'link', 'opens' => 'profile', 'is_active' => true]);
        $this->theExample(['currency_rate' => 1], credits: [$used->id => 100]);

        $this->asTheOwner()->get(route('admin.profiles.quiet.index'))->assertOk()->assertSee('Noor')->assertDontSee('Huda');
        $this->artisan('profiles:hide-quiet')->assertSuccessful();
        $this->assertSame(PublicProfile::ACTIVE, $this->noor->refresh()->status, 'a proposal hides nobody');

        $this->asTheOwner()->post(route('admin.profiles.quiet.hide'), ['profiles' => [$this->noor->id, $used->id]])->assertRedirect();
        $this->assertSame([PublicProfile::HIDDEN, PublicProfile::ACTIVE], [$this->noor->refresh()->status, $used->refresh()->status], 'a page that is used is not hidden by a list that is old');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'profile.status_changed')->where('subject_id', $this->noor->id)->where('after', 'like', '%hidden%')->count());
    }
}
