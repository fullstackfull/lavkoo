<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileApplication;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;

/** The form where somebody asks for a page of their own, and the yes or no of the shop. */
class SomebodyAsksForAPageTest extends CommissionTestCase
{
    use LetsAMemberIn;

    protected function setUp(): void
    {
        parent::setUp();
        ProfileApplication::query()->delete();
    }

    /** @param array<string, mixed> $changed */
    private function asks(array $changed = [])
    {
        return $this->asACustomer()->withoutMiddleware(VerifyCsrfToken::class)->post('/creators/apply', $changed + [
            'type_id' => $this->typeCalled('influencer')->id, 'f_name' => 'Lina', 'l_name' => 'Fahad', 'email' => 'Lina@example.test', 'networks' => ['instagram' => '@lina'], 'says' => '<b>I like</b> tea',
        ]);
    }

    public function test_as_shipped_there_is_no_form_and_nothing_to_answer(): void
    {
        $this->turnOn(['door.on' => true]);
        $this->asACustomer()->get('/creators/apply')->assertNotFound();
        $this->asks()->assertNotFound();
        $this->assertSame(0, ProfileApplication::query()->count());
        $this->asTheOwner()->get(route('admin.profiles.members.index'))->assertOk()->assertDontSee(translate('they_ask_for_a_page'));
        $this->asACustomer()->get('/influencers')->assertOk()->assertDontSee('/creators/apply');
    }

    public function test_a_yes_makes_a_page_nobody_sees_and_a_link(): void
    {
        $this->turnOn(['door.on' => true, 'door.apply' => true]);
        $this->asACustomer()->get('/creators/apply')->assertOk()->assertSee('name="email"', false);
        $this->asks()->assertRedirect(route('profile.apply'));
        $this->asks(['l_name' => 'Fahd']);
        $one = ProfileApplication::query()->sole();
        $this->assertSame(['Lina Fahd', 'lina@example.test', ['instagram' => 'https://www.instagram.com/lina'], 'I like tea'], [$one->name(), $one->email, $one->networks, $one->says]);
        $this->assertSame(0, Seller::query()->where('email', $one->email)->count(), 'nobody opens an account by themselves');

        $this->asTheOwner()->get(route('admin.profiles.members.index'))->assertOk()->assertSee('lina@example.test');
        $this->asTheOwner()->post(route('admin.profiles.members.accept', $one->id))->assertSessionHas('link_of_the_member');
        $member = ProfileMember::query()->latest('id')->firstOrFail();
        $this->assertSame([ProfileMember::INVITED, PublicProfile::DRAFT, 'Lina Fahd', ['instagram' => 'https://www.instagram.com/lina']], [$member->state, $member->profile->status, $member->profile->name, $member->profile->networks]);
        $this->assertSame(Seller::MEMBER, $member->account->status);
        $this->assertSame(0, ProfileApplication::query()->count(), 'what was written is gone');
        $this->asTheOwner()->post(route('admin.profiles.members.accept', $one->id))->assertSessionMissing('link_of_the_member');
        $this->assertSame(1, ProfileMember::query()->whereKey($member->id)->count());
    }

    public function test_a_no_a_machine_and_a_known_address(): void
    {
        $this->turnOn(['door.on' => true, 'door.apply' => true]);
        $this->asks(['website' => 'https://spam.test'])->assertRedirect(route('profile.apply'));
        $this->assertSame(0, ProfileApplication::query()->count());
        $this->asks(['type_id' => $this->typeCalled('store')->id])->assertSessionHasErrors('type_id');
        $this->asks(['networks' => ['instagram' => 'https://elsewhere.test/lina']])->assertSessionHasErrors('networks.instagram');

        $known = tap(Seller::query()->firstOrFail())->update(['email' => 'known@example.test']);
        $this->asks(['email' => $known->email])->assertRedirect(route('profile.apply'))->assertSessionHasNoErrors();
        $one = ProfileApplication::query()->sole();
        $pages = PublicProfile::query()->count();
        $this->asTheOwner()->post(route('admin.profiles.members.accept', $one->id))->assertSessionMissing('link_of_the_member');
        $this->assertSame([$pages, 1], [PublicProfile::query()->count(), ProfileApplication::query()->count()], 'an account that is there is not taken over');

        $this->asTheOwner()->post(route('admin.profiles.members.refuse', $one->id));
        $this->assertSame([$pages, 0], [PublicProfile::query()->count(), ProfileApplication::query()->count()]);
    }
}
