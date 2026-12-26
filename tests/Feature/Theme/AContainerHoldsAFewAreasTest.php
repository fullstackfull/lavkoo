<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\ComponentCapabilityRegistry;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Components\ContainerAreas;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ViewerContext;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** Two to four areas beside each other, a few simple things in each, one level and never a second: drawn, arranged, copied, hidden, and sent to an app that has no container. */
class AContainerHoldsAFewAreasTest extends TestCase
{
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private ThemeVersion $draft;

    private ThemeSection $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $theme = $this->giveTheme(name: 'Signature', country: null, active: true);
        $this->draft = app(ThemeManager::class)->createDraftFrom($this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 40));
        $this->container = $this->builder()->addSection($this->draft, 'home', 'container', ['title' => 'Two ways to begin']);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_each_area_is_drawn_with_what_stands_in_it_and_its_own_colour_and_width(): void
    {
        $this->fillTwoAreas();

        $page = $this->drawn();

        $this->assertStringContainsString('--lk-shares:minmax(0,2fr) minmax(0,1fr)', $page);
        [$first, $second] = array_slice(explode('<div class="lk-area ', $page), 1);
        $this->assertStringContainsString('--lk-panel:#053522;--lk-ink:#FFFFFF', $first);
        $this->assertStringContainsString('--lk-inside:24px', $first);
        $this->assertMatchesRegularExpression('/<h3>Skin care<\/h3>.+<ul class="lk-area__list">.+Morning.+Evening.+<\/ul>.+<div class="lk-buttons">.+Begin.+Ask us/s', $first);
        $this->assertSame([1, 1], [substr_count($first, '<ul'), substr_count($first, 'class="lk-buttons"')], 'lines that follow one another are one list, buttons one row');
        $this->assertStringContainsString('/storage/one.webp', $second);
        $this->assertStringNotContainsString('--lk-panel', $second);
        $this->assertStringNotContainsString('Skin care', $second);
    }

    public function test_a_script_in_a_piece_stays_words(): void
    {
        $this->place('area');
        $this->place('text', ['title' => '<script>alert(1)</script>', 'content' => '<img src=x onerror=alert(1)>']);
        $this->place('button', ['title' => 'Go', 'link' => 'javascript:alert(1)']);

        $page = $this->drawn();

        $this->assertStringNotContainsString('<script>', $page);
        $this->assertStringNotContainsString('<img src=x', $page);
        $this->assertStringNotContainsString('javascript:', $page);
    }

    public function test_a_container_with_nothing_in_its_areas_opens_no_empty_band(): void
    {
        $this->place('area', ['background' => '#053522']);
        $this->place('area');
        $this->place('text');

        $this->assertSame([], app(SectionReadiness::class)->cardsOf('container', $this->shown()));
        $this->assertSame(SectionReadiness::NEEDS_CHOICE, app(SectionReadiness::class)->verdict('container', $this->settings(), $this->shown())['state']);

        $this->place('text', ['title' => 'Now there is something']);
        $this->assertSame(SectionReadiness::READY, app(SectionReadiness::class)->verdict('container', $this->settings(), $this->shown())['state']);
        $this->assertSame(1, substr_count($this->drawn(), '<div class="lk-area '), 'an area nobody filled leaves no hole');
        $this->assertSame([], array_filter(app(PublishValidator::class)->inspect($this->draft)['blocking'], fn (array $finding): bool => ($finding['section_id'] ?? null) === $this->container->id));
    }

    public function test_a_hidden_area_takes_what_stands_in_it_along(): void
    {
        [$first] = $this->fillTwoAreas();

        $this->builder()->setBlockVisibility($first, false);

        $this->assertSame(['area', 'picture'], array_column($this->shown(), 'type'));
        $this->assertSame(['column'], array_column($this->sentToTheApp()['blocks'], 'type'));
        $this->assertStringNotContainsString('Skin care', $this->drawn());
    }

    public function test_a_piece_is_put_into_the_area_that_was_asked_for(): void
    {
        [$first] = $this->fillTwoAreas();
        $behind = $this->container->blocks()->where('sort_order', $first->sort_order + 1)->first();

        $added = $this->builder()->addBlock(section: $this->container, type: 'text', settings: ['title' => 'Between'], after: $behind);

        $this->assertSame(['area', 'text', 'text', 'usp', 'usp', 'button', 'button', 'area', 'picture'], $this->order());
        $this->assertSame($behind->sort_order + 1, $added->sort_order);
        $this->assertSame(range(1, 9), $this->container->blocks()->orderBy('sort_order')->pluck('sort_order')->all());
    }

    public function test_an_area_is_copied_with_everything_in_it(): void
    {
        [$first] = $this->fillTwoAreas();

        $this->builder()->duplicateBlock($first);

        $this->assertSame(['area', 'text', 'usp', 'usp', 'button', 'button', 'area', 'text', 'usp', 'usp', 'button', 'button', 'area', 'picture'], $this->order());
        $this->assertSame(2, substr_count($this->drawn(), '<h3>Skin care</h3>'));
    }

    public function test_there_are_four_areas_at_most_and_none_inside_another(): void
    {
        foreach (range(1, 4) as $number) {
            $this->assertNotNull($this->place('area'));
            $this->place('text', ['title' => "Area {$number}"]);
        }

        $this->assertNull($this->place('area'));
        $this->assertNull($this->builder()->duplicateBlock($this->container->blocks()->where('type', 'area')->first()));
        $this->assertNull($this->place('container'));
        $this->assertNull($this->place('slide'), 'only the simple kinds');

        $imported = [...$this->shown(), ['type' => 'area', 'settings' => []], ['type' => 'text', 'settings' => ['title' => 'A fifth', 'content' => '']]];
        $this->assertCount(4, ContainerAreas::of($imported));
        $this->assertSame('A fifth', ContainerAreas::of($imported)[3]['blocks'][1]['settings']['title']);
    }

    public function test_an_app_without_a_container_is_sent_each_area_as_a_card_it_draws_today(): void
    {
        $this->fillTwoAreas();

        $sent = $this->sentToTheApp();

        $this->assertSame(['content_columns', 1], [$sent['type'], $sent['settings']['columns']]);
        $this->assertSame('Two ways to begin', $sent['settings']['title']);
        [$first, $second] = array_column($sent['blocks'], 'settings');
        $this->assertSame(['Skin care', "Three steps\n• Morning: Wash\n• Evening", 'Begin', '#053522'], [$first['title'], $first['body'], $first['button_text'], $first['background']]);
        $this->assertStringEndsWith('/products', $first['link']);
        $this->assertStringEndsWith('/storage/one.webp', $second['image']);
    }

    public function test_an_app_that_draws_containers_itself_is_sent_one(): void
    {
        $this->fillTwoAreas();

        foreach ([['container', 'content_columns'], ['container']] as $drawn) {
            $sent = $this->sentToTheApp(new ViewerContext(platform: ViewerContext::PLATFORM_APP, supportedComponents: $drawn, uiEngineVersion: 3));

            $this->assertSame('container', $sent['type']);
            $this->assertSame($this->order(), array_column($sent['blocks'], 'type'));
            $this->assertEquals([2, '#053522', 24], array_values(array_intersect_key($sent['blocks'][0]['settings'], array_flip(['share', 'background', 'padding']))));
        }
    }

    public function test_what_the_app_reads_of_the_library_names_the_container_and_all_it_can_be_set_to(): void
    {
        $published = ComponentLibrary::forTheApp();

        $this->assertSame(['version' => 1, 'engine' => 2], array_intersect_key($published['sections']['container'], array_flip(['version', 'engine', 'as'])));
        $this->assertSame(['share', 'background', 'padding', 'alignment', 'vertical'], array_keys($published['blocks']['area']));
        $this->assertSame([], array_filter([...app(SectionRegistry::class)->editableSchemaFor(type: 'container'), ...ComponentLibrary::blocks()['area']['schema']], static fn (array $field): bool => isset($field['website_only'])));
        $this->assertArrayNotHasKey('website_only', ComponentLibrary::blocks()['area']);
    }

    public function test_an_app_too_old_for_columns_is_told_it_was_left_out(): void
    {
        $this->fillTwoAreas();
        $old = new ViewerContext(platform: ViewerContext::PLATFORM_APP, supportedComponents: ['spacer'], uiEngineVersion: 1);

        $payload = app(ThemeDelivery::class)->previewPayload($this->draft, 'home', $old);

        $this->assertArrayHasKey('container', $payload['compatibility']['withheld']);
        $this->assertTrue(app(ComponentCapabilityRegistry::class)->isAppSafe('container'));
    }

    /** @return array{0: ThemeBlock, 1: ThemeBlock} */
    private function fillTwoAreas(): array
    {
        $first = $this->place('area', ['share' => 2, 'background' => '#053522', 'padding' => 24]);
        $this->place('text', ['title' => 'Skin care', 'content' => 'Three steps']);
        $this->place('usp', ['title' => 'Morning', 'subtitle' => 'Wash']);
        $this->place('usp', ['title' => 'Evening']);
        $this->place('button', ['title' => 'Begin', 'link' => '/products']);
        $this->place('button', ['title' => 'Ask us', 'link' => '/contacts', 'style' => 'outline']);
        $second = $this->place('area');
        $this->place('picture', ['image' => '/storage/one.webp', 'title' => 'On the shelf']);

        return [$first, $second];
    }

    private function place(string $type, array $settings = []): ?ThemeBlock
    {
        return $this->builder()->addBlock(section: $this->container, type: $type, settings: $settings);
    }

    private function builder(): ThemeBuilderService
    {
        return app(ThemeBuilderService::class);
    }

    private function settings(): array
    {
        return app(SectionRegistry::class)->normalizeSettings('container', $this->container->settings);
    }

    /** @return list<string> */
    private function order(): array
    {
        return $this->container->blocks()->orderBy('sort_order')->pluck('type')->all();
    }

    /** @return array<int, array{id: int, type: string, settings: array<string, mixed>}> as the website reads them */
    private function shown(): array
    {
        $section = collect((fn (int $versionId): ?array => $this->buildSections($versionId, page: 'home'))->call(app(StorefrontThemeRenderer::class), $this->draft->id))->firstWhere('type', 'container');

        return $section['blocks'];
    }

    private function drawn(): string
    {
        return view('theme-sections.types.container', ['s' => $this->settings(), 'rawBlocks' => $this->shown(), 'loop' => (object) ['index' => 0]])->render();
    }

    private function sentToTheApp(?ViewerContext $viewer = null): array
    {
        $viewer ??= new ViewerContext(platform: ViewerContext::PLATFORM_APP, device: ViewerContext::DEVICE_MOBILE, supportedComponents: ['content_columns', 'spacer'], uiEngineVersion: 2);

        return collect(app(ThemeDelivery::class)->previewPayload($this->draft, 'home', $viewer)['sections'])->last();
    }
}
