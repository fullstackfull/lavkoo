<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\WholeShop;

/** Everything of the profiles is done in the panel, without a console, and what is done there is what customers see. */
class TheOwnerKeepsTheProfilesInThePanelTest extends ProfilesOfTheWholeShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('business_settings')->updateOrInsert(['type' => 'pnc_language'], ['value' => json_encode(['en', 'sa'])]);
        cacheRemoveByType(type: 'business_settings');
    }

    public function test_the_owner_makes_a_person_turns_the_profiles_on_and_customers_see_the_person_in_their_language(): void
    {
        $this->assertSame(['en', 'sa'], ProfileForm::languages());
        $type = $this->typeCalled('influencer');
        $this->asTheOwner();

        $this->post(route('admin.profiles.types.update', $type), ['is_active' => 1, 'words' => ['en' => ['one' => ['any' => 'Star'], 'list_title' => ['any' => 'Our stars']], 'sa' => []]])->assertRedirect();
        $this->post(route('admin.profiles.store'), ['type_id' => $type->id, 'words' => ['en' => ['name' => 'Huda', 'headline' => 'Quiet scents'], 'sa' => ['name' => 'هدى']]])->assertRedirect();
        $huda = PublicProfile::query()->sole();
        $this->assertSame([PublicProfile::DRAFT, 'huda'], [$huda->status, $huda->slug]);

        $this->post(route('admin.profiles.update', $huda), $this->asWritten($huda, ['status' => PublicProfile::ACTIVE, 'is_verified' => 1]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/influencers')->assertNotFound();
        $this->saveSettings(['system.on' => 1, 'system.web' => 1, 'look.card' => 'minimal'], do: 'publish');

        $this->get('/influencers')->assertOk()->assertSee('Our stars')->assertSee('Star')->assertSee('Huda')->assertSee('is-minimal');
        $this->withSession(['local' => 'sa', 'direction' => 'rtl'])->get('/influencers/huda')->assertOk()->assertSee('هدى')->assertSee('Quiet scents');
    }

    public function test_every_page_of_the_profiles_opens_in_the_panel(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda']);
        ProfileCollection::query()->create(['profile_id' => $huda->id, 'kind' => 'picks'])->products()->attach(WholeShop::PRODUCT);
        $this->turnOn();
        $this->asTheOwner();

        $this->get(route('admin.profiles.index'))->assertOk()->assertSee('Huda');
        $this->get(route('admin.profiles.create'))->assertOk();
        $this->get(route('admin.profiles.edit', $huda))->assertOk()->assertSee('name="words[sa][name]"', false)->assertSee('name="products[0][id]" value="' . WholeShop::PRODUCT . '"', false);
        $this->get(route('admin.profiles.types.index'))->assertOk();
        $this->get(route('admin.profiles.settings.show'))->assertOk()->assertSee('settings[system.on]', false)->assertDontSee('settings[system.app]', false);
        $this->get(route('admin.profiles.settings.show', ['step' => 'type', 'id' => $huda->type_id]))->assertOk()->assertDontSee('settings[system.on]', false);
        $this->get(route('admin.profiles.settings.show', ['step' => 'profile', 'id' => $huda->id]))->assertOk()->assertSee('settings[look.card]', false);
    }

    public function test_nobody_without_the_panel_opens_or_writes_any_of_it(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda']);

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->assertStringNotContainsString('Huda', (string) $this->get(route('admin.profiles.index'))->getContent());
        $this->post(route('admin.profiles.update', $huda), $this->asWritten($huda, ['status' => PublicProfile::HIDDEN]));
        $this->assertSame(PublicProfile::ACTIVE, $huda->fresh()->status);
    }

    public function test_a_draft_is_looked_at_published_and_taken_back(): void
    {
        $this->published('influencer', ['name' => 'Huda']);
        $this->turnOn(['look.card' => 'minimal']);
        $this->asTheOwner();

        $look = $this->saveSettings(['system.on' => 1, 'system.web' => 1, 'look.card' => 'editorial'], do: 'look')->headers->get('Location');
        $this->get($look)->assertOk()->assertSee('is-editorial');
        $this->app->forgetScopedInstances();
        $this->get('/influencers')->assertOk()->assertSee('is-minimal');

        $this->saveSettings(['system.on' => 1, 'system.web' => 1, 'look.card' => 'editorial'], do: 'publish');
        $this->get('/influencers')->assertOk()->assertSee('is-editorial');

        $this->post(route('admin.profiles.settings.go-back', ProfileSettingRevision::query()->where('revision', 1)->value('id')))->assertRedirect();
        $this->app->forgetScopedInstances();
        $this->get('/influencers')->assertOk()->assertSee('is-minimal');
    }

    public function test_settings_somebody_else_changed_meanwhile_are_not_written_over(): void
    {
        $this->turnOn(['look.card' => 'minimal']);
        $this->turnOn(['look.card' => 'editorial']);

        $this->asTheOwner()->post(route('admin.profiles.settings.save'), ['do' => 'publish', 'seen' => 1, 'settings' => ['look.card' => 'full_cover']])->assertRedirect();

        $this->assertSame('editorial', app(ProfileSheets::class)->find('store')->live['look.card']);
        $this->assertNull(app(ProfileSheets::class)->find('store')->draft);
    }

    public function test_the_goods_stand_in_the_order_they_are_sent_and_only_goods_that_exist(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda']);
        $this->turnOn();
        $this->asTheOwner();

        $this->get(route('admin.profiles.goods.find', ['q' => (string) DB::table('products')->where('id', WholeShop::PRODUCT)->value('name')]))->assertOk()->assertJsonFragment(['id' => WholeShop::PRODUCT]);
        $this->post(route('admin.profiles.goods.store', $huda), ['kind' => 'routine', 'is_shown' => 1, 'words' => ['en' => ['title' => 'Mornings'], 'sa' => ['title' => 'الصباح']], 'products' => [
            ['id' => WholeShop::PRODUCT, 'says' => 'First of all', 'step' => 'One'], ['id' => 999999], ['id' => WholeShop::IN_HOUSE_PRODUCT],
        ]])->assertRedirect();
        $list = $huda->collections()->sole();
        $this->assertSame([WholeShop::PRODUCT, WholeShop::IN_HOUSE_PRODUCT], $list->products()->pluck('products.id')->all());
        $this->get('/influencers/huda')->assertOk()->assertSee('Mornings')->assertSee('First of all');

        $this->post(route('admin.profiles.goods.update', [$huda, $list->id]), ['kind' => 'routine', 'is_shown' => 1, 'products' => [['id' => WholeShop::IN_HOUSE_PRODUCT], ['id' => WholeShop::PRODUCT]]])->assertRedirect();
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT], $list->products()->pluck('products.id')->all());

        $this->post(route('admin.profiles.goods.delete', [$this->published('influencer', ['name' => 'Somebody else']), $list->id]))->assertNotFound();
        $this->post(route('admin.profiles.goods.delete', [$huda, $list->id]))->assertRedirect();
        $this->assertSame(0, $huda->collections()->count());
    }

    public function test_a_picture_is_kept_and_taken_away(): void
    {
        Storage::fake('public');
        $huda = $this->published('influencer', ['name' => 'Huda']);
        $this->asTheOwner();

        $this->post(route('admin.profiles.update', $huda), $this->asWritten($huda, ['avatar' => UploadedFile::fake()->image('huda.jpg', 400, 500)]))->assertSessionHasNoErrors();
        $kept = $huda->fresh()->avatar;
        Storage::disk('public')->assertExists('profile/' . $kept);

        $this->post(route('admin.profiles.update', $huda), $this->asWritten($huda, ['without_avatar' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($huda->fresh()->avatar);
        Storage::disk('public')->assertMissing('profile/' . $kept);
    }

    public function test_what_the_shop_does_not_want_shown_is_not_shown(): void
    {
        $huda = $this->published('influencer', ['name' => 'Huda', 'headline' => 'Quiet scents', 'about' => 'Born by the sea']);
        $this->turnOn();
        $this->get('/influencers/huda')->assertSee('Quiet scents')->assertSee('Born by the sea')->assertSee('lk-person-share');

        $this->turnOn(['show.headline' => false, 'show.about' => false, 'show.share' => false]);
        $this->get('/influencers/huda')->assertOk()->assertDontSee('Quiet scents')->assertDontSee('Born by the sea')->assertDontSee('lk-person-share');
    }

    /** @param array<string, mixed> $settings */
    private function saveSettings(array $settings, string $do): TestResponse
    {
        $answer = $this->post(route('admin.profiles.settings.save'), ['do' => $do, 'seen' => (int) app(ProfileSheets::class)->find('store')->revision, 'settings' => $settings])->assertRedirect()->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();

        return $answer;
    }

    /**
     * @param array<string, mixed> $changed
     * @return array<string, mixed> the form as the page fills it in
     */
    private function asWritten(PublicProfile $profile, array $changed): array
    {
        return $changed + ['type_id' => $profile->type_id, 'slug' => $profile->slug, 'status' => $profile->status, 'on_web' => 1, 'words' => ['en' => ['name' => $profile->name, 'headline' => $profile->headline]]];
    }
}
