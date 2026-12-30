<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Theme\SectionReadiness;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\ReadsTheMapOfTheShop;

/** Cards of the people and shops in the sections of a page, in the search and in the map of the site. */
class ThePeopleOfTheShopStandElsewhereTooTest extends ProfilesOfTheWholeShopTestCase
{
    use ReadsTheMapOfTheShop;

    /** @param array<string, mixed> $settings */
    private function drawn(string $type, array $settings): string
    {
        return view('theme-sections.home', ['__sections' => [['id' => 9001, 'uuid' => 'x', 'type' => $type, 'settings' => $settings, 'blocks' => []]]])->render();
    }

    private function noura(): PublicProfile
    {
        $profile = $this->published('influencer', ['name' => 'Noura Salem', 'headline' => 'Quiet evenings', 'about' => 'I try a cream for a month.', 'slug' => 'noura', 'video_url' => 'https://example.com/film']);
        ProfileCollection::query()->create(['profile_id' => $profile->id])->products()->attach([WholeShop::PRODUCT, WholeShop::IN_HOUSE_PRODUCT]);

        return $profile;
    }

    public function test_a_section_shows_them_only_while_the_owner_has_turned_them_on(): void
    {
        $noura = $this->noura();
        $this->published('beauty_expert', ['name' => 'Huda Karim', 'slug' => 'huda']);
        $readiness = app(SectionReadiness::class);

        $this->assertStringNotContainsString('tbs-identity', $this->drawn('identity_rail', []) . $this->drawn('identity_feature', ['profile_id' => $noura->id]));
        $this->assertSame(SectionReadiness::NO_CONTENT, $readiness->verdict('identity_rail', [], [])['state']);

        $this->turnOn();
        $everyone = $this->drawn('identity_rail', []);
        $this->assertStringContainsString('Noura Salem', $everyone);
        $this->assertStringContainsString('Huda Karim', $everyone);

        $influencers = $this->drawn('identity_rail', ['of_type' => 'profile_influencer']);
        $this->assertStringContainsString('/influencers"', $influencers);
        $this->assertStringNotContainsString('Huda Karim', $influencers);
        $this->assertStringNotContainsString('Huda Karim', $this->drawn('identity_rail', ['profile_ids' => (string) $noura->id]));

        $this->assertStringNotContainsString('tbs-identity', $this->drawn('identity_feature', []));
        $feature = $this->drawn('identity_feature', ['profile_id' => $noura->id, 'limit' => 4]);
        $this->assertStringContainsString('lk-people__goods', $feature);
        $this->assertStringContainsString('/influencers/noura', $feature);
    }

    public function test_every_design_is_drawn_as_itself(): void
    {
        $noura = $this->noura();
        $this->turnOn();

        $bodies = [];
        foreach (ProfileSettingRegistry::CARDS as $card) {
            $drawn = $this->drawn('identity_feature', ['profile_id' => $noura->id, 'card' => $card, 'limit' => 0]);
            $this->assertStringContainsString('lk-pc is-' . $card, $drawn);
            $this->assertStringContainsString('Noura Salem', $drawn, $card);
            $this->assertStringContainsString('/influencers/noura', $drawn, $card);
            $bodies[$card] = $drawn;
        }
        $this->assertStringContainsString('lk-pc__film', $bodies['video_profile']);
        $this->assertStringContainsString('<details', $bodies['expandable']);
        $this->assertStringContainsString('lk-pc__ring', $bodies['circular_story']);
        $this->assertSame(2, substr_count(explode('lk-pc__faces', $bodies['product_showcase'])[1], '<img'));
        $this->assertStringContainsString('lk-pc__faces', $bodies['featured_campaign']);
    }

    public function test_the_head_of_the_page_wears_the_look_the_owner_gave_it_and_leads_to_the_film(): void
    {
        $this->noura();
        $this->turnOn(['look.ground' => 'evening', 'look.shape' => 'round']);

        $this->get('/influencers/noura')->assertOk()
            ->assertSee('data-pc-shape="round" data-pc-ground="evening"', false)
            ->assertSee('href="https://example.com/film"', false);
    }

    public function test_the_search_finds_them_by_name(): void
    {
        $this->noura();
        $search = fn (): string => (string) $this->get('/searched-products?name=Noura')->assertOk()->json('result');

        $this->assertStringNotContainsString('/influencers/noura', $search());
        $this->get('/products?name=Noura')->assertOk()->assertDontSee('/influencers/noura');

        $this->turnOn();
        $this->assertStringContainsString('/influencers/noura', $search());
        $this->get('/products?name=Noura')->assertOk()->assertSee('/influencers/noura');
        $this->get('/products?name=Nobody')->assertOk()->assertDontSee('/influencers/noura');
    }

    public function test_the_owner_chooses_them_in_the_studio_by_name(): void
    {
        $noura = $this->noura();
        $this->turnOn();

        foreach (['?resource=profile&q=Nour', '?resource=profile&ids=' . $noura->id] as $at => $asked) {
            $this->asTheOwner()->getJson(route($at === 0 ? 'admin.theme.builder.resources' : 'admin.theme.builder.resource-labels') . $asked)
                ->assertOk()->assertJsonFragment(['value' => $noura->id, 'label' => 'Noura Salem']);
        }
    }

    public function test_the_written_map_of_the_site_names_their_pages_only_while_they_are_shown(): void
    {
        $this->noura();
        $this->assertStringNotContainsString('/influencers', $this->mapOfTheShop());

        $this->turnOn();
        $map = $this->mapOfTheShop();
        $this->assertStringContainsString('/influencers</loc>', $map);
        $this->assertStringContainsString('/influencers/noura</loc>', $map);
    }
}
