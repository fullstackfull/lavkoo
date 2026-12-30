<?php

namespace Tests\Feature\Theme;

use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\Starters\StarterContent;
use App\Services\Theme\Starters\StarterDefinitions;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\Studio\PictureSizes;
use App\Services\Theme\Studio\ReadyPictures;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\ThemePortabilityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClassConstant;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A whole beauty shop and six looks with whole pages, added beside what a market has: as drafts, once each, out of what this shop really sells. */
class TheReadyMadeThemesAreAddedAsDraftsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const SKIN = 11;

    private Theme $live;

    private ThemeVersion $published;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->buildStaffPromotionTables();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->forgetWhatTheThemeResolverLearnt();
        $this->live = $this->giveTheme(name: 'Theme of Kuwait', country: 'KW', active: true);
        $this->published = $this->givePublishedVersion(theme: $this->live, revision: 1, spacerHeight: 40);

        DB::table('categories')->insert(['id' => self::SKIN, 'name' => 'العناية بالبشرة', 'position' => 0, 'parent_id' => 0]);
        $this->insertStaffProduct(id: 21, country: 'SA', extra: ['category_id' => self::SKIN]);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_without_apply_the_plan_is_printed_and_nothing_is_written(): void
    {
        $before = $this->everythingAboutThemes();

        $this->artisan('theme:starters', ['market' => 'kw'])->expectsOutputToContain('Dry run')->assertSuccessful();

        $this->assertSame($before, $this->everythingAboutThemes());
    }

    public function test_they_arrive_as_drafts_of_their_own_market_and_nothing_that_was_there_changes(): void
    {
        $live = $this->rowsOf($this->live);

        $this->artisan('theme:starters', ['market' => 'KW', '--apply' => true])->assertSuccessful();

        $added = Theme::query()->where('id', '!=', $this->live->id)->get();
        $this->assertCount(7, $added);
        $this->assertSame(['KW'], $added->pluck('storefront_country')->unique()->values()->all());
        $this->assertSame([false], $added->pluck('is_active')->map(static fn (mixed $active): bool => (bool) $active)->unique()->values()->all());
        $this->assertSame([ThemeVersion::STATUS_DRAFT], ThemeVersion::query()->whereIn('theme_id', $added->pluck('id'))->pluck('status')->unique()->values()->all());
        $this->assertSame($live, $this->rowsOf($this->live));
    }

    public function test_a_second_run_makes_nothing_twice_and_leaves_what_somebody_changed(): void
    {
        $this->artisan('theme:starters', ['market' => 'KW', '--apply' => true])->assertSuccessful();
        $section = ThemeSection::query()->where('type', 'newsletter')->firstOrFail();
        $section->update(['settings' => ['title' => 'Our own words'] + $section->settings]);
        $before = $this->everythingAboutThemes();

        $this->artisan('theme:starters', ['market' => 'KW', '--apply' => true])->expectsOutputToContain('kept as it is')->assertSuccessful();

        $this->assertSame($before, $this->everythingAboutThemes());
    }

    public function test_a_market_or_a_starter_nobody_knows_is_refused(): void
    {
        $this->artisan('theme:starters', ['market' => 'XX', '--apply' => true])->assertFailed();
        $this->artisan('theme:starters', ['market' => 'KW', '--starter' => ['neon'], '--apply' => true])->assertFailed();

        $this->assertSame(1, Theme::query()->count());
    }

    public function test_every_value_a_ready_made_theme_is_written_with_is_one_its_component_keeps(): void
    {
        $registry = app(SectionRegistry::class);

        foreach (array_keys(app(StarterThemeLibrary::class)->all()) as $starter) {
            foreach (app(StarterThemeLibrary::class)->payload($starter)['sections'] as $section) {
                $where = "{$starter} / {$section['page']} / {$section['type']}";
                $this->assertTrue(match (true) {
                    ShopScreens::has(slug: $section['page']) => $section['type'] === ShopScreens::THE_PAGE || ShopScreens::takes(slug: $section['page'], type: $section['type']),
                    default => in_array($section['page'] === 'header' ? 'header' : 'home', $registry->types()[$section['type']]['pages'], true),
                }, $where);
                $this->assertEquals($section['settings'], array_intersect_key($registry->normalizeSettings($section['type'], $section['settings']), $section['settings']), $where);
                foreach ($section['blocks'] as $card) {
                    $this->assertTrue($registry->hasBlockType($section['type'], $card['type']), $where);
                    $this->assertEquals($card['settings'], array_intersect_key($registry->normalizeBlockSettings($card['type'], $card['settings']), $card['settings']), $where);
                }
            }
        }
    }

    public function test_they_differ_in_what_they_are_made_of_and_not_only_in_colour(): void
    {
        $homes = array_map(
            static fn (string $starter): array => array_column(app(StarterThemeLibrary::class)->pageOf(starter: $starter, page: 'home'), 'type'),
            array_keys(app(StarterThemeLibrary::class)->all()),
        );

        $this->assertCount(7, array_unique($homes, SORT_REGULAR));
        $this->assertGreaterThanOrEqual(20, count(array_unique(array_merge(...$homes))));
    }

    public function test_the_beauty_shop_arranges_every_page_the_shop_has_and_never_leaves_out_what_the_page_does(): void
    {
        $installed = app(StarterThemeLibrary::class)->install(starter: 'beauty_house', storefront: 'KW');
        $written = ThemeSection::query()->where('theme_version_id', $installed['version']->id)->get()->groupBy('page');

        foreach (ShopScreens::slugs() as $slug) {
            $this->assertCount(1, $written[$slug]->where('type', ShopScreens::THE_PAGE), $slug);
        }
        $this->assertSame([], array_diff($written['shop-checkout']->pluck('type')->all(), ['page_core', 'usp_strip']));
        $this->assertGreaterThanOrEqual(15, ExperiencePage::query()->where('theme_id', $installed['theme']->id)->where('kind', ExperiencePage::KIND_CUSTOM)->count());
        $this->assertSame('signature_glass', $installed['version']->settings['experience']['preset']);
    }

    /** Fifty and a hundred and fifty say something in riyals. In a shop that sells in dinars or pounds they sent whoever chose by budget to an empty list. */
    public function test_choosing_by_budget_parts_what_this_shop_sells_in_three(): void
    {
        foreach ([1500, 2750, 4000, 9200, 12000, 17350, 32000, 48000, 115000] as $place => $price) {
            $this->insertStaffProduct(id: 31 + $place, country: 'SA', extra: ['category_id' => self::SKIN, 'unit_price' => $price]);
        }
        DB::table('products')->where('id', 21)->update(['unit_price' => 0]);

        $this->assertSame([[0, 10000], [10000, 40000], [40000, 0]], $this->budgetsOf('beauty_house'));
    }

    public function test_a_shop_whose_prices_make_no_three_bands_is_not_asked_to_choose_by_budget(): void
    {
        $this->assertNull($this->budgetsOf('beauty_house'));
    }

    /** @return array<int, array{0: int, 1: int}>|null from and to of each card, or null where the section was left out */
    private function budgetsOf(string $starter): ?array
    {
        $tiles = collect(app(StarterThemeLibrary::class)->payload($starter)['sections'])->firstWhere('type', 'price_tiles');

        return $tiles === null ? null : array_map(static fn (array $card): array => [(int) $card['settings']['min'], (int) $card['settings']['max']], $tiles['blocks']);
    }

    public function test_a_card_that_promises_a_guide_opens_one_and_every_page_a_link_names_is_there(): void
    {
        $payload = app(StarterThemeLibrary::class)->payload('beauty_house');
        $pages = array_column($payload['pages'], 'slug');
        $journal = collect($payload['sections'])->where('page', 'home')->firstWhere('type', 'content_columns')['blocks'];

        $this->assertCount(3, $journal);
        foreach ($journal as $card) {
            $this->assertMatchesRegularExpression('~^/p/[a-z-]+-guide$~', $card['settings']['link']);
        }
        preg_match_all('~"/p/([a-z0-9-]+)"~', (string) json_encode($payload, JSON_UNESCAPED_SLASHES), $linked);
        $this->assertSame([], array_values(array_diff(array_unique($linked[1]), $pages)));
    }

    public function test_every_picture_of_the_beauty_shop_is_one_of_the_register_and_stands_on_the_disk_in_both_formats(): void
    {
        $payload = (string) json_encode(app(StarterThemeLibrary::class)->payload('beauty_house'), JSON_UNESCAPED_SLASHES);
        preg_match_all('~' . ReadyPictures::FOLDER . '[^"]+~', $payload, $shown);
        $known = [];
        foreach (ReadyPictures::scenes() as $scene => $about) {
            foreach ($about['cuts'] as $cut) {
                $known[] = ReadyPictures::address(scene: $scene, cut: $cut);
            }
        }

        $this->assertNotEmpty($shown[0]);
        $this->assertSame([], array_values(array_diff(array_unique($shown[0]), $known)));
        $this->assertStringNotContainsString('placeholders/', $payload);
        foreach ($known as $address) {
            $file = ReadyPictures::file($address);
            $size = PictureSizes::of($address);
            $this->assertSame([$size['width'], $size['height']], array_slice((array) getimagesize($file), 0, 2), $address);
            foreach ([$file, ...PictureSizes::copiesOf($file)] as $copy) {
                $this->assertFileExists($copy);
                $this->assertFileExists(str_replace('.webp', '.avif', $copy));
            }
        }
    }

    public function test_the_register_of_the_demonstration_pictures_is_the_one_written_from_their_list(): void
    {
        exec(PHP_BINARY . ' ' . escapeshellarg(base_path('scripts/art/register.php')), $written, $code);

        $this->assertSame(0, $code);
        $this->assertSame(trim((string) file_get_contents(base_path('docs/theme-v2/READY_PICTURES.md'))), trim(implode("\n", $written)), 'php scripts/art/register.php > docs/theme-v2/READY_PICTURES.md');
    }

    public function test_a_shelf_opens_the_category_the_shop_has_and_one_it_has_not_is_left_out_and_named(): void
    {
        $plan = app(StarterThemeLibrary::class)->plan(starter: 'signature_glass', storefront: 'KW');
        $home = app(StarterThemeLibrary::class)->pageOf(starter: 'signature_glass', page: 'home');

        $this->assertSame([self::SKIN], array_values(array_unique(array_column(array_column(array_filter($home, static fn (array $section): bool => $section['type'] === 'category_showcase'), 'settings'), 'category_id'))));
        $this->assertEqualsCanonicalizing(['hair', 'makeup', 'fragrance', 'body'], $plan['left_out']);
        $slides = collect($home)->firstWhere('type', 'hero_banner')['blocks'];
        $this->assertStringContainsString('category_id=' . self::SKIN, $slides[1]['settings']['link']);
    }

    /** The panel names the kinds of category a shop lacks; a kind without a name ended the sentence with nothing. */
    public function test_every_kind_of_category_a_section_stands_on_has_a_name(): void
    {
        $kinds = array_keys((new ReflectionClassConstant(StarterContent::class, 'KINDS'))->getValue());

        $this->assertCount(count($kinds), array_filter(StarterContent::namesOf($kinds)));
    }

    public function test_the_pages_of_a_ready_made_theme_have_their_names_and_follow_it_to_another_market(): void
    {
        $installed = app(StarterThemeLibrary::class)->install(starter: 'classic', storefront: 'KW');
        $ownPages = static fn (int $theme): array => ExperiencePage::query()->where('theme_id', $theme)->where('kind', ExperiencePage::KIND_CUSTOM)->orderBy('slug')->pluck('title', 'slug')->all();

        $this->assertSame(['help', 'offers'], array_keys($ownPages($installed['theme']->id)));
        $this->assertNotContains(null, ThemeSection::query()->where('theme_version_id', $installed['version']->id)->pluck('experience_page_id')->all());

        $copy = app(ThemeCopyToMarket::class)->copy(source: $installed['version'], market: 'AE');

        $this->assertNull($copy['refused']);
        $this->assertSame($ownPages($installed['theme']->id), $ownPages($copy['theme']->id));
    }

    public function test_a_file_names_no_built_in_page_and_no_more_pages_than_it_may(): void
    {
        $payload = ['format_version' => 1, 'pages' => [['slug' => 'home', 'title' => 'Mine'], 'text', ['slug' => '../x', 'title' => '<b>Up</b>'], ...array_map(static fn (int $number): array => ['slug' => "page-{$number}"], range(1, 60))], 'sections' => [['type' => 'spacer', 'page' => 'home']]];

        $theme = app(ThemePortabilityService::class)->import(payload: $payload, storefront: 'KW')['theme'];

        $this->assertSame('Home', ExperiencePage::query()->where('theme_id', $theme->id)->where('slug', 'home')->value('title'));
        $this->assertLessThanOrEqual(40, ExperiencePage::query()->where('theme_id', $theme->id)->where('kind', ExperiencePage::KIND_CUSTOM)->count());
        $this->assertSame([], ExperiencePage::query()->where('title', 'like', '%<%')->pluck('title')->all());
    }

    public function test_the_shelf_of_the_studio_offers_each_part_and_each_page(): void
    {
        $library = app(StarterThemeLibrary::class);
        $shelf = $library->shelf(locale: 'en');
        $pages = array_sum(array_map(static fn (array $about): int => 1 + count($about['pages']), $library->all()));

        $this->assertCount(count(StarterDefinitions::parts()) + $pages, $shelf);
        foreach ($shelf as $item) {
            $this->assertNotEmpty($library->fromShelf($item['ready']), $item['ready']);
        }
        $this->assertNull($library->fromShelf('signature_glass:nothing'));
        $this->assertNull($library->fromShelf('../../config/app'));
    }

    private function rowsOf(Theme $theme): array
    {
        return [$theme->fresh()->getAttributes(), $this->published->fresh()->getAttributes(), ThemeSection::query()->where('theme_version_id', $this->published->id)->get()->map->getAttributes()->all()];
    }

    private function everythingAboutThemes(): array
    {
        return array_map(
            static fn (string $table): array => Schema::hasTable($table) ? DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all() : [],
            ['themes', 'theme_versions', 'theme_sections', 'theme_blocks', 'experience_pages'],
        );
    }
}
