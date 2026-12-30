<?php

namespace Tests\Feature\Profiles;

use App\Models\AuditLog;
use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileSystem;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The settings of the profiles: off until somebody turns them on, the narrowest step wins, the limits of the shop come last, and a draft is nobody's but the preview's. */
class TheSettingsOfTheProfilesTest extends ProfilesTestCase
{
    public function test_nothing_is_on_until_the_shop_turns_it_on(): void
    {
        $this->assertFalse(app(ProfileSystem::class)->isShownOn('web'));
        $this->assertFalse(app(ProfileSystem::class)->isShownOn('app'));

        $this->publish('store', 0, ['system.on' => true, 'system.web' => true]);

        $this->assertTrue(app(ProfileSystem::class)->isShownOn('web'));
        $this->assertFalse(app(ProfileSystem::class)->isShownOn('app'));
    }

    public function test_a_shop_whose_tables_are_not_built_yet_shows_no_profiles_and_does_not_fail(): void
    {
        Schema::drop('profile_setting_revisions');
        Schema::drop('profile_setting_sheets');

        $this->assertFalse(app(ProfileSystem::class)->isShownOn('web'));
    }

    public function test_while_it_is_off_a_second_question_asks_the_database_nothing(): void
    {
        app(ProfileSystem::class)->isShownOn('web');
        DB::enableQueryLog();
        $this->app->forgetScopedInstances();

        app(ProfileSystem::class)->isShownOn('web');

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_the_narrowest_step_wins_and_says_that_it_did(): void
    {
        $profile = $this->profile(type: 'influencer');
        $settings = app(ProfileSettings::class);
        $asked = fn (): array => app(ProfileSettings::class)->explain('look.card', profile: $profile, themeId: 5);

        $this->assertSame(['value' => 'influencer_portrait', 'from' => 'shipped', 'limited' => false], $asked());
        foreach (['store' => [0, 'minimal'], 'theme' => [5, 'editorial'], 'type' => [$profile->type_id, 'store_logo'], 'profile' => [$profile->id, 'full_cover']] as $scope => [$id, $card]) {
            $this->publish($scope, $id, ['look.card' => $card]);
            $this->assertSame(['value' => $card, 'from' => $scope, 'limited' => false], $asked());
        }
        $this->assertSame('store_logo', $settings->get('look.card', typeId: $profile->type_id));
    }

    public function test_the_limits_of_the_shop_are_read_last(): void
    {
        $profile = $this->profile(type: 'influencer');
        $this->publish('profile', $profile->id, ['look.card' => 'editorial', 'content.products_max' => 150]);
        $this->publish('store', 0, ['limits.cards' => ['minimal', 'store_logo'], 'limits.products_max' => 40]);

        $this->assertSame(['value' => 'store_logo', 'from' => 'profile', 'limited' => true], app(ProfileSettings::class)->explain('look.card', profile: $profile));
        $this->assertSame(40, app(ProfileSettings::class)->get('content.products_max', profile: $profile));
    }

    public function test_a_sheet_holds_only_what_may_stand_in_it(): void
    {
        $asked = ['system.on' => '1', 'look.card' => 'a-card-nobody-drew', 'content.products_max' => 9000, 'directory.per_page' => 'many', 'a.key' => 1, 'look.shape' => ['arch']];

        $this->assertSame(['content.products_max' => 200], ProfileSettingRegistry::clean($asked, 'profile'));
        $this->assertSame(['system.on' => true, 'content.products_max' => 200], ProfileSettingRegistry::clean($asked, 'store'));
    }

    public function test_a_draft_is_seen_by_its_preview_alone(): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft($sheets->find('store'), ['look.card' => 'minimal']);
        $token = $sheets->previewToken($sheet);

        $this->assertSame('influencer_portrait', app(ProfileSettings::class)->get('look.card'));
        $this->assertTrue($sheets->openedBy($token)?->is($sheet));
        app(ProfileSettings::class)->previewing($sheets->openedBy($token));
        $this->assertSame('minimal', app(ProfileSettings::class)->get('look.card'));

        $this->assertNull($sheets->openedBy('9' . $token));
        $this->assertNull($sheets->openedBy([$token]));
        $this->travel(ProfileSheets::PREVIEW_MINUTES + 1)->minutes();
        $this->assertNull($sheets->openedBy($token));
    }

    public function test_what_is_published_is_kept_recorded_and_can_be_brought_back(): void
    {
        $this->publish('store', 0, ['look.card' => 'minimal']);
        $sheet = $this->publish('store', 0, ['look.card' => 'editorial']);

        app(ProfileSheets::class)->goBackTo(ProfileSettingRevision::query()->where('revision', 1)->sole());

        $this->assertSame('minimal', app(ProfileSettings::class)->get('look.card'));
        $this->assertSame([3, 2, 1], app(ProfileSheets::class)->history($sheet)->pluck('revision')->all());
        $this->assertSame(['profile.settings_published', 'profile.settings_published', 'profile.settings_restored'], AuditLog::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_nobody_writes_over_what_they_never_saw(): void
    {
        $sheet = $this->publish('store', 0, ['look.card' => 'minimal']);
        app(ProfileSheets::class)->keepDraft($sheet, ['look.card' => 'editorial']);

        $this->expectException(SettingsChangedMeanwhileException::class);
        app(ProfileSheets::class)->publish(sheet: $sheet, seenRevision: 0);
    }

    public function test_a_planned_change_waits_for_its_time(): void
    {
        $sheets = app(ProfileSheets::class);
        $sheets->keepDraft($sheets->find('store'), ['look.card' => 'minimal'], publishAt: now()->addHour());

        $this->assertSame(0, $sheets->publishDue());
        $this->travel(61)->minutes();
        $this->assertSame(1, $sheets->publishDue());
        $this->assertSame('minimal', app(ProfileSettings::class)->get('look.card'));
    }
}
