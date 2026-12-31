<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileSections;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Profiles\ProfileTrends;
use App\Services\Theme\SectionReadiness;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** Trending and most followed are counted, and where too little was counted nobody is called either. */
class WhatIsAskedForMostStandsFirstTest extends CommissionTestCase
{
    private const ON = ['system.app' => true, 'links.on' => true, 'following.on' => true, 'trending.on' => true, 'trending.least' => 5];

    /** @var array<string, PublicProfile> */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();
        $this->people = ['noor' => $this->noor];
        foreach (['huda' => 'Huda', 'sara' => 'Sara'] as $slug => $name) {
            $this->people[$slug] = $this->published('influencer', ['slug' => $slug, 'name' => $name, 'on_app' => true]);
        }
        $this->noor->update(['on_app' => true]);
        $this->says(self::ON);
    }

    public function test_as_shipped_nobody_is_trending(): void
    {
        $this->bringsOrders('huda', 9);
        $this->says(['trending.on' => false] + self::ON);

        $this->assertSame([], app(ProfileTrends::class)->people(ProfileTrends::TRENDING));
        $this->assertCount(0, $this->section(['order' => ProfileTrends::TRENDING])['cards']);
        $this->assertCount(3, $this->section([])['cards']);
    }

    public function test_those_who_brought_most_stand_first_and_nobody_below_the_number_is_named(): void
    {
        $this->bringsOrders('huda', 6);
        $this->bringsOrders('sara', 8);
        $this->bringsOrders('noor', 4);
        // A cancelled order and one of long ago count for nobody.
        $this->bringsOrders('noor', 3, ['order_status' => 'canceled']);
        DB::table('profile_order_credits')->whereIn('order_id', $this->bringsOrders('noor', 3))->update(['created_at' => now()->subDays(45)]);
        Cache::flush();

        $this->assertSame(['Sara', 'Huda'], $this->names($this->section(['order' => ProfileTrends::TRENDING])));
        $this->assertSame(SectionReadiness::NO_CONTENT, app(SectionReadiness::class)->verdict('identity_rail', ['order' => ProfileTrends::FOLLOWED], [])['state']);

        // The list of everybody loses nobody: those in front, then the others as they stood.
        $this->says(self::ON + ['directory.order' => ProfileTrends::TRENDING]);
        $this->assertSame(['Sara', 'Huda', 'Noor'], app(ProfileDirectory::class)->page($this->noor->type)->getCollection()->pluck('name')->all());
        $this->says(['trending.least' => 50, 'directory.order' => ProfileTrends::TRENDING] + self::ON);
        $this->assertSame(['Noor', 'Huda', 'Sara'], app(ProfileDirectory::class)->page($this->noor->type)->getCollection()->pluck('name')->all());
    }

    public function test_one_visitor_who_opens_a_link_again_and_again_is_one(): void
    {
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        $this->says(self::ON + ['trending.by' => ProfileTrends::BY_OPENINGS]);
        [$noor, $huda] = [$this->linkOf('noor'), $this->linkOf('huda')];
        foreach (range(1, 40) as $time) {
            $this->opens($noor, 'the same');
        }
        foreach (range(1, 5) as $visitor) {
            $this->opens($huda, "v$visitor");
        }
        Cache::flush();

        $this->assertSame([$this->people['huda']->id], app(ProfileTrends::class)->people(ProfileTrends::TRENDING));
    }

    public function test_the_most_followed_are_counted_from_the_customers_who_follow(): void
    {
        $follow = fn (string $whom, int $many) => DB::table('profile_followers')->insert(array_map(fn (int $customer): array => ['profile_id' => $this->people[$whom]->id, 'user_id' => $customer, 'created_at' => now(), 'updated_at' => now()], range(1, $many)));
        $follow('noor', 5);
        $follow('sara', 7);
        $follow('huda', 4);
        Cache::flush();

        $this->assertSame(['Sara', 'Noor'], $this->names($this->section(['order' => ProfileTrends::FOLLOWED])));
        $this->says(['following.on' => false] + self::ON);
        $this->assertSame([], $this->names($this->section(['order' => ProfileTrends::FOLLOWED])));
    }

    public function test_lists_stand_in_a_section_and_the_trending_ones_are_those_whose_links_brought_most(): void
    {
        [$first, $second] = [$this->listOf('noor', 'Morning'), $this->listOf('huda', 'Evening')];
        $settings = ['shows' => ProfileSections::LISTS];
        $this->assertSame(['Morning', 'Evening'], $this->section($settings)['lists']->map(static fn (array $one): string => $one['list']->heading())->all());

        $link = $this->linkOf('huda', ProfileLink::LIST, $second->id);
        $orders = $this->bringsOrders('huda', 5);
        $this->bringsOrders('noor', 9);
        DB::table('profile_order_credits')->whereIn('order_id', $orders)->update(['link_id' => $link->id]);
        Cache::flush();
        $told = app(ProfilesInTheApp::class)->rail($settings + ['order' => ProfileTrends::TRENDING]);

        $this->assertSame([], $told['people']);
        $this->assertSame([[$second->id, 'Evening', 1, 'huda']], array_map(static fn (array $one): array => [$one['id'], $one['title'], $one['products'], $one['by']['slug']], $told['lists']));
        $this->assertStringEndsWith("/influencers/huda#list-$second->id", $this->section($settings + ['order' => ProfileTrends::TRENDING])['lists'][0]['address']);
        $this->assertArrayNotHasKey('lists', app(ProfilesInTheApp::class)->rail([]));
        $this->assertGreaterThan(0, $first->id);
    }

    /** @return list<int> */
    private function bringsOrders(string $who, int $many, array $more = []): array
    {
        return array_map(fn (): int => $this->theExample($more, credits: [$this->people[$who]->id => 100], write: false)[0], range(1, $many));
    }

    private function linkOf(string $who, string $opens = ProfileLink::PAGE, int $id = 0): ProfileLink
    {
        return ProfileLink::query()->create(['profile_id' => $this->people[$who]->id, 'campaign_id' => 900 + $this->people[$who]->id, 'code' => "of$who", 'opens' => $opens, 'opens_id' => $id, 'is_active' => true]);
    }

    private function opens(ProfileLink $link, string $visitor): void
    {
        DB::connection(config('analytics.connection'))->table('analytics_campaign_clicks')->insert(['campaign_id' => $link->campaign_id, 'visitor_id' => $visitor, 'is_bot' => 0, 'clicked_at' => now()]);
    }

    private function listOf(string $who, string $title): ProfileCollection
    {
        $list = ProfileCollection::query()->create(['profile_id' => $this->people[$who]->id, 'kind' => 'picks', 'title' => $title, 'is_shown' => true, 'sort' => 0]);
        $list->products()->attach(WholeShop::IN_HOUSE_PRODUCT);

        return $list;
    }

    private function section(array $settings): array
    {
        return app(ProfileSections::class)->rail($settings);
    }

    private function names(array $section): array
    {
        return $section['cards']->pluck('name')->all();
    }

    private function says(array $settings): void
    {
        $this->turnOn($settings);
        Cache::flush();
    }
}
