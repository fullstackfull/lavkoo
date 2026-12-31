<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\PublicProfile;
use App\Models\Theme;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileSteps;

/** A country and a theme may say otherwise than the shop. The panel writes it, the drawn pages follow it, and it is told which step wins. */
class ACountryAndAThemeSayOtherwiseTest extends ProfilesOfTheWholeShopTestCase
{
    private PublicProfile $noor;

    private Theme $seen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noor = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor']);
        Theme::query()->update(['is_active' => false]);
        $this->seen = Theme::query()->create(['name' => 'Evening', 'slug' => 'evening-of-the-test', 'is_active' => true]);
        $this->turnOn(['steps.on' => true]);
    }

    private function says(string $step, string $id, array $settings): void
    {
        $this->asTheOwner()->post(route('admin.profiles.settings.save', ['step' => $step, 'id' => $id]), ['settings' => $settings, 'do' => 'publish', 'seen' => 0])->assertSessionHasNoErrors()->assertRedirect(route('admin.profiles.settings.show', ['step' => $step, 'id' => $id]));
        $this->app->forgetScopedInstances();
    }

    public function test_as_shipped_there_is_no_such_page(): void
    {
        $this->turnOn();
        $this->asTheOwner()->get(route('admin.profiles.steps.index'))->assertNotFound();
        $this->asTheOwner()->get(route('admin.profiles.settings.show', ['step' => 'theme', 'id' => $this->seen->id]))->assertNotFound();
        $this->asTheOwner()->get(route('admin.profiles.settings.show', ['step' => 'country', 'id' => $this->country()]))->assertNotFound();
        $this->asTheOwner()->get(route('admin.profiles.settings.show'))->assertOk()->assertDontSee(route('admin.profiles.steps.index'));
    }

    public function test_what_a_theme_says_is_drawn_while_customers_see_that_theme(): void
    {
        $this->says('theme', (string) $this->seen->id, ['look.card' => 'minimal', 'look.shape' => '']);
        $this->assertSame('minimal', app(ProfileCard::class)->look(type: $this->noor->type)['card']);
        $this->assertSame('arch', app(ProfileCard::class)->look(type: $this->noor->type)['shape'], 'what the theme leaves empty is as the shop says');

        $this->seen->update(['is_active' => false]);
        Theme::query()->create(['name' => 'Morning', 'slug' => 'morning-of-the-test', 'is_active' => true]);
        $this->app->forgetScopedInstances();
        $this->assertSame('influencer_portrait', app(ProfileCard::class)->look(type: $this->noor->type)['card']);
    }

    public function test_a_country_says_only_what_its_customers_see_and_is_not_shipped_a_switch_of_the_shop(): void
    {
        $this->says('country', $this->country(), ['show.headline' => '0', 'steps.on' => '1', 'letters.paid' => '1', 'limits.cards' => ['minimal', 'influencer_portrait']]);

        $sheet = app(ProfileSheets::class)->find(scope: 'store', country: $this->country());
        $this->assertSame(['limits.cards', 'show.headline'], collect($sheet->live)->keys()->sort()->values()->all());
        $settings = app(ProfileSettings::class);
        $this->assertFalse($settings->explain('show.headline', profile: $this->noor, country: $this->country())['value']);
        $this->assertTrue($settings->explain('show.headline', profile: $this->noor, country: '')['value']);
        $this->asTheOwner()->get(route('admin.profiles.settings.show', ['step' => 'country', 'id' => 'ZZ']))->assertNotFound();
    }

    public function test_the_page_says_which_step_wins_and_what_the_shop_does_not_allow(): void
    {
        $this->says('theme', (string) $this->seen->id, ['look.card' => 'minimal']);
        $this->says('type', (string) $this->noor->type_id, ['look.card' => 'editorial']);
        $this->says('country', $this->country(), ['look.shape' => 'round', 'limits.cards' => ['influencer_portrait', 'minimal']]);

        $rows = collect(app(ProfileSteps::class)->whoWins(country: $this->country(), themeId: $this->seen->id, typeId: $this->noor->type_id, profile: $this->noor))->keyBy('key');
        $this->assertSame(['store_market', 'round', ['shipped' => 'arch']], [$rows['look.shape']['from'], $rows['look.shape']['value'], $rows['look.shape']['over']]);
        $this->assertSame(['type', 'theme', 'shipped'], [$rows['look.card']['from'], ...array_keys($rows['look.card']['over'])]);
        $this->assertTrue($rows['look.card']['limited']);

        $this->asTheOwner()->get(route('admin.profiles.steps.index', ['type' => $this->noor->type_id, 'profile' => $this->noor->id]))->assertOk()
            ->assertSee(translate('from_the_settings_of_the_country'))->assertSee(translate('the_shop_does_not_allow_what_was_asked_for'))->assertSee('Evening');
    }

    private function country(): string
    {
        return app(ProfileSteps::class)->countries()[0]['code'];
    }
}
