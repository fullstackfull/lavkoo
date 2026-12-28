<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Commerce\CampaignResolver;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemePreviewToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The playground asks a previewed page for one component by itself, in its arrangements and states. What is asked for is held to the component's own rules. */
class EachComponentIsLookedAtAloneTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
        Schema::hasTable('product_collections') || Schema::create('product_collections', static function (Blueprint $table): void {
            $table->id();
        });
        DB::table('categories')->insert(['id' => 11, 'name' => 'Skin', 'position' => 0, 'parent_id' => 0]);
        $this->insertStaffProduct(id: 21, country: 'SA', extra: ['category_id' => 11]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_collections');
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_every_component_has_a_sample_its_own_rules_leave_as_it_is(): void
    {
        $registry = app(SectionRegistry::class);

        foreach (array_keys($registry->types()) as $type) {
            foreach ([[], ['state' => 'long'], ['state' => 'empty']] as $state) {
                [$section] = $this->asked(type: $type, query: $state);
                $this->assertSame($type, $section['type']);
                $this->assertEquals($section['settings'], $registry->normalizeSettings($type, $section['settings']), $type);
                foreach ($section['blocks'] as $card) {
                    $this->assertContains($card['type'], $registry->blockTypesFor($type));
                    $this->assertEquals($card['settings'], $registry->normalizeBlockSettings($card['type'], $card['settings']), $type);
                }
            }
        }
        $this->assertSame(0, ThemeSection::query()->count());
    }

    public function test_a_select_is_drawn_once_for_each_of_its_choices(): void
    {
        $choices = app(SectionRegistry::class)->schemaFor('category_grid')['style']['options'];

        $this->assertSame($choices, array_column(array_column($this->asked(type: 'category_grid', query: ['every' => 'style']), 'settings'), 'style'));
        $this->assertCount(1, $this->asked(type: 'category_grid', query: ['every' => 'title']));
        $this->assertCount(1, $this->asked(type: 'category_grid', query: ['every' => ['style']]));
    }

    public function test_what_is_tried_is_held_to_the_rules_of_a_stored_value(): void
    {
        [$first, $second] = $this->asked(type: 'hero_banner', query: ['trials' => json_encode([
            ['settings' => ['height' => 99999, 'hero_style' => 'neon', 'own_script' => 'alert(1)']],
            ['cards' => ['slide' => ['link' => 'javascript:alert(1)', 'overlay' => -50]]],
        ])]);

        $this->assertSame(app(SectionRegistry::class)->schemaFor('hero_banner')['height']['max'], (int) $first['settings']['height']);
        $this->assertSame('theme', $first['settings']['hero_style']);
        $this->assertArrayNotHasKey('own_script', $first['settings']);
        $this->assertStringNotContainsString('javascript:', (string) $second['blocks'][0]['settings']['link']);
        $this->assertSame(0, (int) $second['blocks'][0]['settings']['overlay']);
        $this->assertSame([-1, -2], [$first['id'], $second['id']]);
    }

    public function test_a_page_draws_a_bounded_number_of_trials_and_nothing_it_cannot_read(): void
    {
        $this->assertCount(120, $this->asked(type: 'spacer', query: ['trials' => json_encode(array_fill(0, 400, ['settings' => []]))]));
        $this->assertCount(1, $this->asked(type: 'spacer', query: ['trials' => '{broken']));
        $this->assertNull(app(ComponentSamples::class)->requested(request: Request::create('/', 'GET', ['component' => 'nothing']), page: 'home'));
    }

    public function test_a_component_that_stands_in_the_footer_too_is_looked_at_there_when_that_is_asked_for(): void
    {
        $samples = app(ComponentSamples::class);
        $asked = static fn (string $type, string $place, string $page): array => array_column($samples->requested(
            request: Request::create('/', 'GET', ['component' => $type, ComponentSamples::PLACE => $place]), page: $page,
        ) ?? [], 'type');

        $this->assertSame(['newsletter'], $asked('newsletter', 'footer', 'footer'));
        $this->assertSame(['spacer'], $asked('newsletter', 'footer', 'home'));
        $this->assertSame(['newsletter'], $asked('newsletter', 'nowhere', 'home'));
        $this->assertSame(['faq'], $asked('faq', 'footer', 'home'));
    }

    public function test_a_campaign_that_runs_today_stands_on_the_page_and_not_beside_the_component_looked_at_alone(): void
    {
        $banner = ['type' => 'faq', 'settings' => [], 'blocks' => [], 'position' => 'before'];
        $overrides = [['campaign_id' => 5, 'section' => $banner]];
        $campaigns = $this->mock(CampaignResolver::class);
        $campaigns->shouldReceive('overridesFor')->once()->andReturn($overrides);
        $campaigns->shouldReceive('splice')->once()->andReturnUsing(static fn (array $sections, array $overrides, callable $make): array => [$make($banner, 5), ...$sections]);
        $version = ThemeVersion::query()->create(['theme_id' => $this->giveTheme(name: 'Test theme', active: true)->id, 'status' => 'draft']);
        ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'newsletter', 'sort_order' => 0, 'settings' => []]);
        $drawn = function (array $query) use ($version): array {
            $this->app->instance('request', Request::create('/', 'GET', $query + [StorefrontThemeRenderer::PREVIEW_TOKEN_KEY => app(ThemePreviewToken::class)->mint(version: $version)]));
            Facade::clearResolvedInstance('request');

            return array_column(app(StorefrontThemeRenderer::class)->sectionsFor('home') ?? [], 'type');
        };

        $this->assertSame(['faq', 'newsletter'], $drawn([]));
        $this->assertSame(['usp_strip'], $drawn(['component' => 'usp_strip']));
    }

    /** @return array<int, array<string, mixed>> */
    private function asked(string $type, array $query = []): array
    {
        return app(ComponentSamples::class)->requested(
            request: Request::create('/', 'GET', ['component' => $type] + $query),
            page: app(SectionRegistry::class)->types()[$type]['pages'][0],
        );
    }
}
