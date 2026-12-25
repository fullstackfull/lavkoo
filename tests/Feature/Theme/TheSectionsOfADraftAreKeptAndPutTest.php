<?php

namespace Tests\Feature\Theme;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MeetOtherEditorsOfAThemeDraft;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\ExperiencePage;
use App\Models\ThemeBlock;
use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Theme Studio, the sections somebody copies or keeps by name, and two windows on one draft. The employee works with the themes of Saudi Arabia and the
 * Emirates and holds the orders of Kuwait.
 */
class TheSectionsOfADraftAreKeptAndPutTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const EMPLOYEE = 90;

    private const THEMES = 91;

    private const ORDERS = 4;

    private Migration $table;

    /** @var array<string, ThemeVersion> */
    private array $published = [];

    /** @var array<string, ThemeVersion> */
    private array $drafts = [];

    private ThemeSection $hero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
        $this->table = require database_path('migrations/2027_03_23_100000_create_theme_saved_parts_table.php');
        $this->table->up();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->forgetWhatTheThemeResolverLearnt();

        foreach (['SA' => null, 'AE' => 'AE', 'KW' => 'KW'] as $storefront => $country) {
            $theme = $this->giveTheme(name: "Theme of {$storefront}", country: $country, active: true);
            $this->published[$storefront] = $this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 40);
            $this->drafts[$storefront] = app(ThemeManager::class)->createDraftFrom($this->published[$storefront]);
        }
        $this->hero = ThemeSection::query()->create(['theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'hero_banner', 'sort_order' => 2, 'settings' => ['height' => 420]]);
        ThemeBlock::query()->create(['theme_section_id' => $this->hero->id, 'type' => 'slide', 'sort_order' => 1, 'is_visible' => true, 'settings' => ['title' => 'Ivory', 'banner_id' => 7]]);

        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['themes_and_addons', ThemePermissionService::PUBLISH, 'orders']);
        $this->insertStaffRole(id: self::THEMES, modules: ['themes_and_addons', ThemePermissionService::PUBLISH]);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::THEMES);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'AE', roleId: self::THEMES);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::ORDERS);
        $this->switchCountryRolesOn();
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('theme_saved_parts');
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_playground_opens_for_a_version_within_reach_and_changes_nothing(): void
    {
        $sections = ThemeSection::query()->count();

        // The panel's chrome is not what is asked about, and a console process does not prepare it.
        View::composer('admin-views.theme.components', static function (ViewContract $view) use (&$handed): void {
            $handed = $view->getData();
            throw new RuntimeException('drawn');
        });
        $this->get(route('admin.theme.builder.components', ['version' => $this->drafts['AE']->id]));
        $this->assertSame($this->drafts['AE']->id, $handed['version']->id);
        $this->assertSame(array_keys(app(SectionRegistry::class)->types()), array_keys($handed['components']));

        $this->get(route('admin.theme.builder.components', ['version' => $this->drafts['KW']->id]))->assertNotFound();
        $this->get(route('admin.theme.builder.components'))->assertNotFound();

        $this->assertSame($sections, ThemeSection::query()->count());
    }

    public function test_a_page_added_inside_the_editor_belongs_to_the_theme_being_edited_and_to_no_other(): void
    {
        $this->from(route('admin.theme.index'))
            ->post(route('admin.app-builder.pages.store'), ['title' => 'Weekend', 'slug' => 'weekend', 'channel' => 'web', 'shared' => 1, 'version_id' => $this->drafts['AE']->id])
            ->assertRedirect(route('admin.theme.builder.index', ['page' => 'weekend', 'version' => $this->drafts['AE']->id, 'channel' => 'web']));

        $this->assertSame([$this->drafts['AE']->theme_id], ExperiencePage::query()->where('slug', 'weekend')->pluck('theme_id')->all());
    }

    public function test_a_page_is_not_added_to_the_theme_of_a_market_out_of_reach(): void
    {
        $this->from(route('admin.theme.index'))
            ->post(route('admin.app-builder.pages.store'), ['title' => 'Weekend', 'slug' => 'weekend', 'version_id' => $this->drafts['KW']->id]);

        $this->assertSame(0, ExperiencePage::query()->where('slug', 'weekend')->count());
    }

    public function test_a_kept_section_is_put_on_another_page_and_market_as_a_copy_of_its_own(): void
    {
        $part = $this->keep(name: 'Autumn <b>hero</b>')->assertOk()->assertJsonPath('parts.0.name', 'Autumn hero')->assertJsonPath('parts.0.types', ['hero_banner'])->json('parts.0.id');

        $placed = $this->putOn('AE', ['part_id' => $part])->assertOk()->json('placed');
        $copy = ThemeSection::query()->with('blocks')->findOrFail($placed[0]);

        $this->assertSame([$this->drafts['AE']->id, 420, 'Ivory'], [$copy->theme_version_id, $copy->settings['height'], $copy->blocks[0]->settings['title']]);
        $this->assertNull($copy->blocks[0]->settings['banner_id'] ?? null, 'a banner row of one market was carried into another');
        $this->assertNotSame($this->hero->fresh()->uuid, $copy->uuid);
        $this->assertSame(1, $this->published['AE']->fresh()->sections()->count(), 'the published version changed');
    }

    public function test_a_section_pasted_in_its_own_market_keeps_its_banner_and_stands_after_the_one_it_was_put_behind(): void
    {
        $first = $this->homeOf('SA')[0];
        $placed = $this->putOn('SA', ['taken' => $this->taken(), 'after' => $first])->assertOk()->json('placed');

        $this->assertSame([$first, $placed[0], $this->hero->id], $this->homeOf('SA'));
        $this->assertSame(7, (int) ThemeSection::query()->findOrFail($placed[0])->blocks()->firstOrFail()->settings['banner_id']);
    }

    public function test_a_page_layout_replaces_what_was_there_and_one_step_back_returns_it(): void
    {
        $before = $this->homeOf('AE');
        $this->putOn('AE', ['taken' => $this->taken(), 'replace' => 1])->assertOk();
        $this->assertSame(['hero_banner'], ThemeSection::query()->whereIn('id', $this->homeOf('AE'))->pluck('type')->all());

        $this->postJson('/admin/theme/studio/undo', ['version_id' => $this->drafts['AE']->id])->assertOk();

        $this->assertCount(count($before), $this->homeOf('AE'));
        $this->assertSame(['spacer'], ThemeSection::query()->whereIn('id', $this->homeOf('AE'))->pluck('type')->all());
    }

    public function test_what_was_never_written_by_the_builder_is_not_put(): void
    {
        $before = ThemeSection::query()->count();
        $this->putOn('SA', ['taken' => ['market' => 'SA', 'sections' => [['type' => '../evil', 'settings' => ['x' => '<script>']], 'text']]])->assertUnprocessable();
        $this->putOn('SA', ['taken' => 'nothing'])->assertUnprocessable();
        $this->assertSame($before, ThemeSection::query()->count());

        $taken = $this->taken();
        $taken['sections'][0]['settings'] += ['invented' => '<script>alert(1)</script>'];
        $placed = $this->putOn('SA', ['taken' => $taken])->assertOk()->json('placed');
        $this->assertStringNotContainsString('script', (string) json_encode(ThemeSection::query()->findOrFail($placed[0])->settings));
    }

    public function test_a_published_version_takes_nothing_and_another_countrys_draft_does_not_exist(): void
    {
        $this->postJson('/admin/theme/studio/parts/put', ['version_id' => $this->published['SA']->id, 'page' => 'home', 'taken' => $this->taken()])->assertStatus(422);
        $this->assertSame(1, $this->published['SA']->fresh()->sections()->count());

        $this->putOn('KW', ['taken' => $this->taken()])->assertNotFound();
        $this->getJson('/admin/theme/studio/parts?version_id=' . $this->drafts['KW']->id)->assertNotFound();
    }

    public function test_a_section_kept_in_a_market_out_of_reach_is_neither_listed_nor_used_nor_removed(): void
    {
        $part = ThemeSavedPart::query()->create(['kind' => 'section', 'name' => 'Kuwait', 'page' => 'home', 'storefront_country' => 'KW', 'sections' => [['type' => 'spacer', 'settings' => []]]]);

        $this->getJson('/admin/theme/studio/parts?version_id=' . $this->drafts['SA']->id)->assertOk()->assertJsonPath('parts', []);
        $this->putOn('SA', ['part_id' => $part->id])->assertUnprocessable();
        $this->postJson('/admin/theme/studio/parts/forget', ['version_id' => $this->drafts['SA']->id, 'part_id' => $part->id])->assertUnprocessable();
        $this->assertModelExists($part);
    }

    public function test_a_change_to_a_draft_somebody_else_changed_is_not_written_until_its_author_says_so(): void
    {
        $opened = $this->stamp();
        $this->change(height: 300, stamp: $opened)->assertOk();
        $this->assertNotSame($opened, $this->stamp());

        $conflict = $this->change(height: 500, stamp: $opened)->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame(300, $this->hero->fresh()->settings['height']);
        $this->assertSame($this->stamp(), $conflict->headers->get(MeetOtherEditorsOfAThemeDraft::STAMP), 'the editor is not told what it would be writing over');

        $this->change(height: 500, stamp: (string) $conflict->headers->get(MeetOtherEditorsOfAThemeDraft::STAMP))->assertOk();
        $this->assertSame(500, $this->hero->fresh()->settings['height']);
    }

    public function test_an_answer_carries_the_stamp_the_next_change_needs_and_a_request_without_one_is_written_as_before(): void
    {
        $next = (string) $this->change(height: 300, stamp: $this->stamp())->assertOk()->headers->get(MeetOtherEditorsOfAThemeDraft::STAMP);
        $this->change(height: 310, stamp: $next)->assertOk();
        $this->change(height: 320)->assertOk();

        $this->assertSame(320, $this->hero->fresh()->settings['height']);
    }

    public function test_a_table_that_holds_saved_sections_is_not_dropped(): void
    {
        $this->keep(name: 'Hero')->assertOk();

        try {
            $this->table->down();
            $this->fail('the table was dropped with what the team had saved in it');
        } catch (RuntimeException) {
            $this->assertSame(1, ThemeSavedPart::query()->count());
        }

        ThemeSavedPart::query()->delete();
        $this->table->down();
        $this->assertFalse(Schema::hasTable('theme_saved_parts'));
        $this->getJson('/admin/theme/studio/parts?version_id=' . $this->drafts['SA']->id)->assertOk()->assertJsonPath('parts', []);
    }

    private function keep(string $name): TestResponse
    {
        return $this->postJson('/admin/theme/studio/parts/keep', ['version_id' => $this->drafts['SA']->id, 'page' => 'home', 'kind' => 'section', 'name' => $name, 'sections' => [$this->hero->id]]);
    }

    /** @return array{market: string, sections: array<int, array<string, mixed>>} */
    private function taken(): array
    {
        return $this->getJson('/admin/theme/studio/parts/take?' . http_build_query(['version_id' => $this->drafts['SA']->id, 'page' => 'home', 'sections' => [$this->hero->id]]))->assertOk()->json('taken');
    }

    /** @param  array<string, mixed>  $what */
    private function putOn(string $market, array $what): TestResponse
    {
        return $this->postJson('/admin/theme/studio/parts/put', ['storefront' => $market, 'version_id' => $this->drafts[$market]->id, 'page' => 'home'] + $what);
    }

    private function change(int $height, ?string $stamp = null): TestResponse
    {
        return $this->postJson(
            uri: '/admin/theme/builder/section/update',
            data: ['version_id' => $this->drafts['SA']->id, 'section_id' => $this->hero->id, 'settings' => ['height' => $height]],
            headers: $stamp === null ? [] : [MeetOtherEditorsOfAThemeDraft::STAMP => $stamp],
        );
    }

    private function stamp(): string
    {
        return app(ThemeDraftHistory::class)->stampOf($this->drafts['SA']->fresh());
    }

    /** @return list<int> */
    private function homeOf(string $market): array
    {
        return ThemeSection::query()->where('theme_version_id', $this->drafts[$market]->id)->where('page', 'home')->orderBy('sort_order')->pluck('id')->all();
    }
}
