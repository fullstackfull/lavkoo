<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\SocialNetworks;
use PHPUnit\Framework\Attributes\DataProvider;

/** The accounts of somebody on social networks: the networks the shop knows, addresses of the network itself, and shown only once the shop turned them on. */
class APersonIsFoundOnSocialNetworksTest extends ProfilesOfTheWholeShopTestCase
{
    use LetsAMemberIn;

    private const INSTAGRAM = 'https://www.instagram.com/noor.scents';

    private PublicProfile $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->page = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor', 'networks' => ['instagram' => self::INSTAGRAM]]);
    }

    /** @return array<string, array{string, string, ?string}> */
    public static function written(): array
    {
        return [
            'a name' => ['instagram', '@noor.scents', self::INSTAGRAM],
            'a copied address with marks behind it' => ['instagram', 'https://instagram.com/noor.scents/?utm_source=x&igsh=1#a', self::INSTAGRAM],
            'an address without its beginning' => ['tiktok', 'tiktok.com/@noor', 'https://www.tiktok.com/@noor'],
            'an earlier host of a network' => ['x', 'http://twitter.com/noor', 'https://x.com/noor'],
            'a person behind a question mark' => ['facebook', 'https://facebook.com/profile.php?id=100077&next=https://evil.example', 'https://www.facebook.com/profile.php?id=100077'],
            'a channel' => ['whatsapp', 'https://whatsapp.com/channel/0029VaAbC', 'https://www.whatsapp.com/channel/0029VaAbC'],
            'another site' => ['instagram', 'https://evil.example/instagram.com/noor', null],
            'a host that only begins alike' => ['instagram', 'https://instagram.com.evil.example/noor', null],
            'somebody before the host' => ['instagram', 'https://instagram.com@evil.example/noor', null],
            'another network' => ['instagram', 'https://tiktok.com/@noor', null],
            'a way out of a network' => ['youtube', 'https://www.youtube.com/redirect?q=https://evil.example', null],
            'a script' => ['x', 'javascript:alert(1)', null],
            'a network alone' => ['instagram', 'instagram.com', null],
            'an unknown network' => ['orkut', '@noor', null],
        ];
    }

    #[DataProvider('written')]
    public function test_only_an_address_of_the_network_itself_is_kept(string $network, string $written, ?string $kept): void
    {
        $this->assertSame($kept, SocialNetworks::address($network, $written));
    }

    public function test_nothing_of_it_is_seen_before_the_shop_turns_it_on(): void
    {
        $this->turnOn(['system.app' => true, 'door.on' => true]);
        $this->page->update(['on_app' => true]);
        $member = $this->letIn($this->page);
        $this->asACustomer()->get($this->address())->assertOk()->assertDontSee('instagram.com/noor', false);
        $this->assertArrayNotHasKey('networks', $this->getJson('/api/v1/profiles/noor')->assertOk()->json());
        $this->asTheMember($member)->get('/my-page')->assertOk()->assertDontSee('networks[instagram]', false);
        $this->asTheMember($member)->post('/my-page/networks', ['networks' => ['instagram' => '@other']])->assertForbidden();
        $this->asTheOwner()->get("/admin/profiles/{$this->page->id}")->assertOk()->assertDontSee('networks[instagram]', false);
    }

    public function test_the_page_the_card_and_the_app_lead_there_and_say_nothing_of_the_shop(): void
    {
        $this->turnOn(['system.app' => true, 'networks.on' => true]);
        $this->page->update(['on_app' => true]);
        $link = 'href="' . self::INSTAGRAM . '" target="_blank" rel="noopener noreferrer nofollow"';
        $this->get($this->address())->assertOk()->assertSee($link, false)->assertSee('"sameAs":["' . self::INSTAGRAM . '"]', false);
        $this->get('/' . $this->page->type->prefix)->assertOk()->assertSee($link, false);
        $this->assertSame([['network' => 'instagram', 'name' => translate('instagram'), 'address' => self::INSTAGRAM]], $this->getJson('/api/v1/profiles/noor')->assertOk()->json('networks'));

        $this->turnOn(['networks.on' => true, 'networks.which' => ['tiktok'], 'system.app' => true]);
        $this->get($this->address())->assertOk()->assertDontSee(self::INSTAGRAM, false);
        $this->assertSame(['instagram' => self::INSTAGRAM], $this->page->fresh()->networks);
    }

    public function test_a_member_writes_and_customers_see_it_after_the_yes_of_the_shop(): void
    {
        $this->turnOn(['networks.on' => true, 'door.on' => true]);
        $member = $this->letIn($this->page);
        $this->asTheMember($member)->post('/my-page/networks', ['networks' => ['instagram' => 'https://evil.example/noor']])->assertSessionHasErrors('networks.instagram');
        $this->asTheMember($member)->post('/my-page/networks', ['networks' => ['instagram' => '', 'tiktok' => '@noor']])->assertSessionHasNoErrors();
        $this->assertSame(['instagram' => self::INSTAGRAM], $this->page->fresh()->networks);

        $this->asTheMember($member)->post('/my-page/send');
        $asked = ProfileChangeRequest::query()->sole();
        $this->asTheOwner()->get("/admin/profiles/members/changes/$asked->id")->assertOk()->assertSee('https://www.tiktok.com/@noor')->assertSee(self::INSTAGRAM);
        app(MemberApproval::class)->approve($asked, app(PageAsItWouldBe::class)->mark($asked));
        $this->assertSame(['tiktok' => 'https://www.tiktok.com/@noor'], $this->page->fresh()->networks);
    }

    public function test_a_shop_that_asks_for_no_yes_has_them_on_the_page_at_once_and_an_earlier_draft_does_not_come_back(): void
    {
        $this->turnOn(['networks.on' => true, 'door.on' => true]);
        $member = $this->letIn($this->page);
        $this->asTheApp($member, 'post', 'networks', ['networks' => ['instagram' => '@draft']])->assertOk()->assertJsonPath('state.networks.waits', true)->assertJsonPath('state.networks.fields.0.address', 'https://www.instagram.com/draft');
        $this->turnOn(['networks.on' => true, 'door.on' => true, 'networks.approved' => false]);
        $this->asTheApp($member, 'post', 'networks', ['networks' => ['instagram' => '@now']])->assertOk()->assertJsonPath('state.networks.waits', false);
        $this->assertSame(['instagram' => 'https://www.instagram.com/now'], $this->page->fresh()->networks);
        $this->assertSame(0, ProfileChangeRequest::query()->count());
    }

    public function test_a_member_without_this_part_and_another_member_change_nothing_of_it(): void
    {
        $this->turnOn(['networks.on' => true, 'networks.approved' => false, 'door.on' => true]);
        $member = $this->letIn($this->page, ['words']);
        $this->asTheMember($member)->post('/my-page/networks', ['networks' => ['instagram' => '@other']])->assertForbidden();
        $this->asTheApp($member, 'post', 'networks', ['networks' => ['instagram' => '@other']])->assertForbidden();

        $other = $this->letIn($this->published('influencer', ['slug' => 'huda', 'name' => 'Huda']), ['networks'], 'huda@example.com');
        $this->asTheMember($other)->post('/my-page/networks', ['profile_id' => $this->page->id, 'networks' => ['instagram' => '@huda']])->assertSessionHasNoErrors();
        $this->assertSame(['instagram' => self::INSTAGRAM], $this->page->fresh()->networks);
        $this->assertSame(['instagram' => 'https://www.instagram.com/huda'], ProfileMember::query()->find($other->id)->profile->networks);
    }

    private function address(): string
    {
        return '/' . ltrim(app(ProfileAddresses::class)->path($this->page->load('type')), '/');
    }
}
