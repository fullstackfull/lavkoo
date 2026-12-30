<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Profiles\ProfileWriter;
use App\Services\Theme\ComponentCapabilityRegistry;
use App\Services\Theme\ThemeSourceMap;
use Tests\Support\PublicAnswers\WholeShop;

/** The customer app is told of the people and shops only where the owner shows them in the app, and never of the account behind one. */
class TheAppIsToldOfTheProfilesTest extends ProfilesOfTheWholeShopTestCase
{
    private const NEVER_TOLD = ['seller_id', 'user_id', 'shop_id', 'email', 'phone', 'status', 'uuid', 'created_by', 'audit'];

    private function noura(): PublicProfile
    {
        $noura = $this->published('influencer', ['name' => 'Noura Salem', 'headline' => 'Quiet evenings', 'about' => 'I try a cream for a month.', 'gender' => 'f', 'slug' => 'noura']);
        ProfileCollection::query()->create(['profile_id' => $noura->id, 'kind' => 'routine', 'title' => 'Evening routine'])->products()
            ->attach([WholeShop::IN_HOUSE_PRODUCT => ['says' => 'Light and quiet', 'step' => 'First', 'sort' => 0], WholeShop::PRODUCT => ['says' => null, 'step' => null, 'sort' => 1]]);

        return $noura;
    }

    public function test_an_app_is_told_nothing_until_the_owner_shows_them_in_the_app(): void
    {
        $this->noura();

        foreach ([[], ['system.app' => true, 'system.on' => false]] as $settings) {
            $this->turnOn($settings);
            $this->assertArrayNotHasKey('identities', $this->getJson('/api/v1/config')->assertOk()->json());
            foreach (['/api/v1/profiles', '/api/v1/profiles?kind=influencers', '/api/v1/profiles/noura', '/api/v1/profiles/who-chose/' . WholeShop::PRODUCT] as $address) {
                $this->getJson($address)->assertNotFound();
            }
            $this->assertSame([], app(ProfilesInTheApp::class)->rail([])['people']);
            $this->assertSame('', app(ProfilesInTheApp::class)->stamp());
        }
    }

    public function test_an_app_reads_the_kinds_a_list_a_page_and_who_chose_a_product(): void
    {
        $noura = $this->noura();
        $this->turnOn(['system.app' => true, 'look.card' => 'influencer_portrait', 'content.chosen_by' => true]);

        $this->assertSame(['influencers'], array_column($this->getJson('/api/v1/config')->assertOk()->json('identities.kinds'), 'kind'));

        $list = $this->getJson('/api/v1/profiles?kind=influencers')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('profiles.0.name', 'Noura Salem')->assertJsonPath('profiles.0.card', 'influencer_portrait');
        $this->assertNotSame('', $list->json('title'));
        $this->getJson('/api/v1/profiles?kind=vendors')->assertNotFound();
        $this->getJson('/api/v1/profiles?q=Noura')->assertOk()->assertJsonPath('profiles.0.slug', 'noura');
        $this->getJson('/api/v1/profiles')->assertOk()->assertExactJson(['profiles' => []]);

        $page = $this->getJson('/api/v1/profiles/noura')->assertOk()
            ->assertJsonPath('lists.0.title', 'Evening routine')
            ->assertJsonPath('lists.0.products.0.says', 'Light and quiet')
            ->assertJsonPath('lists.0.products.0.product.id', WholeShop::IN_HOUSE_PRODUCT)
            ->assertJsonPath('lists.0.products.1.product.id', WholeShop::PRODUCT)
            ->assertJsonPath('share_url', url('/influencers/noura'));
        $this->getJson('/api/v1/profiles/who-chose/' . WholeShop::IN_HOUSE_PRODUCT)->assertOk()->assertJsonPath('profiles.0.slug', 'noura')->assertJsonPath('profiles.0.says', 'Light and quiet');

        foreach ([$list->json('profiles.0'), collect($page->json())->except('lists')->all()] as $told) {
            $this->assertSame([], array_intersect(self::NEVER_TOLD, array_keys($told)));
        }

        app(ProfileWriter::class)->change($noura, ['on_app' => false]);
        $this->getJson('/api/v1/profiles/noura')->assertNotFound();
        $this->getJson('/api/v1/profiles?kind=influencers')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_the_sections_travel_with_their_people_and_the_products_of_the_one_shown(): void
    {
        $noura = $this->noura();
        $this->turnOn(['system.app' => true]);
        $told = app(ProfilesInTheApp::class);

        $rail = $told->rail(['of_type' => 'profile_influencer', 'card' => 'circular_story']);
        $this->assertSame(['Noura Salem', 'circular_story'], [$rail['people'][0]['name'], $rail['people'][0]['card']]);
        $this->assertSame('influencers', $rail['people_kind']['kind']);
        $this->assertSame('Noura Salem', $told->feature(['profile_id' => $noura->id])['people'][0]['name']);
        $this->assertSame([], $told->feature([]));
        $this->assertSame(WholeShop::IN_HOUSE_PRODUCT . ',' . WholeShop::PRODUCT, app(ThemeSourceMap::class)->for('identity_feature', ['profile_id' => $noura->id, 'limit' => 4], [])['params']['ids']);
        foreach (['identity_rail', 'identity_feature'] as $type) {
            $this->assertTrue(app(ComponentCapabilityRegistry::class)->isAppSafe($type));
        }
    }

    public function test_the_page_an_app_keeps_is_asked_for_again_when_somebody_is_hidden(): void
    {
        $noura = $this->noura();
        $this->turnOn(['system.app' => true]);
        $before = app(ProfilesInTheApp::class)->stamp();
        $this->assertSame($before, app(ProfilesInTheApp::class)->stamp());

        app(ProfileWriter::class)->setStatus($noura, PublicProfile::HIDDEN);
        $this->assertNotSame($before, app(ProfilesInTheApp::class)->stamp());
    }
}
