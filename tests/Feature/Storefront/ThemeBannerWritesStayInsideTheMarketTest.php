<?php

namespace Tests\Feature\Storefront;

use App\Models\Banner;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\ThemeBannerLink;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/**
 * F-02 and F-15: the banners table is shared by every storefront and a theme is not, so a builder edit may not reach out of its own market.
 *
 * `ThemeBannerLink` is the bridge between the Theme Builder's banner-shaped blocks and Promotion -> Banners, and it writes into that shared
 * table in two places. Both were unscoped, and both were wrong in a way a merchant would have seen on a live page:
 *
 *  - a banner MINTED from a draft was an unassigned row, and an unassigned banner is shown by EVERY storefront. So a picture dropped into an
 *    Emirati draft that nobody had published appeared on the Saudi storefront the moment the builder autosaved;
 *  - a builder edit PUSHED into a linked row rewrote the title, the link and the picture of that row for every storefront that renders it.
 *    Editing the Emirati draft changed what a Saudi section showed.
 *
 * Each test states which of those a merchant would have seen. Two of them are the switch: with themes not belonging to storefronts there is
 * one theme and the question does not arise, and the platform writes exactly what it writes today.
 *
 * The bridge also answers the question Banner Setup asks of the employee at the screen (a:234): a banner is changed only by staff who work
 * with every market it runs in, whichever of the two screens the change is typed in.
 */
