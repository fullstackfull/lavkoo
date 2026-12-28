<?php

namespace Tests\Feature\Theme;

use App\Models\Admin;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreenFrame;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePortabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The pages the shop already has take sections above and below what they do, and what they do can be neither removed nor hidden.
 */
class SectionsStandAroundThePagesTheShopHasTest extends TestCase
{
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private ThemeVersion $draft;

    private ThemeBuilderService $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $this->forgetWhatTheThemeResolverLearnt();
        $theme = $this->giveTheme(name: 'Ivory', active: true);
        $this->draft = app(ThemeManager::class)->createDraftFrom($this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 40));
        $this->builder = app(ThemeBuilderService::class);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_first_section_put_on_a_page_brings_what_stands_for_the_page_itself(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'usp_strip');
        $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'faq');

        $this->assertSame([ShopScreens::THE_PAGE, 'usp_strip', 'faq'], $this->typesOn('shop-products'));
        $this->assertSame([true, false, false], array_column($this->builder->getPageStructure($this->draft, 'shop-products'), 'is_locked'));
    }

    public function test_what_the_page_does_cannot_be_removed_hidden_copied_or_limited_and_can_be_moved(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'usp_strip');
        $core = $this->coreOf('shop-cart');

        $this->assertFalse($this->builder->deleteSection($core));
        $this->assertFalse($this->builder->setSectionVisibility($core, false));
        $this->assertNull($this->builder->duplicateSection($core));
        $this->assertFalse($this->builder->setDeliveryRules($core, ['audience' => ['guest']]));
        $this->assertNull($this->builder->addSection(version: $this->draft, page: 'shop-cart', type: ShopScreens::THE_PAGE));
        $this->assertNull($this->builder->addSection(version: $this->draft, page: 'home', type: ShopScreens::THE_PAGE));

        $strip = ThemeSection::query()->where('page', 'shop-cart')->where('type', 'usp_strip')->sole();
        $this->builder->reorderSections($this->draft, 'shop-cart', [$strip->id, $core->id]);
        $this->assertSame(['usp_strip', ShopScreens::THE_PAGE], $this->typesOn('shop-cart'));
    }

    public function test_a_page_where_somebody_pays_takes_nothing_that_leads_away(): void
    {
        foreach (['hero_banner', 'product_slider', 'custom_html', 'button_group', 'newsletter'] as $type) {
            $this->assertNull($this->builder->addSection(version: $this->draft, page: 'shop-checkout', type: $type), $type);
        }
        $this->assertNull($this->builder->addSection(version: $this->draft, page: 'shop-account', type: 'custom_html'));
        $this->assertNull($this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'footer_columns'));
        $this->assertNotNull($this->builder->addSection(version: $this->draft, page: 'shop-checkout', type: 'usp_strip'));
        $this->assertSame(array_keys(app(SectionRegistry::class)->forPage('shop-checkout')), array_values(array_filter(array_keys(ComponentLibrary::sections()), static fn (string $type): bool => ShopScreens::takes(slug: 'shop-checkout', type: $type))));
    }

    public function test_the_basket_takes_ways_back_into_the_shop_and_a_section_that_waits_for_it_to_be_empty(): void
    {
        foreach (['category_grid', 'interest_tiles', 'banner_strip'] as $type) {
            $this->assertNotNull($this->builder->addSection(version: $this->draft, page: 'shop-cart', type: $type), $type);
            $this->assertNull($this->builder->addSection(version: $this->draft, page: 'shop-checkout', type: $type), $type);
        }

        $registry = app(SectionRegistry::class);
        $this->assertArrayHasKey('only_in_an_empty_basket', $registry->editableSchemaFor(type: 'spacer', page: 'shop-cart'));
        foreach (['home', 'shop-products', 'footer'] as $page) {
            $this->assertArrayNotHasKey('only_in_an_empty_basket', $registry->editableSchemaFor(type: 'spacer', page: $page), $page);
        }
        $this->assertFalse($registry->normalizeSettings('spacer', [])['only_in_an_empty_basket'], 'it is seen always until somebody asks otherwise');

        $always = $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'spacer');
        $waiting = $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'spacer');
        $this->builder->updateSection($waiting, ['only_in_an_empty_basket' => true]);
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();
        $drawn = $this->frameOf(route: 'shop-cart')['below'];
        $this->assertSame(1, substr_count($drawn, ' data-only-in-an-empty-basket '));
        $this->assertMatchesRegularExpression("#data-tb-section=\"{$waiting->id}\"\s+data-only-in-an-empty-basket#", $drawn);
        $this->assertStringContainsString("tbs-{$always->id}", $drawn);
    }

    public function test_a_copied_section_or_a_file_brings_only_what_the_page_takes(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'home', type: 'hero_banner');
        $this->builder->addSection(version: $this->draft, page: 'home', type: 'faq');
        $taken = app(ThemeParts::class)->take($this->draft, 'home');

        $put = app(ThemeParts::class)->put($this->draft, 'shop-checkout', $taken['sections'], $taken['market']);
        $this->assertContains('hero_banner', $put['left_out']);
        $this->assertContains(ShopScreens::THE_PAGE, $this->typesOn('shop-checkout'));
        $this->assertNotContains('hero_banner', $this->typesOn('shop-checkout'));

        app(ThemePortabilityService::class)->place($this->draft, [
            ['type' => 'hero_banner', 'page' => 'shop-checkout'], ['type' => ShopScreens::THE_PAGE, 'page' => 'home'], ['type' => ShopScreens::THE_PAGE, 'page' => 'shop-brand', 'settings' => ['side' => 'end']], ['type' => 'faq', 'page' => 'shop-brand'],
        ]);
        $this->assertNotContains('hero_banner', $this->typesOn('shop-checkout'));
        $this->assertNotContains(ShopScreens::THE_PAGE, $this->typesOn('home'));
        $this->assertSame([ShopScreens::THE_PAGE, 'faq'], $this->typesOn('shop-brand'));

        $this->assertNotContains(ShopScreens::THE_PAGE, array_column(app(ThemeParts::class)->take($this->draft, 'shop-brand')['sections'], 'type'));
    }

    public function test_the_shop_draws_them_above_and_below_and_arranges_the_page_between(): void
    {
        $above = $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'spacer');
        $below = $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'spacer');
        $this->builder->updateSection($above, ['height' => 11]);
        $this->builder->updateSection($below, ['height' => 22]);
        $core = $this->coreOf('shop-products');
        $this->builder->updateSection($core, ['side' => 'end', 'columns' => 3, 'page_heading' => '"><script>']);
        $this->builder->reorderSections($this->draft, 'shop-products', [$above->id, $core->id, $below->id]);
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();

        $frame = $this->frameOf(route: 'products');
        $this->assertStringContainsString("tbs-{$above->id}", $frame['above']);
        $this->assertStringNotContainsString("tbs-{$below->id}", $frame['above']);
        $this->assertStringContainsString("tbs-{$below->id}", $frame['below']);
        $this->assertSame(['side' => 'end', 'columns' => 3, 'page_width' => 'theme', 'page_heading' => 'theme'], $frame['page']);
        $this->assertNull($frame['row'], 'a customer is told which row of the editor the page is');

        $this->assertSame(['above' => '', 'below' => '', 'page' => [], 'row' => null, 'slug' => 'shop-brands'], $this->frameOf(route: 'brands'));
        $this->assertNull($this->frameOf(route: 'home')['slug']);
    }

    public function test_the_basket_knows_whether_a_strip_of_promises_stands_around_it_already(): void
    {
        $frame = app(ShopScreenFrame::class);
        $this->assertFalse($frame->stands(type: 'usp_strip', slug: 'shop-cart'));

        $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'usp_strip');
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();

        $this->assertTrue($frame->stands(type: 'usp_strip', slug: 'shop-cart'));
        $this->assertFalse($frame->stands(type: 'usp_strip', slug: 'shop-checkout'));
        $this->assertStringContainsString("stands(type: 'usp_strip', slug: 'shop-cart')", file_get_contents(resource_path('themes/default/web-views/partials/_order-summary.blade.php')));
    }

    public function test_each_page_of_the_shop_draws_its_own_section_at_every_address_it_has(): void
    {
        $sections = [];
        foreach (ShopScreens::slugs() as $slug) {
            $sections[$slug] = $this->builder->addSection(version: $this->draft, page: $slug, type: 'spacer')->id;
        }
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();

        $drawn = [];
        foreach ((new \ReflectionClassConstant(ShopScreens::class, 'SCREENS'))->getValue() as $slug => $screen) {
            foreach ($screen['routes'] as $route) {
                $frame = $this->frameOf(route: $route);
                $drawn[$route] = [$frame['slug'], array_values(array_filter($sections, static fn (int $id): bool => str_contains($frame['above'] . $frame['below'], "tbs-{$id}\"") || str_contains($frame['above'] . $frame['below'], "tbs-{$id} ")))];
                $expected[$route] = [str_starts_with($slug, ShopScreens::PREFIX) ? $slug : ShopScreens::PREFIX . $slug, [$sections[str_starts_with($slug, ShopScreens::PREFIX) ? $slug : ShopScreens::PREFIX . $slug]]];
            }
        }
        foreach (self::listsOfProducts() as [$query, $slug]) {
            $frame = $this->frameOf(route: 'products', query: $query);
            $this->assertStringContainsString("tbs-{$sections[$slug]}", $frame['above'] . $frame['below'], $slug);
        }

        $this->assertSame($expected, $drawn);
    }

    public function test_the_page_in_the_preview_names_its_row_so_that_a_click_on_it_opens_its_settings(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'spacer');
        $this->actingAs((new Admin)->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');
        session([StorefrontThemeRenderer::PREVIEW_SESSION_KEY => $this->draft->id]);
        app(StorefrontThemeRenderer::class)->flush();

        $this->assertSame($this->coreOf('shop-products')->id, $this->frameOf(route: 'products')['row']);
    }

    public function test_an_app_that_can_is_sent_the_same_sections_around_the_same_page_and_told_which_screens_have_any(): void
    {
        $above = $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'usp_strip');
        $below = $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'spacer');
        $this->builder->addSection(version: $this->draft, page: 'shop-brands', type: 'faq');
        $this->builder->reorderSections($this->draft, 'shop-cart', [$above->id, $this->coreOf('shop-cart')->id, $below->id]);
        ThemeSection::query()->create(['theme_version_id' => $this->draft->id, 'page' => 'shop-cart', 'type' => 'custom_html', 'sort_order' => 9, 'settings' => ['html' => 'not beside a basket']]);
        app(ThemeManager::class)->publish($this->draft->fresh());

        $sent = $this->getJson('/api/v1/theme/home?page=shop-cart', ['X-UI-Engine' => '3'])->assertOk();
        $this->assertSame(['usp_strip', ShopScreens::THE_PAGE, 'spacer'], array_column($sent->json('sections'), 'type'));
        $this->assertSame(['shop-brands', 'shop-cart'], $sent->json('screens'));
        $this->assertSame(['shop-brands', 'shop-cart'], $this->getJson('/api/v1/theme/home', ['X-UI-Engine' => '3'])->json('screens'));
    }

    public function test_an_app_from_before_is_not_sent_them_and_reads_what_it_always_read(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'shop-cart', type: 'usp_strip');
        app(ThemeManager::class)->publish($this->draft->fresh());

        $this->getJson('/api/v1/theme/home?page=shop-cart', ['X-UI-Engine' => '2'])->assertNotFound();
        $this->getJson('/api/v1/theme/home?page=shop-cart')->assertNotFound();
        $this->assertArrayNotHasKey('screens', $this->getJson('/api/v1/theme/home', ['X-UI-Engine' => '2'])->assertOk()->json());
    }

    public function test_what_a_section_wears_is_asked_of_the_page_around_it_once(): void
    {
        $above = $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'usp_strip');
        $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'usp_strip');
        $this->builder->reorderSections($this->draft, 'shop-products', [$above->id, $this->coreOf('shop-products')->id]);
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();

        $frame = $this->frameOf(route: 'products');

        $this->assertNotSame('', $frame['above']);
        $this->assertNotSame('', $frame['below']);
        $this->assertSame(1, substr_count(View::yieldPushContent('look'), 'areas/home.css'), 'the section stands on the page without its sheet, or the sheet is loaded twice');
        $this->assertSame(1, substr_count(View::yieldPushContent('script'), 'areas/home.js'));
        View::flushState();
    }

    public function test_a_section_that_fails_leaves_the_page_around_it_whole(): void
    {
        $this->builder->addSection(version: $this->draft, page: 'shop-products', type: 'spacer');
        app(ThemeManager::class)->publish($this->draft->fresh());
        app(StorefrontThemeRenderer::class)->flush();
        View::composer('theme-sections.types.spacer', static fn () => throw new RuntimeException('broken'));

        View::startSection('content', 'the basket of the customer');
        $frame = $this->frameOf(route: 'products');

        $this->assertSame('', $frame['below']);
        $this->assertSame('the basket of the customer', View::yieldContent('content'));
        View::flushState();
    }

    #[DataProvider('listsOfProducts')]
    public function test_one_address_serves_several_lists(array $query, string $screen): void
    {
        $this->assertSame($screen, $this->frameOf(route: 'products', query: $query)['slug']);
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function listsOfProducts(): array
    {
        return [
            'everything' => [[], 'shop-products'],
            'a search' => [['data_from' => 'search', 'name' => 'rose'], 'shop-search'],
            'a category' => [['category_id' => '4'], 'shop-category'],
            'a brand' => [['brand_id' => '4', 'data_from' => 'brand'], 'shop-brand'],
            'the offers' => [['offer_type' => 'discounted'], 'shop-offers'],
        ];
    }

    public function test_every_one_of_them_is_an_address_of_the_shop_and_has_a_name(): void
    {
        foreach (ShopScreens::slugs() as $slug) {
            $this->assertStringStartsWith(ShopScreens::PREFIX, $slug);
            $this->assertNotSame([], ShopScreens::arrangedBy(slug: $slug), $slug);
        }
        $routes = array_merge(...array_column((new \ReflectionClassConstant(ShopScreens::class, 'SCREENS'))->getValue(), 'routes'));
        $this->assertSame([], array_values(array_filter($routes, static fn (string $route): bool => !Route::has($route))));
        $this->assertSame($routes, array_values(array_unique($routes)));
    }

    /** @return list<string> */
    private function typesOn(string $page): array
    {
        return ThemeSection::query()->where('theme_version_id', $this->draft->id)->where('page', $page)->orderBy('sort_order')->pluck('type')->all();
    }

    private function coreOf(string $page): ThemeSection
    {
        return ThemeSection::query()->where('theme_version_id', $this->draft->id)->where('page', $page)->where('type', ShopScreens::THE_PAGE)->sole();
    }

    /** @return array{above: string, below: string, page: array<string, scalar|null>, slug: ?string} */
    private function frameOf(string $route, array $query = []): array
    {
        $request = Request::create(uri: '/' . $route, parameters: $query);
        $request->setRouteResolver(static fn () => Route::getRoutes()->getByName($route));

        return app(ShopScreenFrame::class)->of(request: $request);
    }
}
