<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\ThemeVersion;
use App\Services\PlatformAdmin\Management\PlatformThemePublications;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * What makes a draft of a market's theme what its customers see, what keeps it, and what brings an earlier version back (F-048): through the theme
 * manager of the web editor, and never over a draft or a published version somebody else changed meanwhile.
 */
class ThemePublicationsFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
    }

    public function test_what_a_publish_would_change_is_read_before_it_is_asked_for(): void
    {
        $answer = $this->read(token: $this->token, path: 'theme-publication')->assertOk()->json('data');

        $this->assertSame([$this->draft->id, $this->stamp()], [$answer['draft']['id'], $answer['draft']['stamp']]);
        $this->assertSame([$this->publishedVersion(), $this->publishedVersion(), []], [$answer['live']['web']['id'], $answer['live']['app']['id'], $answer['blocking']]);
    }

    public function test_a_published_draft_is_what_the_website_and_the_apps_serve(): void
    {
        $earlier = $this->publishedVersion();

        $this->publish()->assertOk()->assertJsonPath('data.live.web.id', $this->draft->id)->assertJsonPath('data.live.app.id', $this->draft->id);

        $this->assertSame([$this->draft->id, $this->draft->id], $this->served());
        $this->assertSame(ThemeVersion::STATUS_ARCHIVED, ThemeVersion::query()->findOrFail($earlier)->status);
        $line = json_decode((string) DB::table('platform_admin_audit_logs')->where('action', 'theme_publication.publish')->value('context'), true);
        // MySQL keeps the keys of a JSON column in an order of its own.
        ksort($line['before']);
        ksort($line['after']);
        $this->assertSame([['app' => $earlier, 'web' => $earlier], ['app' => $this->draft->id, 'web' => $this->draft->id]], [$line['before'], $line['after']]);
    }

    public function test_a_publish_sent_twice_publishes_once(): void
    {
        $sent = $this->publicationOfTheDraft();
        $this->publish(body: $sent)->assertOk();
        $publishedAt = DB::table('theme_versions')->where('id', $this->draft->id)->value('published_at');
        $this->travel(5)->minutes();

        $this->publish(body: $sent)->assertOk()->assertJsonPath('data.live.web.id', $this->draft->id);

        $this->assertSame($publishedAt, DB::table('theme_versions')->where('id', $this->draft->id)->value('published_at'));
    }

    public function test_a_draft_that_changed_after_it_was_read_is_not_published(): void
    {
        $sent = $this->publicationOfTheDraft();
        DB::table('theme_blocks')->where('id', $this->slide->id)->update(['settings' => json_encode(['title' => 'Changed on the web'])]);

        $this->publish(body: $sent)->assertStatus(409)->assertJsonPath('errors.0.code', 'theme_draft_changed');

        $this->assertNotContains($this->draft->id, $this->served());
    }

    public function test_a_version_somebody_published_meanwhile_is_not_written_over(): void
    {
        $sent = ['seen' => ['web' => $this->publishedVersion(), 'app' => null]] + $this->publicationOfTheDraft();

        $this->publish(body: $sent)->assertStatus(409)->assertJsonPath('errors.0.code', 'theme_version_changed')->assertJsonPath('errors.0.current.live.app', $this->publishedVersion());

        $this->assertNotContains($this->draft->id, $this->served());
    }

    public function test_a_publish_that_does_not_say_what_was_seen_is_refused(): void
    {
        $this->publish(body: ['draft_id' => $this->draft->id, 'stamp' => $this->stamp()])->assertStatus(422)->assertJsonPath('errors.0.field', 'seen.web');
    }

    public function test_a_draft_that_does_not_pass_the_last_check_of_the_web_editor_is_not_published(): void
    {
        DB::table('theme_sections')->where('id', $this->hero->id)->update(['type' => 'a_part_nobody_has']);
        $blocking = $this->read(token: $this->token, path: 'theme-publication')->assertOk()->json('data.blocking');
        $this->assertNotSame([], $blocking);

        $this->publish()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformThemePublications::NOT_READY)->assertJsonPath('errors.0.blocking', count($blocking));

        $this->assertNotContains($this->draft->id, $this->served());
    }

    public function test_an_employee_who_may_not_publish_a_theme_in_the_panel_may_not_publish_it_here(): void
    {
        DB::table('admin_roles')->insert(['id' => 41, 'name' => 'Editor', 'module_access' => json_encode(['themes_and_addons', ThemePermissionService::EDIT]), 'status' => 1]);
        $editor = $this->operator(adminOverrides: ['admin_role_id' => 41])['token'];

        $this->publish(token: $editor)->assertForbidden()->assertJsonPath('errors.0.code', 'panel_permission_missing');
        $this->assertNotContains($this->draft->id, $this->served());
        $this->keep(token: $editor)->assertOk();
    }

    public function test_the_theme_other_markets_are_served_as_well_is_published_only_by_an_operator_who_sees_them_all(): void
    {
        $shared = $this->giveTheme(name: 'Saudi look', country: 'SA', active: true);
        $live = $this->givePublishedVersion(theme: $shared, revision: 1, spacerHeight: 10);
        $draft = app(ThemeManager::class)->createDraftFrom(source: $live);
        [$some, $everywhere] = [$this->operator(countries: ['SA', self::MANAGED_MARKET])['token'], $this->operator(countries: null)['token']];
        $publish = fn (string $token): TestResponse => $this->send(token: $token, path: 'theme-publication', body: ['draft_id' => $draft->id, 'stamp' => app(ThemeDraftHistory::class)->stampOf(version: $draft), 'seen' => ['web' => $live->id, 'app' => $live->id]], market: 'SA');

        $read = $this->read(token: $some, path: 'theme-publication', query: ['market' => 'SA'])->assertOk()->json('data');
        $this->assertContains('AE', $read['markets'], 'a market without a theme of its own is served the default one');
        $this->assertNotContains(self::MANAGED_MARKET, $read['markets'], 'and one that has its own is not');
        $this->assertFalse($read['may_publish']);

        $publish($some)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformThemePublications::SEEN_ELSEWHERE);
        $this->assertSame(ThemeVersion::STATUS_PUBLISHED, $live->refresh()->status);
        $publish($everywhere)->assertOk()->assertJsonPath('data.live.web.id', $draft->id)->assertJsonPath('data.may_publish', true);
    }

    public function test_the_default_markets_theme_that_is_not_in_use_yet_is_for_every_market_that_is_served_none(): void
    {
        $waiting = $this->giveTheme(name: 'Saudi look', country: 'SA', active: false);
        $live = $this->givePublishedVersion(theme: $waiting, revision: 1, spacerHeight: 10);
        $draft = app(ThemeManager::class)->createDraftFrom(source: $live);
        $ofOne = $this->operator(countries: ['SA'])['token'];

        $read = $this->read(token: $ofOne, path: 'theme-publication', query: ['market' => 'SA'])->assertOk()->assertJsonPath('data.may_publish', false)->json('data');
        $this->assertSame([true, true, false], [in_array('SA', $read['markets'], true), in_array('AE', $read['markets'], true), in_array(self::MANAGED_MARKET, $read['markets'], true)]);
        $this->send(token: $ofOne, path: 'theme-publication', body: [
            'draft_id' => $draft->id, 'stamp' => app(ThemeDraftHistory::class)->stampOf(version: $draft), 'seen' => ['web' => $live->id, 'app' => $live->id],
        ], market: 'SA')->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformThemePublications::SEEN_ELSEWHERE);
        $this->assertSame(ThemeVersion::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_a_kept_draft_stays_as_it_was_and_work_goes_on_in_a_copy(): void
    {
        $asItWas = $this->stamp();

        $goesOn = $this->keep()->assertOk()->json('data.draft_id');

        $this->assertNotSame($this->draft->id, $goesOn);
        $this->assertSame(['Before the feast', $asItWas], [$this->draft->refresh()->label, $this->stamp()]);
        $this->assertSame($goesOn, $this->read(token: $this->token, path: 'theme-draft')->json('data.draft_id'));
    }

    public function test_a_draft_kept_twice_is_one_version(): void
    {
        $sent = ['draft_id' => $this->draft->id, 'stamp' => $this->stamp(), 'name' => 'Before the feast'];
        $first = $this->send(token: $this->token, path: 'theme-versions', body: $sent)->assertOk()->json('data.draft_id');
        $count = ThemeVersion::query()->count();

        $this->assertSame($first, $this->send(token: $this->token, path: 'theme-versions', body: $sent)->assertOk()->json('data.draft_id'));
        $this->assertSame($count, ThemeVersion::query()->count());
    }

    public function test_an_earlier_version_comes_back_as_a_draft_customers_do_not_see_yet(): void
    {
        $earlier = $this->publishedVersion();
        $this->publish()->assertOk();
        $live = $this->served();

        $restored = $this->restore(version: $earlier, draft: null)->assertOk()->json('data.draft_id');

        $this->assertNotContains($restored, [$earlier, $this->draft->id]);
        $this->assertSame($live, $this->served(), 'customers see it once it is published');
        $this->assertSame($restored, $this->restore(version: $earlier, draft: null)->assertOk()->json('data.draft_id'), 'a repeat brings it back once');
    }

    public function test_a_draft_somebody_started_meanwhile_is_not_put_aside_by_a_restore(): void
    {
        $this->restore(version: $this->publishedVersion(), draft: null)->assertStatus(409)->assertJsonPath('errors.0.code', 'theme_draft_in_use_changed')->assertJsonPath('errors.0.current.draft_id', $this->draft->id);
        $this->send(token: $this->token, path: "theme-versions/{$this->publishedVersion()}/restoration")->assertStatus(422)->assertJsonPath('errors.0.field', 'draft_id');
        $this->restore(version: $this->draft->id, draft: $this->draft->id)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformThemePublications::IS_THE_DRAFT);
    }

    public function test_a_version_of_another_markets_theme_is_not_found(): void
    {
        $other = $this->giveTheme(name: 'Saudi look', country: 'SA', active: true);
        $version = $this->givePublishedVersion(theme: $other, revision: 1, spacerHeight: 10);

        $this->restore(version: $version->id, draft: $this->draft->id)->assertNotFound()->assertJsonPath('errors.0.code', 'theme_version_not_found');
    }

    /** @param array<string, mixed>|null $body */
    private function publish(?array $body = null, ?string $token = null): TestResponse
    {
        return $this->send(token: $token ?? $this->token, path: 'theme-publication', body: $body ?? $this->publicationOfTheDraft());
    }

    private function keep(?string $token = null): TestResponse
    {
        return $this->send(token: $token ?? $this->token, path: 'theme-versions', body: ['draft_id' => $this->draft->id, 'stamp' => $this->stamp(), 'name' => 'Before the feast']);
    }

    private function restore(int $version, ?int $draft): TestResponse
    {
        return $this->postJson(self::PREFIX . "/theme-versions/{$version}/restoration?market=" . self::MANAGED_MARKET, ['draft_id' => $draft], $this->bearer($this->token));
    }

    /** @return list<int|null> */
    private function served(): array
    {
        return array_map(fn (string $channel): ?int => app(StorefrontThemeResolver::class)->versionLiveFor(channel: $channel, theme: $this->theme->refresh())?->id, ThemeVersion::CHANNELS);
    }
}