class ThemeBannerWritesStayInsideTheMarketTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;

    private const PICTURE = 'uploads/draft-picture.webp';

    private const EVERY_MARKET = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    private const EMPLOYEE = 70;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThemeWorld();
        $this->buildBannersAndTheirVisibility();
        Storage::fake('public');
        Storage::disk('public')->put(self::PICTURE, 'a picture');
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.themes.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        StorefrontVisibility::flush();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('storages');
        Schema::dropIfExists(StorefrontVisibility::TABLE);
        $this->dropThemeWorld();
        StorefrontVisibility::flush();

        parent::tearDown();
    }

    /** What a merchant saw: a picture dropped into an Emirati draft showing on the Saudi storefront. */
    public function test_a_banner_minted_from_another_markets_draft_is_assigned_to_that_market_alone(): void
    {
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['image' => $this->urlOfThePicture(), 'title' => 'Emirati offer']);

        app(ThemeBannerLink::class)->syncBlock($block);

        $banner = Banner::withoutGlobalScope('storefront_visibility')->firstOrFail();
        $this->assertSame(
            ['AE'],
            StorefrontVisibility::storefrontsOf(entityType: StorefrontVisibility::BANNER, entityId: $banner->id),
            'the minted banner is unassigned, so every storefront shows it',
        );
        $this->assertSame('Emirati offer', $banner->title, 'and it is still registered in Banner Setup');
    }

    /** The default market keeps writing the unassigned rows it has always written, because that is what every banner on this platform is. */
    public function test_a_banner_minted_from_the_default_markets_draft_stays_unassigned(): void
    {
        $block = $this->aDraftBlockOf(market: 'SA', settings: ['image' => $this->urlOfThePicture(), 'title' => 'Saudi offer']);

        app(ThemeBannerLink::class)->syncBlock($block);

        $banner = Banner::withoutGlobalScope('storefront_visibility')->firstOrFail();
        $this->assertSame([], StorefrontVisibility::storefrontsOf(entityType: StorefrontVisibility::BANNER, entityId: $banner->id));
    }

    /** What a merchant saw: editing the Emirati draft rewrote the headline of a banner the Saudi storefront renders. */
    public function test_an_edit_in_one_markets_draft_does_not_rewrite_a_banner_another_market_shows(): void
    {
        $banner = $this->aThemeBanner(title: 'Saudi headline');
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $banner->id, countries: ['SA']);
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['banner_id' => $banner->id, 'title' => 'Emirati headline']);

        app(ThemeBannerLink::class)->syncBlock($block, ['banner_id' => $banner->id, 'title' => 'Saudi headline']);

        $this->assertSame('Saudi headline', $banner->fresh()->title, "the Emirati draft rewrote the Saudi storefront's banner");
    }

    /** And an edit in the market the row belongs to still lands, which is the behaviour the bridge exists for. */
    public function test_an_edit_in_the_markets_own_draft_still_reaches_its_own_banner(): void
    {
        $banner = $this->aThemeBanner(title: 'Old headline');
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $banner->id, countries: ['AE']);
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['banner_id' => $banner->id, 'title' => 'New headline']);

        app(ThemeBannerLink::class)->syncBlock($block, ['banner_id' => $banner->id, 'title' => 'Old headline']);

        $this->assertSame('New headline', $banner->fresh()->title, 'the market may not edit its own banner');
    }

    /** @return array<string, array{0: list<string>, 1: string}> the markets of the banner, and its title after the edit */
    public static function whichBannersAreTheDefaultMarketsOwn(): array
    {
        return [
            'one that names no market' => [[], 'New headline'],
            'one assigned to the default market' => [['SA'], 'New headline'],
            'one assigned to another market' => [['KW'], 'Old headline'],
            'one assigned to the default market and another' => [['KW', 'SA'], 'Old headline'],
        ];
    }

    /**
     * The default market's own rows are the unassigned ones AND the ones assigned to it alone, which is what Banner Setup writes for an
     * employee of that market.
     */
    #[DataProvider('whichBannersAreTheDefaultMarketsOwn')]
    public function test_an_edit_in_the_default_markets_draft_reaches_the_banners_of_that_market_alone(array $markets, string $title): void
    {
        $this->assertSame($title, $this->titleAfterASaudiEditOf(markets: $markets));
    }

    /** A row every storefront shows is nobody's to rewrite from one market's draft. */
    public function test_an_unassigned_banner_is_not_rewritten_from_another_markets_draft(): void
    {
        $banner = $this->aThemeBanner(title: 'Shown everywhere');
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['banner_id' => $banner->id, 'title' => 'Emirati headline']);

        app(ThemeBannerLink::class)->syncBlock($block, ['banner_id' => $banner->id, 'title' => 'Shown everywhere']);

        $this->assertSame('Shown everywhere', $banner->fresh()->title, 'a banner every storefront shows was rewritten from one market\'s draft');
    }

    /** The switch: with themes not per storefront there is one theme, and the edit lands exactly as it does today. */
    public function test_while_themes_do_not_belong_to_storefronts_an_edit_lands_as_it_does_today(): void
    {
        config(['gcc.storefronts.themes.enabled' => false]);
        $banner = $this->aThemeBanner(title: 'Old headline');
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $banner->id, countries: ['SA']);
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['banner_id' => $banner->id, 'title' => 'New headline']);

        app(ThemeBannerLink::class)->syncBlock($block, ['banner_id' => $banner->id, 'title' => 'Old headline']);

        $this->assertSame('New headline', $banner->fresh()->title);
    }

    public function test_while_themes_do_not_belong_to_storefronts_a_minted_banner_stays_unassigned(): void
    {
        config(['gcc.storefronts.themes.enabled' => false]);
        $block = $this->aDraftBlockOf(market: 'AE', settings: ['image' => $this->urlOfThePicture(), 'title' => 'Emirati offer']);

        app(ThemeBannerLink::class)->syncBlock($block);

        $banner = Banner::withoutGlobalScope('storefront_visibility')->firstOrFail();
        $this->assertSame([], StorefrontVisibility::storefrontsOf(entityType: StorefrontVisibility::BANNER, entityId: $banner->id));
    }

    // ---- an employee who works with some markets ------------------------------------------------------------------------------------------

    /** @return array<string, array{0: list<string>, 1: list<string>, 2: string}> the employee's markets, the banner's, and its title after the edit */
    public static function whoseEditOfASaudiDraftReachesTheBanner(): array
    {
        return [
            'the banner names no market and the employee has one' => [['SA'], [], 'Old headline'],
            'the banner names no market and the employee has every one' => [self::EVERY_MARKET, [], 'New headline'],
            'the banner is of the one market the employee has' => [['SA'], ['SA'], 'New headline'],
            'the banner is of a market the employee does not have' => [['KW'], ['SA'], 'Old headline'],
        ];
    }

    /** The builder is a second door to a row Banner Setup guards, so it asks the same question of the employee. */
    #[DataProvider('whoseEditOfASaudiDraftReachesTheBanner')]
    public function test_an_edit_reaches_a_banner_only_when_its_every_market_is_the_employees(array $countries, array $markets, string $title): void
    {
        $this->signInAsAnEmployeeOf(...$countries);

        $this->assertSame($title, $this->titleAfterASaudiEditOf(markets: $markets));
    }

    /** @return array<string, array{0: list<string>, 1: list<string>}> the employee's markets, and the ones the new banner is assigned to */
    public static function whereABannerOfTheDefaultMarketsDraftRuns(): array
    {
        return [
            'an employee of that market' => [['SA'], ['SA']],
            'an employee of that market and another' => [['SA', 'KW'], ['SA']],
            'an employee of every market' => [self::EVERY_MARKET, []],
        ];
    }

    /** A banner that names no market runs in all of them, so only an employee who has all of them makes one by saving a block. */
    #[DataProvider('whereABannerOfTheDefaultMarketsDraftRuns')]
    public function test_a_banner_an_employee_mints_from_the_default_markets_draft_runs_in_no_market_they_do_not_have(array $countries, array $markets): void
    {
        $this->signInAsAnEmployeeOf(...$countries);
        $block = $this->aDraftBlockOf(market: 'SA', settings: ['image' => $this->urlOfThePicture(), 'title' => 'Saudi offer']);

        app(ThemeBannerLink::class)->syncBlock($block);

        $banner = Banner::withoutGlobalScope('storefront_visibility')->firstOrFail();
        $this->assertSame($markets, StorefrontVisibility::storefrontsOf(entityType: StorefrontVisibility::BANNER, entityId: $banner->id));

        $previous = $block->settings;
        $block->update(['settings' => ['title' => 'Better offer'] + $previous]);
        app(ThemeBannerLink::class)->syncBlock($block, $previous);
        $this->assertSame('Better offer', $banner->fresh()->title, 'and the draft it was minted from still edits it');
    }

    /** The banner a slide is linked to is what the shop draws, so a title that came back only to the slide came back nowhere. */
    public function test_undoing_the_text_of_a_slide_reaches_its_own_banner_and_no_other_markets(): void
    {
        foreach (['SA' => 'Ivory', 'AE' => 'Forest'] as $market => $afterUndo) {
            $banner = $this->aThemeBanner(title: 'Ivory');
            StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $banner->id, countries: ['SA']);
            $block = $this->aDraftBlockOf(market: $market, settings: ['banner_id' => $banner->id, 'title' => 'Ivory']);
            $history = app(ThemeDraftHistory::class);

            $history->remember(version: $block->section->version);
            $block->update(['settings' => ['banner_id' => $banner->id, 'title' => 'Forest']]);
            $banner->update(['title' => 'Forest']);
            $history->undo(version: $block->section->version);

            $this->assertSame(['Ivory', $afterUndo], [$block->fresh()->settings['title'], $banner->fresh()->title], $market);
        }
    }

    private function signInAsAnEmployeeOf(string ...$countries): void
    {
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE, countries: $countries);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    /** @param list<string> $markets */
    private function titleAfterASaudiEditOf(array $markets): string
    {
        $banner = $this->aThemeBanner(title: 'Old headline');
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $banner->id, countries: $markets);
        $block = $this->aDraftBlockOf(market: 'SA', settings: ['banner_id' => $banner->id, 'title' => 'New headline']);

        app(ThemeBannerLink::class)->syncBlock($block, ['banner_id' => $banner->id, 'title' => 'Old headline']);

        return (string) $banner->fresh()->title;
    }

    /** @param array<string, mixed> $settings */
    private function aDraftBlockOf(string $market, array $settings): ThemeBlock
    {
        $theme = $this->giveTheme(name: 'Theme of ' . $market, country: $market);
        $version = ThemeVersion::query()->create([
            'theme_id' => $theme->id,
            'label' => 'Draft',
            'status' => ThemeVersion::STATUS_DRAFT,
            'revision' => 1,
            'checksum' => 'draft-of-' . $market,
        ]);
        $section = ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'slideshow', 'sort_order' => 1, 'settings' => []]);

        return ThemeBlock::query()->create(['theme_section_id' => $section->id, 'type' => 'slide', 'sort_order' => 1, 'settings' => $settings]);
    }

    private function aThemeBanner(string $title): Banner
    {
        return Banner::query()->create([
            'photo' => 'existing.webp',
            'banner_type' => ThemeBannerLink::THEME_BANNER_TYPE,
            'theme' => theme_root_path(),
            'published' => 1,
            'title' => $title,
            'resource_type' => 'custom',
        ]);
    }

    private function urlOfThePicture(): string
    {
        return Storage::disk('public')->url(self::PICTURE);
    }

    private function buildBannersAndTheirVisibility(): void
    {
        Schema::dropIfExists('banners');
        Schema::create('banners', static function (Blueprint $table): void {
            $table->id();
            $table->string('theme')->nullable();
            $table->string('photo')->nullable();
            $table->string('url')->nullable();
            $table->string('title')->nullable();
            $table->string('sub_title')->nullable();
            $table->string('button_text')->nullable();
            $table->string('resource_type')->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('banner_type')->nullable();
            $table->boolean('published')->default(true);
            $table->timestamps();
        });

        // The Banner model's `saved` hook records which disk each picture is on; without this table every create throws inside the hook,
        // the bridge's own try/catch swallows it, and the row exists with nothing after it done.
        Schema::dropIfExists('storages');
        Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->unsignedBigInteger('data_id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists(StorefrontVisibility::TABLE);
        (require database_path('migrations/2026_12_08_100000_create_storefront_entity_visibility_table.php'))->up();
    }
}
