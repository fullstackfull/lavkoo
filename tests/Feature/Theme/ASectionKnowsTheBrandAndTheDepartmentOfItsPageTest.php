<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Settings\SettingsInHand;
use App\Services\Theme\PageSubject;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A section can be kept for some brands or departments, and can show those of the page it stands on. The website and the app decide alike. */
class ASectionKnowsTheBrandAndTheDepartmentOfItsPageTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const ROSE = 1;

    private const OAK = 2;

    private const HIDDEN = 3;

    private const SKIN = 10;

    private const CREAMS = 11;

    private const HAIR = 20;

    private ThemeVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $this->buildCatalogTables();
        Schema::table('brands', static function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->string('image_storage_type')->nullable();
        });
        Schema::table('categories', static function (Blueprint $table): void {
            $table->string('icon')->nullable();
        });
        $this->forgetWhatTheThemeResolverLearnt();
        DB::table('brands')->insert([
            ['id' => self::ROSE, 'name' => 'Rose', 'slug' => 'rose', 'status' => 1],
            ['id' => self::OAK, 'name' => 'Oak', 'slug' => 'oak', 'status' => 1],
            ['id' => self::HIDDEN, 'name' => 'Gone', 'slug' => 'gone', 'status' => 0],
        ]);
        DB::table('categories')->insert([
            ['id' => self::SKIN, 'name' => 'Skin', 'slug' => 'skin', 'parent_id' => 0, 'position' => 0],
            ['id' => self::CREAMS, 'name' => 'Creams', 'slug' => 'creams', 'parent_id' => self::SKIN, 'position' => 1],
            ['id' => self::HAIR, 'name' => 'Hair', 'slug' => 'hair', 'parent_id' => 0, 'position' => 0],
        ]);
        $this->insertProduct(id: 1, name: 'Rose cream', category: self::SKIN, subCategory: self::CREAMS, extra: ['brand_id' => self::ROSE]);
        $this->insertProduct(id: 2, name: 'Oak comb', category: self::HAIR, subCategory: null, extra: ['brand_id' => self::OAK]);
        $this->insertProduct(id: 3, name: 'Plain comb', category: self::HAIR, subCategory: null, extra: ['brand_id' => null]);
        $this->version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Ivory', active: true), revision: 1, spacerHeight: 40);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** DEF-PORT-193. The menu, the footer and the page of a product left the brands out, and a ready section went on showing them. */
    #[DataProvider('statesOfTheSwitch')]
    public function test_a_section_of_brands_follows_the_switch_of_the_shop(?string $kept, bool $shown): void
    {
        DB::table('business_settings')->where('type', 'product_brand')->delete();
        if ($kept !== null) {
            DB::table('business_settings')->insert(['type' => 'product_brand', 'value' => $kept]);
        }
        Cache::flush();
        app()->forgetInstance(SettingsInHand::class);
        $data = app(SectionDataResolver::class);

        $this->assertSame($shown, $data->brands(limit: 12)->isNotEmpty(), 'the row of brands');
        $this->assertSame($shown, $data->brandsByLetter(limit: 12)->isNotEmpty(), 'the brands by letter');
        $this->assertSame($shown, $data->brand(id: self::ROSE) !== null, 'the story of a brand');
        $this->assertSame($kept === '1', $data->brandShowcase(settings: ['brand_id' => self::ROSE]) !== null, 'a brand with its goods');
        $this->assertSame($shown, app(SectionReadiness::class)->verdict(type: 'brand_slider', settings: ['limit' => 12], blocks: [])['state'] === SectionReadiness::READY, 'what the studio says of it');
    }

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function statesOfTheSwitch(): array
    {
        // A shop that never set it shows its brands as before; the goods of a brand have always waited for the switch itself.
        return ['on' => ['1', true], 'off' => ['0', false], 'never set' => [null, true]];
    }

    /** @param  array<string, mixed>  $settings */
    #[DataProvider('pagesAndRules')]
    public function test_a_section_kept_for_some_stands_on_their_pages_alone(array $settings, string $page, array $subject, bool $stands): void
    {
        $this->give(page: $page, type: 'spacer', settings: ['height' => 12] + $settings);

        $this->assertSame($stands, $this->onTheWebsite(page: $page, subject: $subject) !== [], 'the website');
        $this->assertSame($stands, $this->inTheApp(page: $page, subject: $subject) !== [], 'the app');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: array<string, string>, 3: bool}> */
    public static function pagesAndRules(): array
    {
        $rose = [PageSubject::ONLY_BRANDS => [self::ROSE]];
        $skin = [PageSubject::ONLY_DEPARTMENTS => [self::SKIN]];

        return [
            'no rule, any brand' => [[], 'shop-brand', ['brand_id' => '2'], true],
            'an empty rule' => [[PageSubject::ONLY_BRANDS => []], 'shop-brand', ['brand_id' => '2'], true],
            'its brand' => [$rose, 'shop-brand', ['brand_id' => '1'], true],
            'another brand' => [$rose, 'shop-brand', ['brand_id' => '2'], false],
            'nobody says which brand' => [$rose, 'shop-brand', [], false],
            'its department' => [$skin, 'shop-category', ['category_id' => '10'], true],
            'a department inside it' => [$skin, 'shop-category', ['sub_category_id' => '11'], true],
            'another department' => [$skin, 'shop-category', ['category_id' => '20'], false],
            'the department around it' => [[PageSubject::ONLY_DEPARTMENTS => [self::CREAMS]], 'shop-category', ['category_id' => '10'], false],
            'a product of the brand' => [$rose, 'shop-product', ['product_slug' => 'product-1'], true],
            'a product of another brand' => [$rose, 'shop-product', ['product_slug' => 'product-2'], false],
            'a product without a brand' => [$rose, 'shop-product', ['product_slug' => 'product-3'], false],
            'a product of the department' => [$skin, 'shop-product', ['product_slug' => 'product-1'], true],
            'a product of both rules' => [$rose + $skin, 'shop-product', ['product_slug' => 'product-1'], true],
            'a product of one rule only' => [[PageSubject::ONLY_BRANDS => [self::OAK]] + $skin, 'shop-product', ['product_slug' => 'product-1'], false],
            'a rule this page does not offer' => [$rose, 'shop-category', ['category_id' => '20'], true],
        ];
    }

    public function test_the_brand_and_the_department_of_the_page_are_shown_and_nothing_where_there_is_none(): void
    {
        $this->give(page: 'shop-product', type: 'brand_story', settings: ['subject_from' => 'page', 'brand_id' => self::OAK, 'content' => 'Made with care.']);
        $this->give(page: 'shop-product', type: 'product_slider', settings: ['subject_from' => 'page', 'source' => 'category']);
        $this->give(page: 'shop-product', type: 'product_slider', settings: ['subject_from' => 'page', 'source' => 'brand']);
        $this->give(page: 'shop-product', type: 'category_showcase', settings: ['subject_from' => 'page']);

        foreach (['onTheWebsite', 'inTheApp'] as $surface) {
            [$story, $department, $brand, $showcase] = array_column($this->{$surface}(page: 'shop-product', subject: ['product_slug' => 'product-1']), 'settings');
            $this->assertSame([self::ROSE, 'Rose'], [$story['brand_id'], $story['title']], $surface);
            $this->assertSame([self::CREAMS, self::ROSE, self::CREAMS], [$department['source_id'], $brand['source_id'], $showcase['category_id']], $surface);

            $this->assertSame(['product_slider', 'category_showcase'], array_column($this->{$surface}(page: 'shop-product', subject: ['product_slug' => 'product-3']), 'type'), $surface);
            $this->assertSame([], $this->{$surface}(page: 'shop-product', subject: []), $surface);
        }

        $asked = $this->inTheApp(page: 'shop-product', subject: ['product_slug' => 'product-1'])[2]['source'];
        $this->assertSame(['brand', self::ROSE], [$asked['params']['source'], (int) $asked['params']['source_id']], 'the app is not told where the products of this brand are');
    }

    public function test_a_brand_the_shop_hides_is_no_brand_of_a_page(): void
    {
        $this->give(page: 'shop-brand', type: 'brand_story', settings: ['subject_from' => 'page', 'title' => 'Story', 'content' => 'Words.']);

        $this->assertSame([], $this->onTheWebsite(page: 'shop-brand', subject: ['brand_id' => (string) self::HIDDEN]));
        $this->assertSame([], $this->inTheApp(page: 'shop-brand', subject: ['brand_id' => (string) self::HIDDEN]));
    }

    public function test_the_app_is_told_on_which_screens_the_subject_decides(): void
    {
        $this->give(page: 'shop-brand', type: 'spacer', settings: [PageSubject::ONLY_BRANDS => [self::ROSE]]);
        $this->give(page: 'shop-category', type: 'spacer', settings: ['height' => 12]);

        $sent = $this->getJson('/api/v1/theme/home', ['X-UI-Engine' => '3'])->assertOk();
        $this->assertSame(['shop-brand', 'shop-category'], $sent->json('screens'));
        $this->assertSame(['shop-brand'], $sent->json('screens_by_subject'));
    }

    public function test_the_editor_offers_each_choice_where_it_changes_something(): void
    {
        $registry = app(SectionRegistry::class);
        $offered = static fn (string $type, string $page): array => array_values(array_intersect(
            [PageSubject::ONLY_BRANDS, PageSubject::ONLY_DEPARTMENTS, PageSubject::FROM],
            array_keys($registry->editableSchemaFor(type: $type, page: $page, hasLook: true)),
        ));

        $this->assertSame([], $offered('brand_story', 'home'));
        $this->assertSame([PageSubject::ONLY_BRANDS, PageSubject::FROM], $offered('brand_story', 'shop-brand'));
        $this->assertSame([PageSubject::ONLY_DEPARTMENTS], $offered('brand_story', 'shop-category'));
        $this->assertSame([PageSubject::ONLY_BRANDS, PageSubject::ONLY_DEPARTMENTS], $offered('spacer', 'shop-product'));
        $this->assertSame([PageSubject::ONLY_DEPARTMENTS, PageSubject::FROM], $offered('category_showcase', 'shop-category'));

        $this->assertArrayNotHasKey('subject_from', $registry->editableSchemaFor(type: 'brand_story', page: 'home', hasLook: true)['brand_id']['depends_on'] ?? []);
        $this->assertSame(['chosen'], $registry->editableSchemaFor(type: 'brand_story', page: 'shop-brand', hasLook: true)['brand_id']['depends_on']['subject_from']);
    }

    public function test_the_brand_of_the_page_is_no_missing_choice(): void
    {
        $verdict = static fn (string $from): array => app(SectionReadiness::class)->verdict(type: 'brand_showcase', settings: ['subject_from' => $from, 'brand_id' => null], blocks: []);

        $this->assertNull($verdict('page')['reason_key']);
        $this->assertNotNull($verdict('chosen')['reason_key']);
    }

    public function test_the_preview_opens_a_page_the_section_stands_on(): void
    {
        $address = fn (string $page): string => (string) app(StorefrontThemeResolver::class)->previewAddressOf(version: $this->version, page: $page);
        $this->assertStringContainsString('product-3', $address('shop-product'));

        $this->give(page: 'shop-product', type: 'spacer', settings: [PageSubject::ONLY_BRANDS => [self::ROSE]]);
        $this->give(page: 'shop-brand', type: 'spacer', settings: [PageSubject::ONLY_BRANDS => [self::OAK]]);

        $this->assertStringContainsString('product-1', $address('shop-product'));
        $this->assertStringContainsString('oak', $address('shop-brand'));
    }

    /** @param  array<string, mixed>  $settings */
    private function give(string $page, string $type, array $settings): void
    {
        ThemeSection::query()->create(['theme_version_id' => $this->version->id, 'page' => $page, 'type' => $type, 'sort_order' => ThemeSection::query()->count() + 1, 'settings' => $settings]);
    }

    /**
     * @param  array<string, string>  $subject
     * @return list<array<string, mixed>>
     */
    private function onTheWebsite(string $page, array $subject): array
    {
        $route = $page === 'shop-product' ? 'product' : 'products';
        $request = Request::create(uri: isset($subject['product_slug']) ? '/product/' . $subject['product_slug'] : '/products', parameters: array_diff_key($subject, ['product_slug' => null]));
        $request->setRouteResolver(static fn () => Route::getRoutes()->getByName($route)->bind($request));
        $this->app->instance('request', $request);
        app(StorefrontThemeRenderer::class)->flush();

        return app(StorefrontThemeRenderer::class)->sectionsFor(page: $page) ?? [];
    }

    /**
     * @param  array<string, string>  $subject
     * @return list<array<string, mixed>>
     */
    private function inTheApp(string $page, array $subject): array
    {
        return $this->getJson('/api/v1/theme/home?' . http_build_query(['page' => $page, ...$subject]), ['X-UI-Engine' => '3'])->json('sections') ?? [];
    }
}
